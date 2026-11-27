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

$retryAfter = rate_limit_hit('qr_confirm', 10, 60);
if ($retryAfter > 0) {
    header('Retry-After: ' . $retryAfter);
    json_response(['ok' => false, 'message' => '确认请求过于频繁，请稍后重试。 / Too many confirmation attempts.'], 429);
}

$token = strtolower(trim((string) ($payload['token'] ?? '')));
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    json_response(['ok' => false, 'message' => '二维码格式不正确。 / Invalid QR code format.'], 422);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT * FROM qsl_cards WHERE qr_token_hash = :token_hash FOR UPDATE');
    $stmt->execute(['token_hash' => qr_token_hash($token)]);
    $card = $stmt->fetch();
    if (!$card) {
        $pdo->rollBack();
        json_response(['ok' => false, 'message' => '二维码无效或卡片记录不存在。 / Invalid or unknown QSL card.'], 404);
    }

    $alreadyConfirmed = $card['status'] === 'confirmed';
    if (!$alreadyConfirmed) {
        $confirmedAt = date('Y-m-d H:i:s');
        $update = $pdo->prepare("UPDATE qsl_cards SET status = 'confirmed', confirmed_at = NOW(), confirm_ip_hash = :ip_hash WHERE id = :id");
        $update->execute(['ip_hash' => client_ip_hash(), 'id' => $card['id']]);
        if (!empty($card['exchange_request_id'])) {
            $exchangeUpdate = $pdo->prepare("UPDATE qsl_exchange_requests SET status = 'completed', completed_at = NOW() WHERE id = :id AND status = 'return_sent'");
            $exchangeUpdate->execute(['id' => $card['exchange_request_id']]);
        }
        audit_log('public', 'qsl_card_confirmed', 'qsl_card', (int) $card['id'], '收件人扫码确认卡片收妥：' . $card['recipient_callsign']);
        queue_card_confirmed_email($card);
        $card['status'] = 'confirmed';
        $card['confirmed_at'] = $confirmedAt;
    }
    $pdo->commit();
    json_response([
        'ok' => true,
        'already_confirmed' => $alreadyConfirmed,
        'card' => card_public_data($card),
        'message' => $alreadyConfirmed
            ? '该卡片此前已经完成收妥确认。 / This card was already confirmed as received.'
            : '卡片收妥确认成功。 / Receipt confirmed.',
    ]);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'message' => '确认暂时失败，请稍后重试。 / Confirmation failed. Please try again later.'], 500);
}

