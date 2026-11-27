<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require_admin();

$filter = (string) ($_GET['status'] ?? 'active');
$allowed = ['active', 'pending', 'inbound_received', 'return_sent', 'completed', 'rejected', 'all'];
if (!in_array($filter, $allowed, true)) {
    $filter = 'active';
}

header('Location: ' . url('admin/?' . http_build_query(['request_status' => $filter]) . '#incoming-requests'), true, 302);
exit;
