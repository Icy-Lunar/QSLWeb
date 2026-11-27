<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';
require_admin();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(404);
    exit('申请不存在');
}
$stmt = db()->prepare('SELECT * FROM qsl_exchange_requests WHERE id = :id');
$stmt->execute(['id' => $id]);
$request = $stmt->fetch();
if (!$request) {
    http_response_code(404);
    exit('申请不存在');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        flash('error', '页面已过期，请重新操作。');
        header('Location: ' . url('admin/request.php?id=' . $id));
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    $pdo = db();

    if ($action === 'save_note') {
        $note = trim((string) ($_POST['admin_note'] ?? ''));
        if (text_length($note) > 500) {
            flash('error', '内部备注不能超过 500 个字符。');
        } else {
            $update = $pdo->prepare('UPDATE qsl_exchange_requests SET admin_note = :note WHERE id = :id');
            $update->execute(['note' => $note ?: null, 'id' => $id]);
            audit_log('admin', 'exchange_note_updated', 'exchange_request', (int) $id, '更新交换申请内部备注：' . $request['callsign']);
            flash('success', '内部备注已保存。');
        }
    } elseif ($action === 'mark_received') {
        $update = $pdo->prepare("UPDATE qsl_exchange_requests SET status = 'inbound_received', inbound_received_at = NOW() WHERE id = :id AND status = 'pending'");
        $update->execute(['id' => $id]);
        if ($update->rowCount() === 1) {
            audit_log('admin', 'inbound_qsl_received', 'exchange_request', (int) $id, '管理员确认收到对方来卡：' . $request['callsign']);
            queue_email_notification('inbound-received-user-' . $id, 'inbound_received', 'exchange_request', (int) $id, 'user', decrypt_private_value($request['email_cipher']), '[QSL] 来卡已收到 / Your card has arrived', "你好 {$request['callsign']}，\n\n本站已经收到你的纸质 QSL，接下来将准备回卡。\nYour paper QSL has arrived. A return card will be prepared.\n\n申请编号 / Reference: {$request['public_id']}\n73!\n");
            flash('success', '已标记来卡收妥，可以生成回卡。');
        } else {
            flash('error', '申请状态已变化，请刷新后重试。');
        }
    } elseif ($action === 'create_return') {
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT * FROM qsl_exchange_requests WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            $lockedRequest = $lock->fetch();
            if (!$lockedRequest || $lockedRequest['status'] !== 'inbound_received' || $lockedRequest['return_card_id'] !== null) {
                throw new DomainException('The request is no longer eligible for a return card.');
            }
            $cardId = create_qsl_card_record([
                'recipient_callsign' => $lockedRequest['callsign'],
                'delivery_method' => 'direct_mail',
                'direction' => 'return_for_inbound',
                'mail_scope' => $lockedRequest['mail_scope'],
                'recipient_name' => decrypt_private_value($lockedRequest['recipient_name_cipher']),
                'recipient_email' => decrypt_private_value($lockedRequest['email_cipher']),
                'recipient_phone' => decrypt_private_value($lockedRequest['phone_cipher']),
                'recipient_address' => decrypt_private_value($lockedRequest['address_cipher']),
                'country_name' => $lockedRequest['country_name'],
                'exchange_request_id' => (int) $id,
                'qso_at' => $lockedRequest['qso_at'],
                'band' => $lockedRequest['band'] ?? '',
                'mode' => $lockedRequest['mode'] ?? '',
                'rst_sent' => '',
                'rst_received' => '',
                'sent_at' => date('Y-m-d'),
                'note' => '由交换申请 ' . $lockedRequest['public_id'] . ' 生成',
            ]);
            $update = $pdo->prepare("UPDATE qsl_exchange_requests SET status = 'return_sent', return_card_id = :card_id WHERE id = :id AND status = 'inbound_received' AND return_card_id IS NULL");
            $update->execute(['card_id' => $cardId, 'id' => $id]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Return card state transition failed.');
            }
            audit_log('admin', 'return_qsl_created', 'exchange_request', (int) $id, '已生成回卡：' . $lockedRequest['callsign']);
            queue_email_notification('return-sent-user-' . $id, 'return_sent', 'exchange_request', (int) $id, 'user', decrypt_private_value($lockedRequest['email_cipher']), '[QSL] 回卡已寄出 / Return QSL sent', "你好 {$lockedRequest['callsign']}，\n\n本站回寄的纸质 QSL 已登记寄出。收到后请扫描卡片上的确认二维码。\nThe return QSL has been recorded as sent. Please scan the confirmation QR after it arrives.\n\n申请编号 / Reference: {$lockedRequest['public_id']}\n确认页面 / Confirmation: " . url('scan.php') . "\n73!\n");
            $pdo->commit();
            flash('success', '回卡已生成，请打印二维码标签。');
            header('Location: ' . url('admin/print.php?id=' . $cardId));
            exit;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Return QSL creation failed: ' . $error->getMessage());
            flash('error', '回卡生成失败，请稍后重试。');
        }
    } elseif ($action === 'reject') {
        $update = $pdo->prepare("UPDATE qsl_exchange_requests SET status = 'rejected' WHERE id = :id AND status IN ('pending', 'inbound_received') AND return_card_id IS NULL");
        $update->execute(['id' => $id]);
        if ($update->rowCount() === 1) {
            audit_log('admin', 'exchange_request_rejected', 'exchange_request', (int) $id, '管理员拒绝交换申请：' . $request['callsign']);
            flash('success', '申请已标记为拒绝。');
        } else {
            flash('error', '申请状态已变化，不能再拒绝。');
        }
    } else {
        flash('error', '当前状态不允许执行该操作。');
    }
    header('Location: ' . url('admin/request.php?id=' . $id));
    exit;
}

$recipientName = decrypt_private_value($request['recipient_name_cipher']);
$email = decrypt_private_value($request['email_cipher']);
$phone = decrypt_private_value($request['phone_cipher']);
$address = decrypt_private_value($request['address_cipher']);
$flash = pull_flash();

admin_header('交换申请 ' . $request['callsign']);
?>
<section class="admin-title-row">
    <div><p class="eyebrow">EXCHANGE <?= e($request['public_id']) ?></p><h1><?= e($request['callsign']) ?></h1><p><span class="status-badge request-status-<?= e($request['status']) ?>"><?= e(exchange_status_label($request['status'])) ?></span></p></div>
    <a class="button button-secondary" href="<?= e(url('admin/#incoming-requests')) ?>">返回总看板</a>
</section>
<?php if ($flash): ?><div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>

<div class="request-detail-grid">
    <section class="admin-form request-contact-card">
        <h2>邮寄资料</h2>
        <dl class="detail-list">
            <div><dt>收件人</dt><dd><?= e($recipientName) ?></dd></div>
            <div><dt>邮箱</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
            <div><dt>电话</dt><dd><a href="tel:<?= e($phone) ?>"><?= e($phone) ?></a></dd></div>
            <div><dt>范围</dt><dd><?= e(mail_scope_label($request['mail_scope'])) ?></dd></div>
            <div><dt>国家或地区</dt><dd><?= e($request['country_name']) ?></dd></div>
            <div class="full-detail"><dt>地址</dt><dd id="request-address"><?= nl2br(e($address)) ?></dd></div>
        </dl>
        <button class="button button-secondary" type="button" data-copy-target="request-address" data-copy-label="复制收件地址">复制收件地址</button>
    </section>
    <section class="admin-form request-qso-card">
        <h2>申请与通联</h2>
        <dl class="detail-list">
            <div><dt>申请时间</dt><dd><?= e($request['created_at']) ?></dd></div>
            <div><dt>回卡邮资</dt><dd><?= $request['return_postage_confirmed'] ? '已确认' : '未确认' ?></dd></div>
            <div><dt>QSO UTC</dt><dd><?= e($request['qso_at'] ?: '—') ?></dd></div>
            <div><dt>频段 / 模式</dt><dd><?= e(trim(($request['band'] ?? '') . ' ' . ($request['mode'] ?? '')) ?: '—') ?></dd></div>
            <div><dt>来卡收妥</dt><dd><?= e($request['inbound_received_at'] ?: '—') ?></dd></div>
            <div><dt>关联回卡</dt><dd><?= $request['return_card_id'] ? '<a class="table-link" href="' . e(url('admin/print.php?id=' . $request['return_card_id'])) . '">#' . (int) $request['return_card_id'] . '</a>' : '—' ?></dd></div>
        </dl>
    </section>
</div>

<section class="admin-form request-actions-panel">
    <h2>处理申请</h2>
    <div class="request-actions">
        <?php if ($request['status'] === 'pending'): ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="mark_received"><button class="button button-primary" type="submit">确认已收到对方来卡</button></form>
        <?php elseif ($request['status'] === 'inbound_received'): ?>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create_return"><button class="button button-primary" type="submit">生成并登记回卡</button></form>
        <?php endif; ?>
        <?php if (in_array($request['status'], ['pending', 'inbound_received'], true)): ?>
            <form method="post" data-confirm="确定拒绝这项申请？"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="reject"><button class="button button-secondary" type="submit">拒绝申请</button></form>
        <?php endif; ?>
    </div>
    <form method="post" class="request-note-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_note">
        <label><span>内部备注</span><textarea name="admin_note" rows="3" maxlength="500"><?= e($request['admin_note'] ?? '') ?></textarea></label>
        <button class="button button-secondary" type="submit">保存备注</button>
    </form>
</section>
<?php admin_footer(); ?>
