<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';
require_admin();

$values = [
    'recipient_callsign' => '', 'qso_at' => '', 'band' => '', 'mode' => '',
    'rst_sent' => '', 'rst_received' => '', 'delivery_method' => 'direct_mail',
    'sent_at' => date('Y-m-d'), 'note' => '', 'mail_scope' => 'domestic',
    'recipient_name' => '', 'recipient_email' => '', 'recipient_phone' => '',
    'recipient_address' => '', 'country_name' => '中国 / China',
];
$errors = [];
$qsoAt = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $key) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $values['recipient_callsign'] = normalize_callsign($values['recipient_callsign']);
    $values['band'] = strtoupper($values['band']);
    $values['mode'] = strtoupper($values['mode']);

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = '页面已过期，请刷新后重试。';
    }
    if (!valid_callsign($values['recipient_callsign'])) {
        $errors[] = '请输入有效的收件呼号。';
    }
    if (!in_array($values['delivery_method'], ['direct_mail', 'eyeball'], true)) {
        $errors[] = '请选择有效的交付方式。';
    }
    if ($values['delivery_method'] === 'direct_mail') {
        if (!in_array($values['mail_scope'], ['domestic', 'international'], true)) {
            $errors[] = '请选择国内或国际邮寄。';
        }
        if ($values['recipient_name'] === '' || text_length($values['recipient_name']) > 100) {
            $errors[] = '邮寄卡片必须填写收件人。';
        }
        if (!filter_var($values['recipient_email'], FILTER_VALIDATE_EMAIL) || text_length($values['recipient_email']) > 254) {
            $errors[] = '邮寄卡片必须填写有效邮箱，以便发送未收妥提醒。';
        }
        if (!preg_match('/^[0-9+().\-\s]{5,40}$/', $values['recipient_phone'])) {
            $errors[] = '邮寄卡片必须填写有效联系电话。';
        }
        if (text_length($values['recipient_address']) < 10 || text_length($values['recipient_address']) > 1000) {
            $errors[] = '邮寄卡片必须填写完整地址。';
        }
        if ($values['country_name'] === '' || text_length($values['country_name']) > 100) {
            $errors[] = '邮寄卡片必须填写国家或地区。';
        }
    }
    $sentDate = DateTimeImmutable::createFromFormat('!Y-m-d', $values['sent_at']);
    if (!$sentDate || $sentDate->format('Y-m-d') !== $values['sent_at']) {
        $errors[] = '请选择有效的寄出日期。';
    }
    if ($values['qso_at'] !== '') {
        $qsoDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $values['qso_at'], new DateTimeZone('UTC'));
        if (!$qsoDate || $qsoDate->format('Y-m-d\TH:i') !== $values['qso_at']) {
            $errors[] = '请输入有效的 QSO 日期时间。';
        } else {
            $qsoAt = $qsoDate->format('Y-m-d H:i:s');
        }
    }
    if (text_length($values['band']) > 20 || text_length($values['mode']) > 20) {
        $errors[] = '频段和模式不能超过 20 个字符。';
    }
    if (text_length($values['rst_sent']) > 10 || text_length($values['rst_received']) > 10) {
        $errors[] = 'RST 不能超过 10 个字符。';
    }
    if (text_length($values['note']) > 500) {
        $errors[] = '备注不能超过 500 个字符。';
    }

    if (!$errors) {
        $id = create_qsl_card_record([
            'recipient_callsign' => $values['recipient_callsign'],
            'delivery_method' => $values['delivery_method'],
            'direction' => $values['delivery_method'] === 'eyeball' ? 'eyeball' : 'outbound_first',
            'mail_scope' => $values['delivery_method'] === 'direct_mail' ? $values['mail_scope'] : 'domestic',
            'recipient_name' => $values['recipient_name'],
            'recipient_email' => $values['recipient_email'],
            'recipient_phone' => $values['recipient_phone'],
            'recipient_address' => $values['recipient_address'],
            'country_name' => $values['country_name'],
            'qso_at' => $qsoAt,
            'band' => $values['band'],
            'mode' => $values['mode'],
            'rst_sent' => $values['rst_sent'],
            'rst_received' => $values['rst_received'],
            'sent_at' => $values['sent_at'],
            'note' => $values['note'],
        ]);
        audit_log('admin', 'qsl_card_created', 'qsl_card', $id, '管理员登记 QSL 卡片：' . $values['recipient_callsign'] . '，' . card_direction_label($values['delivery_method'] === 'eyeball' ? 'eyeball' : 'outbound_first'));
        flash('success', '卡片已登记。请打印二维码并贴到对应的纸质 QSL 上。');
        header('Location: ' . url('admin/print.php?id=' . $id));
        exit;
    }
}

admin_header('登记 QSL');
?>
<section class="admin-title-row"><div><p class="eyebrow">NEW QSL CARD</p><h1>登记我方寄出的 QSL</h1><p>适用于我方先寄卡；对方只需扫描卡片上的本站二维码，无需拥有自己的确认网站。</p></div></section>

<?php if ($errors): ?><div class="notice notice-error" role="alert"><strong>请修正以下内容</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<form class="admin-form" method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <fieldset>
        <legend>收件与通联信息</legend>
        <div class="form-grid">
            <label><span>收件呼号 <em>必填</em></span><input name="recipient_callsign" value="<?= e($values['recipient_callsign']) ?>" placeholder="W1AW" maxlength="24" required></label>
            <label><span>QSO 日期时间（UTC）</span><input name="qso_at" type="datetime-local" value="<?= e($values['qso_at']) ?>"></label>
            <label><span>频段</span><input name="band" value="<?= e($values['band']) ?>" placeholder="20M" maxlength="20"></label>
            <label><span>模式</span><input name="mode" value="<?= e($values['mode']) ?>" placeholder="SSB / CW / FT8" maxlength="20"></label>
            <label><span>发送 RST</span><input name="rst_sent" value="<?= e($values['rst_sent']) ?>" placeholder="59" maxlength="10"></label>
            <label><span>接收 RST</span><input name="rst_received" value="<?= e($values['rst_received']) ?>" placeholder="57" maxlength="10"></label>
        </div>
    </fieldset>
    <fieldset>
        <legend>交付信息</legend>
        <div class="form-grid">
            <label><span>交付方式 <em>必填</em></span><select name="delivery_method" required><option value="direct_mail" <?= $values['delivery_method'] === 'direct_mail' ? 'selected' : '' ?>>邮寄 / Direct Mail</option><option value="eyeball" <?= $values['delivery_method'] === 'eyeball' ? 'selected' : '' ?>>当面交换 / Eyeball QSL</option></select></label>
            <label><span>交付日期 / Date <em>必填</em></span><input name="sent_at" type="date" value="<?= e($values['sent_at']) ?>" required></label>
            <label class="full-field"><span>内部备注</span><textarea name="note" rows="4" maxlength="500" placeholder="仅后台可见，不会展示给收件人。"><?= e($values['note']) ?></textarea></label>
        </div>
    </fieldset>
    <fieldset data-postal-fields>
        <legend>邮寄与提醒资料</legend>
        <p class="field-help">Direct Mail 必填；资料加密保存，仅后台和邮件提醒使用。Eyeball QSL 不需要填写。</p>
        <div class="form-grid">
            <label><span>收件人</span><input name="recipient_name" value="<?= e($values['recipient_name']) ?>" maxlength="100" data-postal-required autocomplete="name"></label>
            <label><span>收件邮箱</span><input name="recipient_email" type="email" value="<?= e($values['recipient_email']) ?>" maxlength="254" data-postal-required autocomplete="email"></label>
            <label><span>联系电话</span><input name="recipient_phone" type="tel" value="<?= e($values['recipient_phone']) ?>" maxlength="40" data-postal-required autocomplete="tel"></label>
            <label><span>邮寄范围</span><select name="mail_scope" data-postal-required><option value="domestic" <?= $values['mail_scope'] === 'domestic' ? 'selected' : '' ?>>国内 / Domestic（7 天提醒）</option><option value="international" <?= $values['mail_scope'] === 'international' ? 'selected' : '' ?>>国际 / International（30 天提醒）</option></select></label>
            <label class="full-field"><span>国家或地区</span><input name="country_name" value="<?= e($values['country_name']) ?>" maxlength="100" data-postal-required autocomplete="country-name"></label>
            <label class="full-field"><span>完整邮寄地址</span><textarea name="recipient_address" rows="5" maxlength="1000" data-postal-required autocomplete="street-address"><?= e($values['recipient_address']) ?></textarea></label>
        </div>
    </fieldset>
    <div class="form-actions"><button class="button button-primary" type="submit">保存并生成二维码</button><a class="button button-secondary" href="<?= e(url('admin/')) ?>">取消</a></div>
</form>
<script src="<?= e(asset_url('assets/js/admin-card.js')) ?>" defer></script>
<?php admin_footer(); ?>

