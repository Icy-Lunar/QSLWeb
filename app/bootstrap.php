<?php
declare(strict_types=1);

$config = require dirname(__DIR__) . '/config/config.php';
date_default_timezone_set($config['app']['timezone']);

$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$proxyIsTrusted = $config['app']['trust_proxy']
    && in_array($remoteAddress, $config['app']['trusted_proxies'], true);
$forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0] ?? ''));
$trustedProxyHttps = $proxyIsTrusted && $forwardedProto === 'https';
$requestIsHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $trustedProxyHttps;
$isProduction = $config['app']['env'] === 'production';
$appUrl = parse_url((string) $config['app']['url']);
$canonicalHost = strtolower((string) ($appUrl['host'] ?? ''));

if ($isProduction) {
    $configurationErrors = [];
    if (($appUrl['scheme'] ?? '') !== 'https' || $canonicalHost === '') {
        $configurationErrors[] = 'APP_URL must be a valid HTTPS URL';
    }
    if (!$config['app']['require_https']) {
        $configurationErrors[] = 'APP_REQUIRE_HTTPS must be enabled';
    }
    if (!preg_match('/^[a-f0-9]{64}$/i', (string) $config['app']['key'])) {
        $configurationErrors[] = 'APP_KEY must be an explicit 64-character hexadecimal key';
    }
    $passwordInfo = password_get_info((string) $config['app']['admin_password_hash']);
    if (($passwordInfo['algoName'] ?? 'unknown') === 'unknown') {
        $configurationErrors[] = 'APP_ADMIN_PASSWORD_HASH must contain a valid password hash';
    }
    if ((string) $config['app']['admin_password'] !== '') {
        $configurationErrors[] = 'APP_ADMIN_PASSWORD must be empty in production';
    }
    if (strtolower((string) $config['db']['user']) === 'root' || strlen((string) $config['db']['password']) < 16) {
        $configurationErrors[] = 'the database must use a non-root account with a strong password';
    }
    if ($config['app']['trust_proxy'] && !$config['app']['trusted_proxies']) {
        $configurationErrors[] = 'APP_TRUSTED_PROXIES is required when proxy trust is enabled';
    }
    if ((string) $config['smtp']['host'] !== '') {
        if (!preg_match('/^[A-Za-z0-9.-]+$/', (string) $config['smtp']['host'])) {
            $configurationErrors[] = 'SMTP_HOST is invalid';
        }
        if (!in_array($config['smtp']['encryption'], ['tls', 'ssl'], true)) {
            $configurationErrors[] = 'SMTP_ENCRYPTION must be tls or ssl in production';
        }
        if (!filter_var($config['smtp']['from_email'], FILTER_VALIDATE_EMAIL) || !filter_var($config['smtp']['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $configurationErrors[] = 'SMTP sender and administrator email addresses must be valid';
        }
    }
    if ($configurationErrors) {
        throw new RuntimeException('Unsafe production configuration: ' . implode('; ', $configurationErrors) . '.');
    }
}

if ($isProduction && PHP_SAPI !== 'cli') {
    $rawHost = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $requestHost = strtolower((string) parse_url('http://' . $rawHost, PHP_URL_HOST));
    if ($requestHost === '' || !hash_equals($canonicalHost, $requestHost)) {
        http_response_code(400);
        exit('Bad Request');
    }
}

if ($isProduction && $config['app']['require_https'] && !$requestIsHttps && PHP_SAPI !== 'cli') {
    $port = isset($appUrl['port']) && (int) $appUrl['port'] !== 443 ? ':' . (int) $appUrl['port'] : '';
    $uri = preg_replace('/[\r\n]/', '', (string) ($_SERVER['REQUEST_URI'] ?? '/')) ?: '/';
    $uri = str_starts_with($uri, '/') ? $uri : '/' . $uri;
    header('Location: https://' . $canonicalHost . $port . $uri, true, 308);
    exit;
}

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), geolocation=(), microphone=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Origin-Agent-Cluster: ?1');
    header('X-Permitted-Cross-Domain-Policies: none');
    $requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (preg_match('#^/(?:admin|api)(?:/|$)#i', $requestPath)) {
        header('Cache-Control: no-store, max-age=0');
        header('Pragma: no-cache');
    }
    if ($isProduction) {
        header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'; object-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; media-src 'self' blob:; upgrade-insecure-requests");
        if ($requestIsHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_trans_sid', '0');
    session_cache_limiter('nocache');
    session_name('qsl_session');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $requestIsHttps,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function config(string $key, mixed $default = null): mixed
{
    global $config;
    $value = $config;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function db(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        config('db.host'),
        config('db.port'),
        config('db.name')
    );
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
        PDO::ATTR_TIMEOUT => 5,
    ];
    $sslCa = trim((string) config('db.ssl_ca'));
    if ($sslCa !== '') {
        if (!is_readable($sslCa)) {
            throw new RuntimeException('DB_SSL_CA is not readable.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = (bool) config('db.ssl_verify_server_cert', true);
    }
    $pdo = new PDO($dsn, (string) config('db.user'), (string) config('db.password'), $options);
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string) config('app.url'), '/') . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    $normalizedPath = ltrim(str_replace('\\', '/', $path), '/');
    $absolutePath = dirname(__DIR__) . '/' . $normalizedPath;
    $version = is_file($absolutePath) ? (string) filemtime($absolutePath) : '1';
    return url($normalizedPath) . '?v=' . rawurlencode($version);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function admin_password_matches(string $password): bool
{
    $hash = (string) config('app.admin_password_hash');
    if ($hash !== '') {
        return password_verify($password, $hash);
    }
    if (config('app.env') === 'local') {
        $plain = (string) config('app.admin_password');
        return $plain !== '' && hash_equals($plain, $password);
    }
    return false;
}

function is_admin(): bool
{
    if (empty($_SESSION['admin_authenticated'])) {
        return false;
    }
    $lastActivity = (int) ($_SESSION['admin_last_activity'] ?? 0);
    $authenticatedAt = (int) ($_SESSION['admin_authenticated_at'] ?? 0);
    $now = time();
    if ($lastActivity === 0 || $authenticatedAt === 0 || $now - $lastActivity > 1800 || $now - $authenticatedAt > 28800) {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_last_activity'], $_SESSION['admin_authenticated_at'], $_SESSION['admin_session_rotated_at']);
        return false;
    }
    $lastRotation = (int) ($_SESSION['admin_session_rotated_at'] ?? 0);
    if ($lastRotation === 0 || $now - $lastRotation > 900) {
        session_regenerate_id(true);
        $_SESSION['admin_session_rotated_at'] = $now;
    }
    $_SESSION['admin_last_activity'] = $now;
    return true;
}

function require_admin(): void
{
    if (!is_admin()) {
        header('Location: ' . url('admin/login.php'));
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function pull_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function normalize_callsign(string $callsign): string
{
    return strtoupper(trim($callsign));
}

function text_length(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? strlen($value) : $count;
}

function valid_callsign(string $callsign): bool
{
    return (bool) preg_match('/^[A-Z0-9][A-Z0-9\\/-]{1,22}[A-Z0-9]$/', $callsign);
}

function card_status_label(string $status): string
{
    return $status === 'confirmed' ? '已确认收妥 / Confirmed' : '待确认 / Pending';
}

function delivery_method_label(string $method): string
{
    return $method === 'eyeball' ? '当面交换 / Eyeball QSL' : '邮寄 / Direct Mail';
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip_hash(): string
{
    return hash_hmac('sha256', request_ip(), app_secret_key());
}

function request_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $trustedProxies = (array) config('app.trusted_proxies', []);
    if (config('app.trust_proxy') && in_array($ip, $trustedProxies, true)) {
        $forwarded = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0] ?? '';
        $forwarded = trim($forwarded);
        if (filter_var($forwarded, FILTER_VALIDATE_IP)) {
            $ip = $forwarded;
        }
    }
    return $ip;
}

function app_secret_key(): string
{
    static $key;
    if (is_string($key)) {
        return $key;
    }

    $configured = trim((string) config('app.key'));
    if ($configured !== '') {
        if (!preg_match('/^[a-f0-9]{64}$/i', $configured)) {
            throw new RuntimeException('APP_KEY must be a 64-character hexadecimal string.');
        }
        $decoded = hex2bin($configured);
        if ($decoded === false) {
            throw new RuntimeException('APP_KEY could not be decoded.');
        }
        return $key = $decoded;
    }

    $storageDir = dirname(__DIR__) . '/storage';
    $keyFile = $storageDir . '/app.key';
    if (!is_dir($storageDir) && !mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
        throw new RuntimeException('Unable to create the secure storage directory.');
    }
    if (!is_file($keyFile)) {
        $newKey = bin2hex(random_bytes(32));
        $handle = @fopen($keyFile, 'x');
        if (is_resource($handle)) {
            fwrite($handle, $newKey);
            fclose($handle);
            @chmod($keyFile, 0600);
        }
    }
    $stored = trim((string) @file_get_contents($keyFile));
    if (!preg_match('/^[a-f0-9]{64}$/i', $stored)) {
        throw new RuntimeException('The application key file is missing or invalid.');
    }
    $decoded = hex2bin($stored);
    if ($decoded === false) {
        throw new RuntimeException('The application key could not be decoded.');
    }
    return $key = $decoded;
}

function qr_token_hash(string $token): string
{
    return hash_hmac('sha256', $token, app_secret_key());
}

function encrypt_qr_token(string $token): string
{
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($token, 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($ciphertext === false) {
        throw new RuntimeException('Unable to encrypt the QR token.');
    }
    return 'v1:' . base64_encode($nonce . $tag . $ciphertext);
}

function decrypt_qr_token(string $payload): string
{
    if (!str_starts_with($payload, 'v1:')) {
        throw new RuntimeException('Unsupported QR token format.');
    }
    $raw = base64_decode(substr($payload, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        throw new RuntimeException('Invalid QR token payload.');
    }
    $nonce = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $ciphertext = substr($raw, 28);
    $token = openssl_decrypt($ciphertext, 'aes-256-gcm', app_secret_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        throw new RuntimeException('Unable to decrypt the QR token.');
    }
    return $token;
}

function rate_limit_hit(string $action, int $limit, int $windowSeconds): int
{
    $pdo = db();
    $identity = client_ip_hash();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT window_started_at, request_count FROM rate_limits WHERE action_name = :action AND identity_hash = :identity FOR UPDATE');
        $stmt->execute(['action' => $action, 'identity' => $identity]);
        $row = $stmt->fetch();
        $now = time();

        if (!$row) {
            $insert = $pdo->prepare('INSERT INTO rate_limits (action_name, identity_hash, window_started_at, request_count) VALUES (:action, :identity, NOW(), 1)');
            $insert->execute(['action' => $action, 'identity' => $identity]);
            $pdo->commit();
            return 0;
        }

        $startedAt = strtotime((string) $row['window_started_at']) ?: $now;
        $elapsed = max(0, $now - $startedAt);
        if ($elapsed >= $windowSeconds) {
            $reset = $pdo->prepare('UPDATE rate_limits SET window_started_at = NOW(), request_count = 1 WHERE action_name = :action AND identity_hash = :identity');
            $reset->execute(['action' => $action, 'identity' => $identity]);
            $pdo->commit();
            return 0;
        }

        if ((int) $row['request_count'] >= $limit) {
            $pdo->rollBack();
            return max(1, $windowSeconds - $elapsed);
        }

        $update = $pdo->prepare('UPDATE rate_limits SET request_count = request_count + 1 WHERE action_name = :action AND identity_hash = :identity');
        $update->execute(['action' => $action, 'identity' => $identity]);
        $pdo->commit();
        return 0;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

function card_public_data(array $card): array
{
    $confirmedAtIso = null;
    if (!empty($card['confirmed_at'])) {
        try {
            $confirmedAtIso = (new DateTimeImmutable((string) $card['confirmed_at'], new DateTimeZone((string) config('app.timezone'))))->format(DATE_ATOM);
        } catch (Throwable) {
            $confirmedAtIso = null;
        }
    }
    return [
        'recipient_callsign' => $card['recipient_callsign'],
        'qso_at' => $card['qso_at'],
        'band' => $card['band'],
        'mode' => $card['mode'],
        'rst_sent' => $card['rst_sent'],
        'rst_received' => $card['rst_received'],
        'delivery_method' => $card['delivery_method'] ?? 'direct_mail',
        'delivery_method_label' => delivery_method_label($card['delivery_method'] ?? 'direct_mail'),
        'sent_at' => $card['sent_at'],
        'status' => $card['status'],
        'status_label' => card_status_label($card['status']),
        'confirmed_at' => $card['confirmed_at'],
        'confirmed_at_iso' => $confirmedAtIso,
    ];
}

require_once __DIR__ . '/workflow.php';

