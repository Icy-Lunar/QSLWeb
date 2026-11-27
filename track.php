<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: __DIR__, '/\\');
require $appRoot . '/app/bootstrap.php';

// 旧的编号查询入口保留为兼容跳转；现在只使用二维码确认。
header('Location: ' . url('scan.php'), true, 302);
exit;

