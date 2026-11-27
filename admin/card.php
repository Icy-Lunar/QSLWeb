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
$audit = db()->prepare("SELECT * FROM audit_logs WHERE entity_type = 'qsl_card' AND entity_id = :id ORDER BY created_at DESC LIMIT 30");
$audit->execute(['id' => $id]);
$auditLogs = $audit->fetchAll();
$name = decrypt_private_value($card['recipient_name_cipher'] ?? null);
$email = decrypt_private_value($card['recipient_email_cipher'] ?? null);
$phone = decrypt_private_value($card['recipient_phone_cipher'] ?? null);
$address = decrypt_private_value($card['recipient_address_cipher'] ?? null);
$isOverdue = $card['status'] === 'sent' && $card['reminder_due_at'] && strtotime($card['reminder_due_at']) <= time();

admin_header('卡片 ' . $card['recipient_callsign']);
?>
<section class="admin-title-row">
    <div><p class="eyebrow"><?= e($card['public_id']) ?></p><h1><?= e($card['recipient_callsign']) ?></h1><p><?= e(card_direction_label($card['direction'] ?? 'outbound_first')) ?> · <?= e(card_status_label($card['status'])) ?></p></div>
    <div class="header-actions"><a class="button button-primary" href="<?= e(url('admin/print.php?id=' . $card['id'])) ?>">打印二维码</a><a class="button button-secondary" href="<?= e(url('admin/')) ?>">返回台账</a></div>
</section>
<?php if ($isOverdue): ?><div class="notice notice-error" role="alert"><strong>未收妥提醒</strong><span>已超过 <?= e($card['mail_scope'] === 'international' ? config('reminders.international_days') : config('reminders.domestic_days')) ?> 天确认期限，通知任务会提醒管理员和收件人。</span></div><?php endif; ?>

<div class="request-detail-grid">
    <section class="admin-form">
        <h2>卡片与提醒</h2>
        <dl class="detail-list">
            <div><dt>流程</dt><dd><?= e(card_direction_label($card['direction'] ?? 'outbound_first')) ?></dd></div>
            <div><dt>范围</dt><dd><?= e($card['delivery_method'] === 'eyeball' ? 'Eyeball QSL' : mail_scope_label($card['mail_scope'] ?? 'domestic')) ?></dd></div>
            <div><dt>交付日期</dt><dd><?= e($card['sent_at']) ?></dd></div>
            <div><dt>提醒期限</dt><dd><?= e($card['reminder_due_at'] ?: '—') ?></dd></div>
            <div><dt>确认时间</dt><dd><?= e($card['confirmed_at'] ?: '—') ?></dd></div>
            <div><dt>邮件已排队</dt><dd><?= e($card['reminder_queued_at'] ?: '—') ?></dd></div>
            <div><dt>QSO UTC</dt><dd><?= e($card['qso_at'] ?: '—') ?></dd></div>
            <div><dt>频段 / 模式</dt><dd><?= e(trim(($card['band'] ?? '') . ' ' . ($card['mode'] ?? '')) ?: '—') ?></dd></div>
            <?php if ($card['exchange_request_id']): ?><div class="full-detail"><dt>交换申请</dt><dd><a class="table-link" href="<?= e(url('admin/request.php?id=' . $card['exchange_request_id'])) ?>">查看关联申请 #<?= (int) $card['exchange_request_id'] ?></a></dd></div><?php endif; ?>
        </dl>
    </section>
    <section class="admin-form">
        <h2>收件资料</h2>
        <?php if ($card['delivery_method'] === 'eyeball'): ?><p class="field-help">Eyeball QSL 不需要邮寄资料。</p><?php else: ?>
        <dl class="detail-list">
            <div><dt>收件人</dt><dd><?= e($name ?: '—') ?></dd></div>
            <div><dt>国家或地区</dt><dd><?= e($card['country_name'] ?: '—') ?></dd></div>
            <div><dt>邮箱</dt><dd><?= $email ? '<a href="mailto:' . e($email) . '">' . e($email) . '</a>' : '—' ?></dd></div>
            <div><dt>电话</dt><dd><?= $phone ? '<a href="tel:' . e($phone) . '">' . e($phone) . '</a>' : '—' ?></dd></div>
            <div class="full-detail"><dt>地址</dt><dd id="card-address"><?= $address ? nl2br(e($address)) : '—' ?></dd></div>
        </dl>
        <?php if ($address): ?><button class="button button-secondary" type="button" data-copy-target="card-address" data-copy-label="复制收件地址">复制收件地址</button><?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<section class="audit-panel">
    <div class="section-mini-heading"><div><p class="eyebrow">CARD AUDIT</p><h2>卡片留痕</h2></div></div>
    <ol class="audit-list"><?php if (!$auditLogs): ?><li>暂无单卡操作记录。</li><?php endif; ?><?php foreach ($auditLogs as $log): ?><li><time><?= e($log['created_at']) ?></time><span><?= e($log['summary']) ?></span><small><?= e($log['actor_type']) ?></small></li><?php endforeach; ?></ol>
</section>
<?php admin_footer(); ?>
