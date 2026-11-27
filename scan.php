<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: __DIR__, '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';

page_header('扫码确认收妥', '扫描纸质 QSL 卡片上的唯一二维码，确认卡片已经收到。', 'scan-page inner-page');
?>
<section class="page-hero compact-hero section-shell">
    <p class="eyebrow">SCAN TO CONFIRM</p>
    <h1>扫描卡片二维码 <small lang="en">Scan the card QR code</small></h1>
    <p class="bilingual-copy"><span>请允许浏览器使用摄像头，将纸质 QSL 卡片上的二维码完整放入取景框。</span><span class="en-copy" lang="en">Allow camera access, then place the complete QR code printed on your paper QSL inside the frame.</span></p>
</section>

<section class="scanner-section section-shell narrow-shell">
    <div class="scanner-card" id="scanner-app" data-lookup-url="<?= e(url('api/lookup.php')) ?>" data-confirm-url="<?= e(url('api/confirm.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
        <div id="scanner-view">
            <div id="qr-reader" aria-label="二维码摄像头取景框" hidden></div>
            <div class="scanner-placeholder" id="scanner-placeholder">
                <div class="scan-frame" aria-hidden="true"><i></i><i></i><i></i><i></i><span></span></div>
                <h2>准备扫描 / Ready to scan</h2>
                <p>摄像头画面只在本机浏览器处理，本站不会上传或保存照片。<span class="en-copy" lang="en">Camera frames are processed locally in your browser. No photos are uploaded or stored.</span></p>
                <button class="button button-primary" id="start-scanner" type="button">开启摄像头 / Start camera</button>
            </div>
        </div>

        <div class="scan-status" id="scan-status" aria-live="polite"></div>

        <div class="scan-result" id="scan-result" hidden>
            <p class="eyebrow">CARD FOUND</p>
            <h2>请核对卡片信息 / Check card details</h2>
            <dl id="scan-card-data"></dl>
            <div class="scan-result-actions">
                <button class="button button-primary" id="confirm-received" type="button">确认收到 / Confirm receipt</button>
                <button class="button button-secondary" id="scan-again" type="button">重新扫描 / Scan again</button>
            </div>
        </div>

        <div class="scan-success" id="scan-success" hidden>
            <div class="success-mark" aria-hidden="true">✓</div>
            <p class="eyebrow">QSL RECEIVED</p>
            <h2>收妥确认成功 / Receipt confirmed</h2>
            <p>感谢你的回执。这张 QSL 已确认收妥，73!<span class="en-copy" lang="en">Thank you. This QSL card is now confirmed as received. 73!</span></p>
            <a class="button button-secondary" href="<?= e(url()) ?>">返回首页 / Home</a>
        </div>

        <div class="scan-already-confirmed" id="scan-already-confirmed" hidden>
            <div class="already-mark" aria-hidden="true">i</div>
            <p class="eyebrow">ALREADY CONFIRMED</p>
            <h2>这张卡片已经验收 <span class="en-copy" lang="en">This card is already confirmed</span></h2>
            <p>此二维码此前已经完成收妥确认，可能由你、同一收件人或其他拿到卡片的人操作，无需重复提交。<span class="en-copy" lang="en">This QR code was used earlier. It may have been confirmed by you, the intended recipient, or another person with access to the card. No further action is required.</span></p>
            <dl id="already-confirmed-data" class="confirmation-facts"></dl>
            <div class="scan-result-actions">
                <button class="button button-primary" id="scan-another" type="button">扫描另一张卡 / Scan another</button>
                <a class="button button-secondary" href="<?= e(url()) ?>">返回首页 / Home</a>
            </div>
        </div>
    </div>
    <div class="scanner-help">
        <h2>扫描遇到问题？ / Having trouble?</h2>
        <ul>
            <li>请通过 HTTPS 使用；不安全连接通常会禁用摄像头。 / Use HTTPS; browsers normally block cameras on insecure connections.</li>
            <li>避免卡片反光，保持二维码平整并距离镜头约 15–25 厘米。 / Avoid glare and hold the flat QR code about 15–25 cm from the lens.</li>
            <li>建议使用最新版 Chrome、Edge 或 Safari。 / Use a current version of Chrome, Edge or Safari.</li>
        </ul>
    </div>
</section>
<script src="<?= e(asset_url('assets/vendor/html5-qrcode/html5-qrcode.min.js')) ?>" defer></script>
<script src="<?= e(asset_url('assets/js/scanner.js')) ?>" defer></script>
<?php page_footer(); ?>

