<?php
require __DIR__ . '/_init.php';
if (current_admin()) redirect(admin_url('dashboard.php'));

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = input('username', 60);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!csrf_valid()) {
        $error = 'Session expired. Please try again.';
    } elseif (!rate_limit('login', 5, 900)) {
        http_response_code(429);
        $error = 'Too many attempts. Wait 15 minutes and try again.';
    } else {
        $admin = db_one('SELECT * FROM admins WHERE username = ?', [$username]);
        // verify against a dummy hash when the user does not exist, so timing reveals nothing
        $hash = $admin['password_hash'] ?? password_hash('not-a-real-password', PASSWORD_DEFAULT);
        if (password_verify($password, $hash) && $admin) {
            session_regenerate_id(true);
            unset($_SESSION['csrf']);
            $_SESSION['admin'] = ['id' => (int) $admin['id'], 'pw' => hash('sha256', $admin['password_hash']), 'seen' => time(), 'agent' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')];
            db_run('UPDATE admins SET last_login_at = NOW() WHERE id = ?', [(int) $admin['id']]);
            redirect(admin_url('dashboard.php'));
        }
        $error = 'Wrong username or password.';
    }
}
admin_header('Log in', '');
?>
<form method="post" class="card login">
  <?= admin_logo() ?>
  <h1>Admin login</h1>
  <?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label>Username<input name="username" maxlength="60" required autocomplete="username"></label>
  <label>Password<input name="password" type="password" required autocomplete="current-password"></label>
  <button class="btn" type="submit">Log in</button>
</form>
<?php admin_footer(); ?>
