<?php
declare(strict_types=1);

require_once __DIR__ . '/smtp.php';

function encrypt_private_value(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($value, 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, $nonce, $tag, 'qsl-private-v1');
    if ($ciphertext === false) {
        throw new RuntimeException('Unable to encrypt private data.');
    }
    return 'p1:' . base64_encode($nonce . $tag . $ciphertext);
}

function decrypt_private_value(?string $payload): string
{
    if ($payload === null || $payload === '') {
        return '';
    }
    if (!str_starts_with($payload, 'p1:')) {
        throw new RuntimeException('Unsupported private data format.');
    }
    $raw = base64_decode(substr($payload, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        throw new RuntimeException('Invalid private data payload.');
    }
    $value = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'qsl-private-v1');
    if (!is_string($value)) {
        throw new RuntimeException('Unable to decrypt private data.');
    }
    return $value;
}

function private_email_hash(string $email): string
{
    return hash_hmac('sha256', strtolower(trim($email)), app_secret_key());
}

function mail_scope_label(string $scope): string
{
    return $scope === 'international' ? '国际 / International' : '国内 / Domestic';
}

function card_direction_label(string $direction): string
{
    return match ($direction) {
        'return_for_inbound' => '来卡回寄 / Return card',
        'eyeball' => '当面交换 / Eyeball',
        default => '我方先寄 / Outbound first',
    };
}

function exchange_status_label(string $status): string
{
    return match ($status) {
        'inbound_received' => '来卡已收 / Inbound received',
        'return_sent' => '回卡已寄 / Return sent',
        'completed' => '交换完成 / Completed',
        'rejected' => '已拒绝 / Rejected',
        default => '等待来卡 / Awaiting inbound card',
    };
}

function audit_log(string $actorType, string $eventType, string $entityType, ?int $entityId, string $summary): void
{
    $summary = trim($summary);
    if (!in_array($actorType, ['public', 'admin', 'system'], true) || $summary === '') {
        throw new InvalidArgumentException('Invalid audit event.');
    }
    $stmt = db()->prepare('INSERT INTO audit_logs (actor_type, event_type, entity_type, entity_id, summary, ip_hash) VALUES (:actor_type, :event_type, :entity_type, :entity_id, :summary, :ip_hash)');
    $stmt->execute([
        'actor_type' => $actorType,
        'event_type' => substr($eventType, 0, 50),
        'entity_type' => substr($entityType, 0, 30),
        'entity_id' => $entityId,
        'summary' => substr($summary, 0, 500),
        'ip_hash' => PHP_SAPI === 'cli' ? null : client_ip_hash(),
    ]);
}

function queue_email_notification(string $eventKey, string $eventType, string $relatedType, int $relatedId, string $recipientKind, string $recipient, string $subject, string $body): bool
{
    $recipient = trim($recipient);
    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $stmt = db()->prepare('INSERT IGNORE INTO email_notifications (event_key, event_type, related_type, related_id, recipient_kind, recipient_cipher, subject, body) VALUES (:event_key, :event_type, :related_type, :related_id, :recipient_kind, :recipient_cipher, :subject, :body)');
    $stmt->execute([
        'event_key' => substr($eventKey, 0, 160),
        'event_type' => substr($eventType, 0, 50),
        'related_type' => substr($relatedType, 0, 30),
        'related_id' => $relatedId,
        'recipient_kind' => $recipientKind,
        'recipient_cipher' => encrypt_private_value($recipient),
        'subject' => substr(preg_replace('/[\r\n]+/', ' ', $subject), 0, 255),
        'body' => substr($body, 0, 12000),
    ]);
    return $stmt->rowCount() > 0;
}

function queue_exchange_request_emails(int $requestId, string $publicId, string $callsign, string $userEmail): void
{
    $adminEmail = (string) config('smtp.admin_email');
    queue_email_notification(
        'exchange-request-admin-' . $requestId,
        'exchange_request_created',
        'exchange_request',
        $requestId,
        'admin',
        $adminEmail,
        '[QSL] 新交换申请 ' . $callsign,
        "收到新的 QSL 交换申请。\n\n呼号：{$callsign}\n申请编号：{$publicId}\n请登录管理台查看收件资料并跟进来卡。\n" . url('admin/request.php?id=' . $requestId)
    );
    queue_email_notification(
        'exchange-request-user-' . $requestId,
        'exchange_request_receipt',
        'exchange_request',
        $requestId,
        'user',
        $userEmail,
        '[QSL] 交换申请已登记 / Exchange request received',
        "你的 QSL 交换申请已登记。 / Your QSL exchange request has been recorded.\n\n申请编号 / Reference: {$publicId}\n呼号 / Callsign: {$callsign}\n\n寄卡地址 / Mailing address:\n" . config('station.address') . "\n\n请随卡附上回卡邮资。 / Please include return postage with your card.\n"
    );
}

function reminder_due_at(string $sentDate, string $scope): string
{
    $days = $scope === 'international'
        ? (int) config('reminders.international_days', 30)
        : (int) config('reminders.domestic_days', 7);
    return (new DateTimeImmutable($sentDate . ' 00:00:00'))->modify('+' . $days . ' days')->format('Y-m-d H:i:s');
}

function create_qsl_card_record(array $data): int
{
    do {
        $publicId = 'QSL-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        $check = db()->prepare('SELECT 1 FROM qsl_cards WHERE public_id = :id');
        $check->execute(['id' => $publicId]);
    } while ($check->fetchColumn());

    $token = bin2hex(random_bytes(32));
    $deliveryMethod = $data['delivery_method'] ?? 'direct_mail';
    if (!in_array($deliveryMethod, ['direct_mail', 'eyeball'], true)) {
        throw new InvalidArgumentException('Invalid QSL delivery method.');
    }
    $scope = $deliveryMethod === 'eyeball' ? 'domestic' : (string) ($data['mail_scope'] ?? '');
    if (!in_array($scope, ['domestic', 'international'], true)) {
        throw new InvalidArgumentException('Invalid QSL mail scope.');
    }
    $email = strtolower(trim((string) ($data['recipient_email'] ?? '')));
    $stmt = db()->prepare('INSERT INTO qsl_cards (public_id, qr_token_hash, qr_token_cipher, recipient_callsign, delivery_method, direction, mail_scope, recipient_name_cipher, recipient_email_cipher, recipient_email_hash, recipient_phone_cipher, recipient_address_cipher, country_name, exchange_request_id, qso_at, band, mode, rst_sent, rst_received, sent_at, note, reminder_due_at) VALUES (:public_id, :qr_token_hash, :qr_token_cipher, :recipient_callsign, :delivery_method, :direction, :mail_scope, :recipient_name, :recipient_email, :recipient_email_hash, :recipient_phone, :recipient_address, :country_name, :exchange_request_id, :qso_at, :band, :mode, :rst_sent, :rst_received, :sent_at, :note, :reminder_due_at)');
    $stmt->execute([
        'public_id' => $publicId,
        'qr_token_hash' => qr_token_hash($token),
        'qr_token_cipher' => encrypt_qr_token($token),
        'recipient_callsign' => $data['recipient_callsign'],
        'delivery_method' => $deliveryMethod,
        'direction' => $data['direction'] ?? ($deliveryMethod === 'eyeball' ? 'eyeball' : 'outbound_first'),
        'mail_scope' => $scope,
        'recipient_name' => encrypt_private_value(trim((string) ($data['recipient_name'] ?? ''))),
        'recipient_email' => encrypt_private_value($email),
        'recipient_email_hash' => $email !== '' ? private_email_hash($email) : null,
        'recipient_phone' => encrypt_private_value(trim((string) ($data['recipient_phone'] ?? ''))),
        'recipient_address' => encrypt_private_value(trim((string) ($data['recipient_address'] ?? ''))),
        'country_name' => trim((string) ($data['country_name'] ?? '')) ?: null,
        'exchange_request_id' => $data['exchange_request_id'] ?? null,
        'qso_at' => $data['qso_at'] ?? null,
        'band' => ($data['band'] ?? '') ?: null,
        'mode' => ($data['mode'] ?? '') ?: null,
        'rst_sent' => ($data['rst_sent'] ?? '') ?: null,
        'rst_received' => ($data['rst_received'] ?? '') ?: null,
        'sent_at' => $data['sent_at'],
        'note' => ($data['note'] ?? '') ?: null,
        'reminder_due_at' => $deliveryMethod === 'direct_mail' ? reminder_due_at($data['sent_at'], $scope) : null,
    ]);
    return (int) db()->lastInsertId();
}

function queue_card_confirmed_email(array $card): void
{
    queue_email_notification(
        'card-confirmed-admin-' . (int) $card['id'],
        'card_confirmed',
        'qsl_card',
        (int) $card['id'],
        'admin',
        (string) config('smtp.admin_email'),
        '[QSL] 卡片已确认收妥 ' . $card['recipient_callsign'],
        "QSL 卡片已由收件人扫码确认。\n\n呼号：{$card['recipient_callsign']}\n记录编号：{$card['public_id']}\n确认时间：" . date('Y-m-d H:i:s') . "\n"
    );
}

function queue_due_card_reminders(): int
{
    $stmt = db()->query("SELECT * FROM qsl_cards WHERE status = 'sent' AND delivery_method = 'direct_mail' AND reminder_due_at IS NOT NULL AND reminder_due_at <= NOW() AND reminder_queued_at IS NULL ORDER BY reminder_due_at ASC LIMIT 100");
    $cards = $stmt->fetchAll();
    foreach ($cards as $card) {
        $scopeLabel = mail_scope_label($card['mail_scope'] ?? 'domestic');
        queue_email_notification(
            'card-overdue-admin-' . (int) $card['id'],
            'card_overdue',
            'qsl_card',
            (int) $card['id'],
            'admin',
            (string) config('smtp.admin_email'),
            '[QSL] 未收妥提醒 ' . $card['recipient_callsign'],
            "卡片已超过预计确认时间，尚未扫码收妥。\n\n呼号：{$card['recipient_callsign']}\n范围：{$scopeLabel}\n寄出日期：{$card['sent_at']}\n记录编号：{$card['public_id']}\n"
        );
        $userEmail = decrypt_private_value($card['recipient_email_cipher'] ?? null);
        if ($userEmail !== '') {
            queue_email_notification(
                'card-overdue-user-' . (int) $card['id'],
                'card_overdue',
                'qsl_card',
                (int) $card['id'],
                'user',
                $userEmail,
                '[QSL] 请确认卡片是否收到 / Please confirm receipt',
                "Hello {$card['recipient_callsign']},\n\nA paper QSL card from " . config('station.callsign') . " was sent on {$card['sent_at']}, but has not yet been confirmed. If it has arrived, please scan the confirmation QR printed on the card.\n\nConfirmation page: " . url('scan.php') . "\n\n如已收到，请扫描卡片上的确认二维码；如尚未收到，可回复联系电台。\n73!\n"
            );
        }
        $update = db()->prepare('UPDATE qsl_cards SET reminder_queued_at = NOW() WHERE id = :id AND reminder_queued_at IS NULL');
        $update->execute(['id' => $card['id']]);
        audit_log('system', 'card_overdue_queued', 'qsl_card', (int) $card['id'], '未收妥提醒已加入邮件队列：' . $card['recipient_callsign']);
    }
    return count($cards);
}

function process_email_queue(int $limit = 50): array
{
    if (trim((string) config('smtp.host')) === '') {
        return ['sent' => 0, 'failed' => 0, 'skipped' => true];
    }
    $limit = max(1, min(100, $limit));
    $notifications = db()->query("SELECT * FROM email_notifications WHERE status IN ('pending', 'failed') AND attempts < 5 AND next_attempt_at <= NOW() ORDER BY id ASC LIMIT {$limit}")->fetchAll();
    $sent = 0;
    $failed = 0;
    foreach ($notifications as $notification) {
        $claim = db()->prepare("UPDATE email_notifications SET next_attempt_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = :id AND status IN ('pending', 'failed') AND attempts < 5 AND next_attempt_at <= NOW()");
        $claim->execute(['id' => $notification['id']]);
        if ($claim->rowCount() !== 1) {
            continue;
        }
        try {
            smtp_send_text(decrypt_private_value($notification['recipient_cipher']), $notification['subject'], $notification['body']);
            $update = db()->prepare("UPDATE email_notifications SET status = 'sent', attempts = attempts + 1, sent_at = NOW(), last_error = NULL WHERE id = :id");
            $update->execute(['id' => $notification['id']]);
            $sent++;
        } catch (Throwable $error) {
            $attempt = (int) $notification['attempts'] + 1;
            $delayMinutes = min(240, 5 * (2 ** max(0, $attempt - 1)));
            $nextAttemptAt = (new DateTimeImmutable())->modify('+' . $delayMinutes . ' minutes')->format('Y-m-d H:i:s');
            $update = db()->prepare("UPDATE email_notifications SET status = 'failed', attempts = :attempts, next_attempt_at = :next_attempt_at, last_error = :error WHERE id = :id");
            $update->execute([
                'attempts' => $attempt,
                'next_attempt_at' => $nextAttemptAt,
                'error' => substr(preg_replace('/[\r\n]+/', ' ', $error->getMessage()), 0, 500),
                'id' => $notification['id'],
            ]);
            $failed++;
        }
    }
    return ['sent' => $sent, 'failed' => $failed, 'skipped' => false];
}
