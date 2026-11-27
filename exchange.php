<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: __DIR__, '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';

$values = [
    'callsign' => '', 'recipient_name' => '', 'email' => '', 'phone' => '',
    'address' => '', 'country_name' => '中国 / China', 'mail_scope' => 'domestic',
    'qso_at' => '', 'band' => '', 'mode' => '',
];
$errors = [];
$success = $_SESSION['exchange_success'] ?? null;
unset($_SESSION['exchange_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($values) as $key) {
        $values[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $values['callsign'] = normalize_callsign($values['callsign']);
    $values['band'] = strtoupper($values['band']);
    $values['mode'] = strtoupper($values['mode']);
    $returnPostage = ($_POST['return_postage'] ?? '') === '1';
    $privacyConsent = ($_POST['privacy_consent'] ?? '') === '1';
    $qsoAt = null;

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = '页面已过期，请刷新后重试。 / Session expired. Please refresh.';
    }
    if ((string) ($_POST['website_url'] ?? '') !== '') {
        $errors[] = '申请无法提交，请稍后重试。 / Unable to submit the request.';
    }
    if (!valid_callsign($values['callsign'])) {
        $errors[] = '请输入有效呼号。 / Enter a valid callsign.';
    }
    if ($values['recipient_name'] === '' || text_length($values['recipient_name']) > 100) {
        $errors[] = '请填写 100 字以内的收件人姓名。 / Enter the recipient name.';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || text_length($values['email']) > 254) {
        $errors[] = '请输入有效邮箱。 / Enter a valid email address.';
    }
    if (!preg_match('/^[0-9+().\-\s]{5,40}$/', $values['phone'])) {
        $errors[] = '请输入有效联系电话。 / Enter a valid phone number.';
    }
    if (text_length($values['address']) < 10 || text_length($values['address']) > 1000) {
        $errors[] = '请填写完整邮寄地址。 / Enter a complete mailing address.';
    }
    if ($values['country_name'] === '' || text_length($values['country_name']) > 100) {
        $errors[] = '请填写国家或地区。 / Enter the country or region.';
    }
    if (!in_array($values['mail_scope'], ['domestic', 'international'], true)) {
        $errors[] = '请选择国内或国际邮寄。 / Select domestic or international mail.';
    }
    if (!$returnPostage) {
        $errors[] = '必须确认随卡附上回卡邮资，才可申请交换。 / Return postage confirmation is required.';
    }
    if (!$privacyConsent) {
        $errors[] = '请同意仅为 QSL 邮寄与提醒处理所填资料。 / Please consent to data processing for the QSL exchange.';
    }
    if ($values['qso_at'] !== '') {
        $qsoDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $values['qso_at'], new DateTimeZone('UTC'));
        if (!$qsoDate || $qsoDate->format('Y-m-d\TH:i') !== $values['qso_at']) {
            $errors[] = 'QSO 日期时间格式不正确。 / Invalid QSO date and time.';
        } else {
            $qsoAt = $qsoDate->format('Y-m-d H:i:s');
        }
    }
    if (text_length($values['band']) > 20 || text_length($values['mode']) > 20) {
        $errors[] = '频段和模式不能超过 20 个字符。 / Band and mode are too long.';
    }

    if (!$errors) {
        $retryAfter = rate_limit_hit('exchange_request', 5, 86400);
        if ($retryAfter > 0) {
            $errors[] = '今日申请次数已达上限，请稍后再试。 / Daily request limit reached.';
        }
    }

    if (!$errors) {
        do {
            $publicId = 'REQ-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            $check = db()->prepare('SELECT 1 FROM qsl_exchange_requests WHERE public_id = :id');
            $check->execute(['id' => $publicId]);
        } while ($check->fetchColumn());

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('INSERT INTO qsl_exchange_requests (public_id, callsign, recipient_name_cipher, email_cipher, email_hash, phone_cipher, address_cipher, country_name, mail_scope, qso_at, band, mode, return_postage_confirmed, privacy_consent, requester_ip_hash) VALUES (:public_id, :callsign, :recipient_name, :email, :email_hash, :phone, :address, :country_name, :mail_scope, :qso_at, :band, :mode, 1, 1, :ip_hash)');
            $stmt->execute([
                'public_id' => $publicId,
                'callsign' => $values['callsign'],
                'recipient_name' => encrypt_private_value($values['recipient_name']),
                'email' => encrypt_private_value(strtolower($values['email'])),
                'email_hash' => private_email_hash($values['email']),
                'phone' => encrypt_private_value($values['phone']),
                'address' => encrypt_private_value($values['address']),
                'country_name' => $values['country_name'],
                'mail_scope' => $values['mail_scope'],
                'qso_at' => $qsoAt,
                'band' => $values['band'] ?: null,
                'mode' => $values['mode'] ?: null,
                'ip_hash' => client_ip_hash(),
            ]);
            $requestId = (int) $pdo->lastInsertId();
            audit_log('public', 'exchange_request_created', 'exchange_request', $requestId, '收到 QSL 交换申请：' . $values['callsign']);
            queue_exchange_request_emails($requestId, $publicId, $values['callsign'], strtolower($values['email']));
            $pdo->commit();
            $_SESSION['exchange_success'] = ['public_id' => $publicId, 'callsign' => $values['callsign']];
            header('Location: ' . url('exchange.php?submitted=1'), true, 303);
            exit;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Exchange request failed: ' . $error->getMessage());
            $errors[] = '申请暂时无法保存，请稍后重试。 / Unable to save the request. Please try again.';
        }
    }
}

page_header('申请交换 QSL', '提交纸质 QSL 交换申请；完成资料与回卡邮资确认后显示寄卡地址。', 'inner-page exchange-page');
?>
<section class="page-hero compact-hero section-shell">
    <p class="eyebrow">REQUEST A PAPER QSL</p>
    <h1>申请交换 QSL <small lang="en">Request a QSL exchange</small></h1>
    <p class="bilingual-copy"><span>适用于你先将纸质卡片寄给本站的情况。填写完整邮寄资料并确认附带回卡邮资后，本站地址才会显示。</span><span class="en-copy" lang="en">Use this form when you will mail your paper card first. The station address is revealed only after complete details and return-postage confirmation.</span></p>
</section>

<section class="content-section section-shell narrow-shell">
<?php if (is_array($success)): ?>
    <div class="exchange-success notice notice-success" role="status">
        <strong>申请已登记 / Request received</strong>
        <span>编号 <?= e($success['public_id']) ?> · <?= e($success['callsign']) ?></span>
    </div>
    <div class="revealed-address">
        <p class="eyebrow">MAILING ADDRESS UNLOCKED</p>
        <h2>寄卡地址 / Mailing address</h2>
        <address id="station-address"><?= nl2br(e(config('station.address'))) ?></address>
        <button class="button button-primary" type="button" data-copy-target="station-address" data-copy-label="复制地址 / Copy address">复制地址 / Copy address</button>
        <p class="bilingual-copy"><span>请在信封或卡片中附上回卡邮资，并保留申请编号。</span><span class="en-copy" lang="en">Include return postage and keep your request reference.</span></p>
    </div>
<?php else: ?>
    <?php if ($errors): ?><div class="notice notice-error" role="alert"><strong>请修正以下内容 / Please check</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form class="admin-form exchange-form" method="post" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="honeypot" aria-hidden="true">Website<input name="website_url" tabindex="-1" autocomplete="off"></label>
        <fieldset>
            <legend>通联资料 / QSO details</legend>
            <div class="form-grid">
                <label><span>你的呼号 / Callsign <em>必填</em></span><input name="callsign" value="<?= e($values['callsign']) ?>" maxlength="24" placeholder="W1AW" required></label>
                <label><span>QSO 日期时间 / UTC</span><input name="qso_at" type="datetime-local" value="<?= e($values['qso_at']) ?>"></label>
                <label><span>频段 / Band</span><input name="band" value="<?= e($values['band']) ?>" maxlength="20" placeholder="20M"></label>
                <label><span>模式 / Mode</span><input name="mode" value="<?= e($values['mode']) ?>" maxlength="20" placeholder="SSB / CW / FT8"></label>
            </div>
        </fieldset>
        <fieldset>
            <legend>收件资料 / Mailing details</legend>
            <div class="form-grid">
                <label><span>收件人 / Recipient <em>必填</em></span><input name="recipient_name" value="<?= e($values['recipient_name']) ?>" maxlength="100" autocomplete="name" required></label>
                <label><span>邮箱 / Email <em>必填</em></span><input name="email" type="email" value="<?= e($values['email']) ?>" maxlength="254" autocomplete="email" required></label>
                <label><span>电话 / Phone <em>必填</em></span><input name="phone" type="tel" value="<?= e($values['phone']) ?>" maxlength="40" autocomplete="tel" required></label>
                <label><span>邮寄范围 / Mail region <em>必填</em></span><select name="mail_scope" required><option value="domestic" <?= $values['mail_scope'] === 'domestic' ? 'selected' : '' ?>>国内 / Domestic</option><option value="international" <?= $values['mail_scope'] === 'international' ? 'selected' : '' ?>>国际 / International</option></select></label>
                <label class="full-field"><span>国家或地区 / Country or region <em>必填</em></span><input name="country_name" value="<?= e($values['country_name']) ?>" maxlength="100" autocomplete="country-name" required></label>
                <label class="full-field"><span>完整邮寄地址 / Full postal address <em>必填</em></span><textarea name="address" rows="5" maxlength="1000" autocomplete="street-address" required><?= e($values['address']) ?></textarea></label>
            </div>
        </fieldset>
        <fieldset class="consent-fieldset">
            <legend>必要确认 / Required confirmations</legend>
            <label class="check-option"><input type="checkbox" name="return_postage" value="1" <?= isset($_POST['return_postage']) ? 'checked' : '' ?> required><span><strong>我会随卡附上回卡邮资。</strong><small>I will include sufficient return postage with my card.</small></span></label>
            <label class="check-option"><input type="checkbox" name="privacy_consent" value="1" <?= isset($_POST['privacy_consent']) ? 'checked' : '' ?> required><span><strong>我同意资料仅用于本次 QSL 邮寄、提醒与台账留痕。</strong><small>I consent to using these details only for this QSL exchange, notifications and audit records.</small></span></label>
        </fieldset>
        <button class="button button-primary button-block" type="submit">提交并显示寄卡地址 / Submit & reveal address</button>
    </form>
<?php endif; ?>
</section>
<?php page_footer(); ?>
