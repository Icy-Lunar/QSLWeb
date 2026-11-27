<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash('error', '页面已过期，请重新操作。');
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'retry_failed') {
            $updated = db()->exec("UPDATE email_notifications SET status = 'pending', attempts = 0, next_attempt_at = NOW(), last_error = NULL WHERE status = 'failed'");
            audit_log('admin', 'email_queue_retried', 'email_notification', null, '管理员重新排队失败邮件：' . (int) $updated . ' 封');
            flash('success', '失败邮件已重新进入待发送队列。');
        } elseif ($action === 'process_now') {
            $queued = queue_due_card_reminders();
            $result = process_email_queue(10);
            $message = $result['skipped']
                ? 'SMTP 尚未配置，邮件仍保留在队列中。'
                : "已新增 {$queued} 项提醒，发送 {$result['sent']} 封，失败 {$result['failed']} 封。";
            audit_log('admin', 'email_queue_processed', 'email_notification', null, $message);
            flash($result['failed'] > 0 ? 'error' : 'success', $message);
        }
    }
    header('Location: ' . url('admin/notifications.php'));
    exit;
}

$filter = $_GET['status'] ?? 'active';
$allowed = ['active', 'pending', 'failed', 'sent', 'all'];
if (!in_array($filter, $allowed, true)) {
    $filter = 'active';
}
$stats = db()->query("SELECT COUNT(*) total, SUM(status = 'pending') pending, SUM(status = 'failed') failed, SUM(status = 'sent') sent FROM email_notifications")->fetch();
$sql = 'SELECT * FROM email_notifications';
$params = [];
if ($filter === 'active') {
    $sql .= " WHERE status IN ('pending', 'failed')";
} elseif ($filter !== 'all') {
    $sql .= ' WHERE status = :status';
    $params['status'] = $filter;
}
$sql .= ' ORDER BY created_at DESC LIMIT 100';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$notifications = $stmt->fetchAll();
$flash = pull_flash();

admin_header('邮件通知');
?>
<section class="admin-title-row">
    <div><p class="eyebrow">EMAIL OUTBOX</p><h1>邮件通知队列</h1><p>申请回执、扫码收妥和 7/30 天未确认提醒均在此留痕。</p></div>
    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="process_now"><button class="button button-primary" type="submit">立即处理队列</button></form>
</section>
<?php if ($flash): ?><div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
<?php if (!config('smtp.host')): ?><div class="notice notice-error" role="alert">SMTP 尚未配置。队列会保留，但不会发送邮件。</div><?php endif; ?>

<dl class="admin-stats admin-stats-four">
    <div><dt><?= (int) ($stats['total'] ?? 0) ?></dt><dd>全部通知</dd></div>
    <div><dt><?= (int) ($stats['pending'] ?? 0) ?></dt><dd>等待发送</dd></div>
    <div><dt><?= (int) ($stats['failed'] ?? 0) ?></dt><dd>发送失败</dd></div>
    <div><dt><?= (int) ($stats['sent'] ?? 0) ?></dt><dd>已发送</dd></div>
</dl>

<div class="filter-tabs" aria-label="筛选邮件通知">
    <a class="<?= $filter === 'active' ? 'active' : '' ?>" href="?status=active">待处理</a>
    <a class="<?= $filter === 'pending' ? 'active' : '' ?>" href="?status=pending">等待发送</a>
    <a class="<?= $filter === 'failed' ? 'active' : '' ?>" href="?status=failed">失败</a>
    <a class="<?= $filter === 'sent' ? 'active' : '' ?>" href="?status=sent">已发送</a>
    <a class="<?= $filter === 'all' ? 'active' : '' ?>" href="?status=all">全部</a>
</div>

<?php if ((int) ($stats['failed'] ?? 0) > 0): ?><form method="post" class="queue-retry-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="retry_failed"><button class="button button-secondary" type="submit">重新排队全部失败邮件</button></form><?php endif; ?>

<div class="table-wrap">
    <table>
        <thead><tr><th scope="col">事件</th><th scope="col">收件类型</th><th scope="col">主题</th><th scope="col">状态</th><th scope="col">尝试</th><th scope="col">时间</th></tr></thead>
        <tbody>
        <?php if (!$notifications): ?><tr><td colspan="6" class="empty-cell">当前筛选下没有邮件记录。</td></tr><?php endif; ?>
        <?php foreach ($notifications as $notification): ?>
            <tr>
                <td data-label="事件"><code><?= e($notification['event_type']) ?></code></td>
                <td data-label="收件类型"><?= $notification['recipient_kind'] === 'admin' ? '管理员' : '通联用户' ?></td>
                <td data-label="主题"><?= e($notification['subject']) ?><?php if ($notification['last_error']): ?><small class="cell-alert"><?= e($notification['last_error']) ?></small><?php endif; ?></td>
                <td data-label="状态"><span class="status-badge mail-status-<?= e($notification['status']) ?>"><?= e($notification['status']) ?></span></td>
                <td data-label="尝试"><?= (int) $notification['attempts'] ?>/5</td>
                <td data-label="时间"><?= e($notification['sent_at'] ?: $notification['next_attempt_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php admin_footer(); ?>
