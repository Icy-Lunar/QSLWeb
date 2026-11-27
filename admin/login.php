<?php
declare(strict_types=1);
$appRoot = rtrim(getenv('QSL_APP_ROOT') ?: dirname(__DIR__), '/\\');
require $appRoot . '/app/bootstrap.php';
require $appRoot . '/app/layout.php';

if (is_admin()) {
    header('Location: ' . url('admin/'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = '页面已过期，请刷新后重试。';
    } else {
        $retryAfter = rate_limit_hit('admin_login', 5, 900);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
            $error = '尝试次数过多，请稍后再试。 / Too many attempts. Please try again later.';
        } else {
            $userOk = hash_equals((string) config('app.admin_user'), trim((string) ($_POST['username'] ?? '')));
            $password = (string) ($_POST['password'] ?? '');
            $passwordOk = admin_password_matches($password);

            if ($userOk && $passwordOk && $password !== '') {
                session_regenerate_id(true);
                $_SESSION['admin_authenticated'] = true;
                $_SESSION['admin_last_activity'] = time();
                $_SESSION['admin_authenticated_at'] = time();
                $_SESSION['admin_session_rotated_at'] = time();
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                header('Location: ' . url('admin/'));
                exit;
            }
            usleep(350000);
            $error = '用户名或密码不正确。 / Invalid username or password.';
        }
    }
}

admin_header('登录');
?>
<section class="login-shell">
    <form class="login-card" method="post">
        <p class="eyebrow">AUTHORIZED OPERATORS</p>
        <h1>登录 QSL 管理台</h1>
        <p>登记寄出的卡片、生成二维码并查看确认统计。</p>
        <?php if ($error): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label for="username">用户名</label>
        <input id="username" name="username" type="text" autocomplete="username" required autofocus>
        <label for="password">密码</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="button button-primary button-block" type="submit">登录</button>
        <a class="text-link centered-link" href="<?= e(url()) ?>">返回公开网站</a>
    </form>
</section>
<?php admin_footer(); ?>

