<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';
require_admin();

$cardFilter = (string) ($_GET['card_status'] ?? 'all');
$requestFilter = (string) ($_GET['request_status'] ?? 'active');
$allowedCardFilters = ['all', 'sent', 'confirmed', 'overdue'];
$allowedRequestFilters = ['active', 'pending', 'inbound_received', 'return_sent', 'completed', 'rejected', 'all'];
if (!in_array($cardFilter, $allowedCardFilters, true)) {
    $cardFilter = 'all';
}
if (!in_array($requestFilter, $allowedRequestFilters, true)) {
    $requestFilter = 'active';
}

$cardStats = db()->query("SELECT COUNT(*) total, SUM(status = 'sent') pending, SUM(status = 'confirmed') confirmed, SUM(direction = 'outbound_first') outbound_first, SUM(direction = 'return_for_inbound') return_cards, SUM(direction = 'eyeball') eyeball FROM qsl_cards")->fetch();
$requestStats = db()->query("SELECT COUNT(*) total, SUM(status = 'pending') pending, SUM(status = 'inbound_received') received, SUM(status = 'return_sent') return_sent, SUM(status = 'completed') completed, SUM(status = 'rejected') rejected FROM qsl_exchange_requests")->fetch();
$overdueCount = (int) db()->query("SELECT COUNT(*) FROM qsl_cards WHERE status = 'sent' AND reminder_due_at IS NOT NULL AND reminder_due_at <= NOW()")->fetchColumn();
$mailStats = db()->query("SELECT SUM(status = 'pending') pending_mail, SUM(status = 'failed') failed_mail FROM email_notifications")->fetch();

$cardSql = 'SELECT * FROM qsl_cards';
$cardParams = [];
if ($cardFilter === 'overdue') {
    $cardSql .= " WHERE status = 'sent' AND reminder_due_at IS NOT NULL AND reminder_due_at <= NOW()";
} elseif ($cardFilter !== 'all') {
    $cardSql .= ' WHERE status = :status';
    $cardParams['status'] = $cardFilter;
}
$cardSql .= ' ORDER BY created_at DESC LIMIT 100';
$cardStmt = db()->prepare($cardSql);
$cardStmt->execute($cardParams);
$cards = $cardStmt->fetchAll();

$requestSql = 'SELECT * FROM qsl_exchange_requests';
$requestParams = [];
if ($requestFilter === 'active') {
    $requestSql .= " WHERE status IN ('pending', 'inbound_received', 'return_sent')";
} elseif ($requestFilter !== 'all') {
    $requestSql .= ' WHERE status = :status';
    $requestParams['status'] = $requestFilter;
}
$requestSql .= ' ORDER BY created_at DESC LIMIT 100';
$requestStmt = db()->prepare($requestSql);
$requestStmt->execute($requestParams);
$requests = $requestStmt->fetchAll();

$dashboardUrl = static function (array $changes = [], string $anchor = '') use ($cardFilter, $requestFilter): string {
    $query = http_build_query(array_merge([
        'card_status' => $cardFilter,
        'request_status' => $requestFilter,
    ], $changes));
    return url('admin/?' . $query . ($anchor !== '' ? '#' . $anchor : ''));
};

$requestNextStep = static function (string $status): string {
    return match ($status) {
        'pending' => '等待对方寄卡到站',
        'inbound_received' => '需要生成并寄出回卡',
        'return_sent' => '等待对方扫码确认',
        'completed' => '交换流程已完成',
        'rejected' => '申请已结束',
        default => '查看记录',
    };
};

$auditLogs = db()->query('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 12')->fetchAll();
$flash = pull_flash();

admin_header('QSL 总看板');
?>
<section class="admin-title-row dashboard-title-row">
    <div>
        <p class="eyebrow">QSL OPERATIONS</p>
        <h1>QSL 总看板</h1>
        <p>我方寄出与对方来卡统一管理；先辨认流程，再处理对应记录。</p>
    </div>
    <a class="button button-primary" href="<?= e(url('admin/new.php')) ?>">登记我方寄出的卡片</a>
</section>
<?php if ($flash): ?><div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>

<section class="dashboard-flow-grid" aria-label="QSL 交换流程概览">
    <article class="flow-lane flow-lane-outbound">
        <header class="flow-lane-head">
            <div><p class="eyebrow">OUTBOUND</p><h2>我方寄出</h2></div>
            <a class="text-link" href="#outbound-records">查看记录</a>
        </header>
        <p class="flow-description">我先寄卡、交换申请的回卡，以及 Eyeball 当面交换，都会形成卡片记录。</p>
        <ol class="flow-steps" aria-label="我方寄出流程">
            <li>登记卡片</li><li>打印二维码</li><li>交付卡片</li><li>对方扫码确认</li>
        </ol>
        <dl class="flow-metrics">
            <div><dt><?= (int) ($cardStats['pending'] ?? 0) ?></dt><dd>等待确认</dd></div>
            <div class="<?= $overdueCount > 0 ? 'metric-alert' : '' ?>"><dt><?= $overdueCount ?></dt><dd>超期未确认</dd></div>
            <div><dt><?= (int) ($cardStats['confirmed'] ?? 0) ?></dt><dd>已确认</dd></div>
        </dl>
    </article>

    <article class="flow-lane flow-lane-inbound">
        <header class="flow-lane-head">
            <div><p class="eyebrow">INBOUND</p><h2>对方先寄给我</h2></div>
            <a class="text-link" href="#incoming-requests">查看申请</a>
        </header>
        <p class="flow-description">对方提交交换申请并先寄卡；收到后在申请详情中登记来卡，再生成回卡。</p>
        <ol class="flow-steps" aria-label="对方来卡流程">
            <li>收到申请</li><li>等待来卡</li><li>确认收妥</li><li>生成回卡</li>
        </ol>
        <dl class="flow-metrics">
            <div><dt><?= (int) ($requestStats['pending'] ?? 0) ?></dt><dd>等待来卡</dd></div>
            <div class="<?= (int) ($requestStats['received'] ?? 0) > 0 ? 'metric-action' : '' ?>"><dt><?= (int) ($requestStats['received'] ?? 0) ?></dt><dd>待生成回卡</dd></div>
            <div><dt><?= (int) ($requestStats['return_sent'] ?? 0) ?></dt><dd>回卡待确认</dd></div>
        </dl>
    </article>
</section>

<?php if (!config('smtp.host')): ?><div class="notice notice-error" role="alert"><strong>SMTP 尚未配置</strong><span>申请与确认邮件会进入队列，但不会发送。请参照操作文档配置并运行通知任务。</span></div><?php endif; ?>

<section class="admin-tasks dashboard-tasks" aria-labelledby="admin-tasks-title">
    <div class="section-mini-heading">
        <div><p class="eyebrow">ACTION REQUIRED</p><h2 id="admin-tasks-title">需要关注</h2></div>
        <span class="section-hint">点击卡片直接定位到对应列表</span>
    </div>
    <div class="task-grid">
        <a class="<?= $overdueCount > 0 ? 'task-alert' : '' ?>" href="<?= e($dashboardUrl(['card_status' => 'overdue'], 'outbound-records')) ?>"><strong><?= $overdueCount ?></strong><span>我方寄出超期未确认</span></a>
        <a class="<?= (int) ($requestStats['received'] ?? 0) > 0 ? 'task-action' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'inbound_received'], 'incoming-requests')) ?>"><strong><?= (int) ($requestStats['received'] ?? 0) ?></strong><span>来卡已收，待生成回卡</span></a>
        <a href="<?= e($dashboardUrl(['request_status' => 'pending'], 'incoming-requests')) ?>"><strong><?= (int) ($requestStats['pending'] ?? 0) ?></strong><span>等待对方来卡</span></a>
        <a class="<?= (int) ($mailStats['failed_mail'] ?? 0) > 0 ? 'task-alert' : '' ?>" href="<?= e(url('admin/notifications.php?status=failed')) ?>"><strong><?= (int) ($mailStats['failed_mail'] ?? 0) ?></strong><span>邮件发送失败</span></a>
    </div>
</section>

<section class="admin-ledger-section" id="outbound-records" aria-labelledby="outbound-title">
    <div class="ledger-section-head">
        <div><p class="eyebrow">CARDS I DELIVER</p><h2 id="outbound-title">我方寄出的卡片</h2><p>包含我方先寄、给来卡申请的回卡，以及 Eyeball 卡片。</p></div>
        <dl class="ledger-total"><dt><?= (int) ($cardStats['total'] ?? 0) ?></dt><dd>全部记录</dd></dl>
    </div>
    <nav class="filter-tabs" aria-label="筛选我方寄出卡片">
        <a class="<?= $cardFilter === 'all' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['card_status' => 'all'], 'outbound-records')) ?>">全部</a>
        <a class="<?= $cardFilter === 'sent' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['card_status' => 'sent'], 'outbound-records')) ?>">等待确认</a>
        <a class="<?= $cardFilter === 'confirmed' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['card_status' => 'confirmed'], 'outbound-records')) ?>">已确认</a>
        <a class="<?= $cardFilter === 'overdue' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['card_status' => 'overdue'], 'outbound-records')) ?>">超期未确认</a>
    </nav>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">收件呼号</th><th scope="col">流程</th><th scope="col">QSO</th><th scope="col">交付日期</th><th scope="col">对方确认</th><th scope="col"><span class="sr-only">操作</span></th></tr></thead>
            <tbody>
            <?php if (!$cards): ?><tr><td colspan="6" class="empty-cell">当前筛选下没有我方寄出的卡片。</td></tr><?php endif; ?>
            <?php foreach ($cards as $card): ?>
                <tr>
                    <td data-label="收件呼号"><strong><?= e($card['recipient_callsign']) ?></strong><small class="cell-subtext"><?= e($card['public_id']) ?></small></td>
                    <td data-label="流程"><?= e(card_direction_label($card['direction'] ?? 'outbound_first')) ?><small class="cell-subtext"><?= e($card['delivery_method'] === 'direct_mail' ? mail_scope_label($card['mail_scope'] ?? 'domestic') : 'Eyeball QSL') ?></small></td>
                    <td data-label="QSO"><?= e(trim(($card['band'] ?? '') . ' ' . ($card['mode'] ?? '')) ?: '—') ?></td>
                    <td data-label="交付日期"><?= e($card['sent_at']) ?></td>
                    <td data-label="对方确认"><span class="status-badge status-<?= e($card['status']) ?>"><?= e(card_status_label($card['status'])) ?></span><?php if ($card['status'] === 'sent' && $card['reminder_due_at'] && strtotime($card['reminder_due_at']) <= time()): ?><small class="cell-alert">已超过提醒期限</small><?php endif; ?></td>
                    <td data-label="操作"><a class="table-link" href="<?= e(url('admin/card.php?id=' . $card['id'])) ?>">查看</a> · <a class="table-link" href="<?= e(url('admin/print.php?id=' . $card['id'])) ?>">打印</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-ledger-section" id="incoming-requests" aria-labelledby="incoming-title">
    <div class="ledger-section-head">
        <div><p class="eyebrow">CARDS COMING TO ME</p><h2 id="incoming-title">对方寄给我的卡片</h2><p>从地址申请开始跟踪：等待来卡、确认收妥、生成回卡，直到交换完成。</p></div>
        <dl class="ledger-total"><dt><?= (int) ($requestStats['total'] ?? 0) ?></dt><dd>全部申请</dd></dl>
    </div>
    <nav class="filter-tabs" aria-label="筛选对方来卡申请">
        <a class="<?= $requestFilter === 'active' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'active'], 'incoming-requests')) ?>">进行中</a>
        <a class="<?= $requestFilter === 'pending' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'pending'], 'incoming-requests')) ?>">等待来卡</a>
        <a class="<?= $requestFilter === 'inbound_received' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'inbound_received'], 'incoming-requests')) ?>">待生成回卡</a>
        <a class="<?= $requestFilter === 'return_sent' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'return_sent'], 'incoming-requests')) ?>">回卡已寄</a>
        <a class="<?= $requestFilter === 'completed' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'completed'], 'incoming-requests')) ?>">已完成</a>
        <a class="<?= $requestFilter === 'rejected' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'rejected'], 'incoming-requests')) ?>">已拒绝</a>
        <a class="<?= $requestFilter === 'all' ? 'active' : '' ?>" href="<?= e($dashboardUrl(['request_status' => 'all'], 'incoming-requests')) ?>">全部</a>
    </nav>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">申请与呼号</th><th scope="col">寄送范围</th><th scope="col">申请时间</th><th scope="col">当前阶段</th><th scope="col">下一步</th><th scope="col"><span class="sr-only">操作</span></th></tr></thead>
            <tbody>
            <?php if (!$requests): ?><tr><td colspan="6" class="empty-cell">当前筛选下没有对方来卡申请。</td></tr><?php endif; ?>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td data-label="申请与呼号"><strong><?= e($request['callsign']) ?></strong><small class="cell-subtext"><?= e($request['public_id']) ?></small></td>
                    <td data-label="寄送范围"><?= e(mail_scope_label($request['mail_scope'])) ?></td>
                    <td data-label="申请时间"><?= e($request['created_at']) ?></td>
                    <td data-label="当前阶段"><span class="status-badge request-status-<?= e($request['status']) ?>"><?= e(exchange_status_label($request['status'])) ?></span></td>
                    <td data-label="下一步"><?= e($requestNextStep($request['status'])) ?></td>
                    <td data-label="操作"><a class="table-link" href="<?= e(url('admin/request.php?id=' . $request['id'])) ?>"><?= in_array($request['status'], ['pending', 'inbound_received'], true) ? '处理' : '查看' ?></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="audit-panel dashboard-audit" id="audit-trail">
    <div class="section-mini-heading"><div><p class="eyebrow">AUDIT TRAIL</p><h2>最近操作留痕</h2></div><a class="text-link" href="<?= e(url('admin/notifications.php')) ?>">查看邮件队列</a></div>
    <ol class="audit-list">
        <?php if (!$auditLogs): ?><li class="empty-cell">暂无操作记录。</li><?php endif; ?>
        <?php foreach ($auditLogs as $log): ?><li><time><?= e($log['created_at']) ?></time><span><?= e($log['summary']) ?></span><small><?= e($log['actor_type']) ?></small></li><?php endforeach; ?>
    </ol>
</section>
<?php admin_footer(); ?>
