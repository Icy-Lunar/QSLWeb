<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';
require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(404);
    exit('卡片不存在');
}
$stmt = db()->prepare('SELECT * FROM qsl_cards WHERE id = :id');
$stmt->execute(['id' => $id]);
$card = $stmt->fetch();
if (!$card) {
    http_response_code(404);
    exit('卡片不存在');
}
$flash = pull_flash();
$qrPayload = 'QSL-CARD:' . decrypt_qr_token($card['qr_token_cipher']);

admin_header('打印二维码');
?>
<section class="admin-title-row no-print"><div><p class="eyebrow">PRINT LABEL</p><h1>卡片二维码</h1><p>打印并将标签贴在对应的纸质 QSL 卡片上。</p></div><button class="button button-primary" id="print-label" type="button">打印标签</button></section>
<?php if ($flash): ?><div class="notice notice-<?= e($flash['type']) ?> no-print" role="status"><?= e($flash['message']) ?></div><?php endif; ?>

<article class="qsl-label" id="qsl-label" data-confirm-payload="<?= e($qrPayload) ?>" data-site-url="<?= e(config('station.public_url')) ?>">
    <div class="label-call"><?= e(config('station.callsign')) ?></div>
    <div class="qr-pair">
        <section class="qr-option">
            <div class="qr-code" id="confirm-qr-code" aria-label="确认收妥二维码"></div>
            <h2>确认收妥 <span lang="en">Confirm receipt</span></h2>
            <p>在本站扫码页扫描此码<br><span lang="en">Scan this code on the confirmation page</span></p>
        </section>
        <section class="qr-option">
            <div class="qr-code" id="site-qr-code" aria-label="电台网站二维码"></div>
            <h2>访问电台主页 <span lang="en">Visit station page</span></h2>
            <p><?= e(config('station.public_url')) ?></p>
        </section>
    </div>
    <footer>TO: <?= e($card['recipient_callsign']) ?> · <?= e(strtoupper(card_direction_label($card['direction'] ?? ($card['delivery_method'] === 'eyeball' ? 'eyeball' : 'outbound_first')))) ?> · <?= e($card['sent_at']) ?> · 73!</footer>
</article>

<div class="label-notes no-print">
    <p>打印前请分别测试两个二维码是否清晰可扫。</p>
    <a class="text-link" href="<?= e(url('admin/')) ?>">返回卡片记录</a>
</div>
<script src="<?= e(asset_url('assets/vendor/qrcodejs/qrcode.min.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/qr-label.js')) ?>" defer></script>
<?php admin_footer(); ?>

