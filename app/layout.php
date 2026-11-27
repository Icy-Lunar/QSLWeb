<?php
declare(strict_types=1);

function page_header(string $title, string $description = '', string $bodyClass = ''): void
{
    $fullTitle = $title === '' ? config('station.callsign') . ' · ' . config('app.name') : $title . ' · ' . config('station.callsign');
    $description = $description ?: '业余无线电纸质 QSL 卡片交换申请与扫码收妥确认。';
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= e($description) ?>">
    <meta name="theme-color" content="#f2f5f4">
    <title><?= e($fullTitle) ?></title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="any">
    <script src="<?= e(asset_url('assets/js/theme-init.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<a class="skip-link" href="#main">跳到主要内容 / Skip to content</a>
<header class="site-header">
    <a class="brand" href="<?= e(url()) ?>" aria-label="返回首页 / Home">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <span>
            <strong><?= e(config('station.callsign')) ?></strong>
            <small>Paper QSL Desk</small>
        </span>
    </a>
    <label class="theme-control" for="theme-preference">
        <span class="theme-label">主题 <small lang="en">Theme</small></span>
        <select id="theme-preference" class="theme-select" aria-describedby="theme-status">
            <option value="system">跟随系统 / System</option>
            <option value="light">浅色 / Light</option>
            <option value="dark">深色 / Dark</option>
        </select>
        <span class="sr-only" id="theme-status" aria-live="polite"></span>
    </label>
</header>
<main id="main">
<?php
}

function page_footer(): void
{
    ?>
</main>
<footer class="site-footer">
    <p><strong><?= e(config('station.callsign')) ?></strong> · 只接收纸质 QSL 卡片 / Paper QSL only</p>
    <p>73! 感谢每一次空中相遇。 / Thanks for every contact.</p>
</footer>
<script src="<?= e(asset_url('assets/js/site.js')) ?>" defer></script>
</body>
</html>
<?php
}

function admin_header(string $title): void
{
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f2f5f4">
    <title><?= e($title) ?> · QSL 管理台</title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="any">
    <script src="<?= e(asset_url('assets/js/theme-init.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="admin-body">
<a class="skip-link" href="#main">跳到主要内容</a>
<header class="admin-header">
    <a class="brand" href="<?= e(url('admin/')) ?>">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <span><strong><?= e(config('station.callsign')) ?></strong><small>QSL 管理台</small></span>
    </a>
    <?php if (is_admin()): ?>
        <nav aria-label="后台导航">
            <a href="<?= e(url('admin/')) ?>">总看板</a>
            <a href="<?= e(url('admin/#outbound-records')) ?>">我方寄出</a>
            <a href="<?= e(url('admin/#incoming-requests')) ?>">对方来卡</a>
            <a href="<?= e(url('admin/notifications.php')) ?>">邮件队列</a>
            <a href="<?= e(url('admin/new.php')) ?>">登记 QSL</a>
            <a class="admin-public-link" href="<?= e(url()) ?>" target="_blank" rel="noopener">查看网站</a>
            <form action="<?= e(url('admin/logout.php')) ?>" method="post" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="link-button" type="submit">退出</button>
            </form>
        </nav>
    <?php endif; ?>
</header>
<main id="main" class="admin-main">
<?php
}

function admin_footer(): void
{
    ?>
</main>
<script src="<?= e(asset_url('assets/js/site.js')) ?>" defer></script>
</body>
</html>
<?php
}

