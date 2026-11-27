<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: __DIR__, '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';

$stats = ['sent_count' => 0, 'confirmed_count' => 0];
try {
    $stats = db()->query("SELECT COUNT(*) AS sent_count, SUM(status = 'confirmed') AS confirmed_count FROM qsl_cards")->fetch() ?: $stats;
} catch (Throwable) {
    // 电台简介仍可展示；数据库状态在部署后由 Docker 健康检查保证。
}

page_header('', '申请与 ' . config('station.callsign') . ' 交换纸质 QSL，并扫码确认卡片收妥。', 'home-page');
?>
<div class="profile-stage">
    <div class="profile-beam beam-one" aria-hidden="true"></div>
    <div class="profile-beam beam-two" aria-hidden="true"></div>
    <section class="profile-hero section-shell">
        <div class="profile-identity glass-panel">
            <p class="profile-badge"><span class="live-dot"></span> Amateur Radio Station</p>
            <h1><?= e(config('station.callsign')) ?></h1>
            <p class="operator-name"><?= e(config('station.operator')) ?></p>
            <p class="profile-intro bilingual-copy"><span>无线电波会消散，纸质卡片会留下。这里可以申请交换卡片，也让每一张跨越山海的 QSL 有迹可循。</span><span class="en-copy" lang="en">Radio waves fade, but paper cards remain. Request an exchange here and let every QSL journey have a recorded arrival.</span></p>
            <div class="hero-actions" aria-label="QSL 操作 / QSL actions">
                <a class="button button-primary" href="<?= e(url('exchange.php')) ?>">申请交换 / Request QSL</a>
                <a class="button button-secondary" href="<?= e(url('scan.php')) ?>">扫码确认 / Scan to confirm</a>
            </div>
        </div>

        <dl class="station-profile-grid" aria-label="电台资料">
            <div class="glass-panel"><dt>网格 <span>GRID LOCATOR</span></dt><dd><?= e(config('station.grid')) ?></dd></div>
            <div class="glass-panel"><dt>邮政编码 <span>POSTAL CODE</span></dt><dd><?= e(config('station.postal_code') ?: '—') ?></dd></div>
            <div class="glass-panel"><dt>DXCC / ITU / CQ</dt><dd><?= e(config('station.dxcc') ?: '—') ?></dd></div>
            <div class="glass-panel"><dt>常用频段 <span>FREQUENT BANDS</span></dt><dd><?= e(config('station.bands') ?: '—') ?></dd></div>
        </dl>
    </section>

    <section id="address" class="qsl-policy section-shell glass-panel">
        <div class="policy-heading">
            <div>
                <p class="eyebrow">QSL CONFIRMATION</p>
                <h2><span class="check-ring" aria-hidden="true">✓</span> QSL 确认方式 / Policy</h2>
            </div>
            <p class="bilingual-copy"><span>本站接受邮寄纸质 QSL 与当面交换的 Eyeball QSL。卡片带有本站二维码时，可在线扫码确认收妥。</span><span class="en-copy" lang="en">Direct-mail paper QSL and in-person Eyeball QSL are welcome. Cards carrying this station's QR code can be confirmed online.</span></p>
        </div>
        <div class="policy-tags" aria-label="支持的 QSL 方式">
            <span class="policy-tag accepted">✓ Direct Mail</span>
            <span class="policy-tag accepted">✓ Eyeball QSL</span>
            <span class="policy-tag refused">Refuse LoTW</span>
            <span class="policy-tag refused">Refuse eQSL</span>
        </div>
        <div class="direct-mail-panel address-locked-panel">
            <div>
                <p class="address-label">寄送地址需申请 / ADDRESS BY REQUEST</p>
                <p class="address-lock-copy bilingual-copy"><span>为减少地址抓取与无效来信，完整寄卡地址不会公开展示。请填写交换申请并确认随卡附带回卡邮资。</span><span class="en-copy" lang="en">To reduce address harvesting and invalid mail, the full address is revealed after an exchange request and return-postage confirmation.</span></p>
                <dl class="mail-meta">
                    <?php if (config('station.email')): ?><div><dt>电子邮箱 / Email</dt><dd><?= e(config('station.email')) ?></dd></div><?php endif; ?>
                </dl>
            </div>
            <div class="mail-actions">
                <div class="address-stamp" aria-hidden="true"><span>73</span><small>PAPER<br>QSL</small></div>
                <a class="button button-primary" href="<?= e(url('exchange.php')) ?>">申请交换 / Request</a>
            </div>
        </div>
        <p class="address-note bilingual-copy"><span><strong>流程：</strong>提交申请 → 获得地址 → 你先寄卡 → 本站确认来卡 → 回寄本站 QSL。</span><span class="en-copy" lang="en"><strong>Flow:</strong> Request → receive address → mail your card → inbound card is recorded → this station returns a QSL.</span></p>
    </section>
</div>

<section class="stats-section section-shell">
    <div>
        <p class="eyebrow">QSL LOGBOOK</p>
        <h2>每张卡片，都有回音 <small lang="en">Every card gets a reply</small></h2>
        <p class="bilingual-copy"><span>每张登记的 QSL 卡片都有唯一确认二维码。收件人扫码后，后台会自动更新统计。</span><span class="en-copy" lang="en">Every registered QSL card has a unique confirmation QR code. A successful scan updates the station log automatically.</span></p>
    </div>
    <dl class="stat-grid">
        <div><dt><?= (int) ($stats['sent_count'] ?? 0) ?></dt><dd>已登记 / Registered</dd></div>
        <div><dt><?= (int) ($stats['confirmed_count'] ?? 0) ?></dt><dd>已确认 / Confirmed</dd></div>
        <div><dt>100<small>%</small></dt><dd>实体卡片 / Physical</dd></div>
    </dl>
</section>
<?php page_footer(); ?>

