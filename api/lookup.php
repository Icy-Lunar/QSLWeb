<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => '仅支持 POST 请求。'], 405);
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($payload) || !verify_csrf($payload['csrf_token'] ?? null)) {
    json_response(['ok' => false, 'message' => '页面已过期，请刷新后重试。 / Session expired. Please refresh.'], 419);
}

$retryAfter = rate_limit_hit('qr_lookup', 30, 60);
if ($retryAfter > 0) {
    header('Retry-After: ' . $retryAfter);
    json_response(['ok' => false, 'message' => '请求过于频繁，请稍后重试。 / Too many requests.'], 429);
}

$token = strtolower(trim((string) ($payload['token'] ?? '')));
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    json_response(['ok' => false, 'message' => '这不是本站签发的 QSL 二维码。 / This QR code was not issued by this station.'], 422);
}

$stmt = db()->prepare('SELECT * FROM qsl_cards WHERE qr_token_hash = :token_hash LIMIT 1');
$stmt->execute(['token_hash' => qr_token_hash($token)]);
$card = $stmt->fetch();
if (!$card) {
    json_response(['ok' => false, 'message' => '二维码无效或卡片记录不存在。 / Invalid or unknown QSL card.'], 404);
}

json_response(['ok' => true, 'card' => card_public_data($card)]);

