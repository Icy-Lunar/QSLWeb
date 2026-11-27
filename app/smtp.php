<?php
declare(strict_types=1);

function smtp_read_response($socket): array
{
    $lines = [];
    $code = 0;
    while (($line = fgets($socket, 4096)) !== false) {
        $line = rtrim($line, "\r\n");
        $lines[] = $line;
        if (preg_match('/^(\d{3})([ -])/', $line, $match)) {
            $code = (int) $match[1];
            if ($match[2] === ' ') {
                break;
            }
        }
    }
    if (!$lines) {
        throw new RuntimeException('SMTP server closed the connection unexpectedly.');
    }
    return [$code, implode(' | ', $lines)];
}

function smtp_expect($socket, array $allowedCodes): string
{
    [$code, $message] = smtp_read_response($socket);
    if (!in_array($code, $allowedCodes, true)) {
        throw new RuntimeException('SMTP rejected the request: ' . preg_replace('/[^\x20-\x7E]/', '', $message));
    }
    return $message;
}

function smtp_command($socket, string $command, array $allowedCodes): string
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Unable to write to the SMTP server.');
    }
    return smtp_expect($socket, $allowedCodes);
}

function smtp_safe_email(string $email): string
{
    $email = trim($email);
    if (str_contains($email, "\r") || str_contains($email, "\n") || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Invalid notification email address.');
    }
    return $email;
}

function smtp_send_text(string $recipient, string $subject, string $body): void
{
    $host = trim((string) config('smtp.host'));
    $port = (int) config('smtp.port', 587);
    $encryption = strtolower((string) config('smtp.encryption', 'tls'));
    $username = (string) config('smtp.username');
    $password = (string) config('smtp.password');
    $fromEmail = smtp_safe_email((string) config('smtp.from_email'));
    $recipient = smtp_safe_email($recipient);

    if ($host === '' || !in_array($encryption, ['tls', 'ssl', 'none'], true) || $port < 1 || $port > 65535) {
        throw new RuntimeException('SMTP is not configured correctly.');
    }
    if (config('app.env') === 'production' && $encryption === 'none') {
        throw new RuntimeException('Unencrypted SMTP is not allowed in production.');
    }

    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ],
    ]);
    $transport = $encryption === 'ssl' ? 'ssl' : 'tcp';
    $socket = @stream_socket_client(
        $transport . '://' . $host . ':' . $port,
        $errorNumber,
        $errorMessage,
        10,
        STREAM_CLIENT_CONNECT,
        $context
    );
    if (!is_resource($socket)) {
        throw new RuntimeException('Unable to connect to the SMTP server.');
    }
    stream_set_timeout($socket, 12);

    try {
        smtp_expect($socket, [220]);
        $helloHost = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
        smtp_command($socket, 'EHLO ' . preg_replace('/[^A-Za-z0-9.-]/', '', $helloHost), [250]);

        if ($encryption === 'tls') {
            smtp_command($socket, 'STARTTLS', [220]);
            $cryptoEnabled = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                throw new RuntimeException('SMTP TLS negotiation failed.');
            }
            smtp_command($socket, 'EHLO ' . preg_replace('/[^A-Za-z0-9.-]/', '', $helloHost), [250]);
        }

        if ($username !== '') {
            if ($password === '') {
                throw new RuntimeException('SMTP password is missing.');
            }
            smtp_command($socket, 'AUTH LOGIN', [334]);
            smtp_command($socket, base64_encode($username), [334]);
            smtp_command($socket, base64_encode($password), [235]);
        }

        smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        smtp_command($socket, 'DATA', [354]);

        $fromName = preg_replace('/[\r\n]+/', ' ', (string) config('smtp.from_name', 'Paper QSL Desk'));
        $subject = preg_replace('/[\r\n]+/', ' ', $subject);
        $encodedFrom = mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n");
        $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
        $messageIdHost = preg_replace('/[^A-Za-z0-9.-]/', '', $helloHost) ?: 'localhost';
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $messageIdHost . '>',
            'From: ' . $encodedFrom . ' <' . $fromEmail . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'Auto-Submitted: auto-generated',
        ];
        $normalizedBody = preg_replace("/\r\n|\r|\n/", "\r\n", $body);
        $normalizedBody = preg_replace('/^\./m', '..', $normalizedBody);
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $normalizedBody . "\r\n.";
        smtp_command($socket, $message, [250]);
        smtp_command($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}
