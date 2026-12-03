<?php
// Add an account (Super Admin: any role, Admin: only User), or as Super Admin set a new password (?id=).
require __DIR__ . '/_init.php';
require_user_manager();
$me = current_admin();
$roles = creatable_roles();

$id = (int) input('id', 10, $_GET);
// changing a password is for the super admin only
if ($id) require_super_admin();
$user = $id ? db_one('SELECT id, username, role FROM admins WHERE id = ?', [$id]) : null;
if ($id && !$user) redirect(admin_url('users.php'));
// your own password needs the current one, so it has its own page
if ($id === $me['id']) redirect(admin_url('account.php'));

$username = '';
$role = 'user';
$error = '';
if (is_post_action()) {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (!$user) {
        $username = input('username', 60);
        $role = input('role', 20);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $username)) $error = 'Username: 3-60 letters, numbers, dot, dash or underscore.';
        elseif (!isset($roles[$role])) $error = 'You cannot create that role.';
        elseif (db_value('SELECT id FROM admins WHERE username = ?', [$username])) $error = 'That username is already taken.';
    }
    if ($error === '' && strlen($password) < 10) $error = 'Password must be at least 10 characters.';
    if ($error === '') {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($user) {
            db_run('UPDATE admins SET password_hash = ? WHERE id = ?', [$hash, $id]);
            flash('success', "Password changed for {$user['username']}.");
        } else {
            db_run('INSERT INTO admins (username, password_hash, role) VALUES (?, ?, ?)', [$username, $hash, $role]);
            flash('success', "User $username added.");
        }
        redirect(admin_url('users.php'));
    }
}
$title = $user ? 'Change password' : 'Add user';
admin_header($title, 'users.php');
?>
<div class="head"><h1><?= $title ?></h1><a class="btn ghost" href="<?= admin_url('users.php') ?>">Back to list</a></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="card narrow">
  <?= csrf_field() ?>
  <?php if ($user): ?>
  <p>New password for <b><?= e($user['username']) ?></b> (<?= e(ADMIN_ROLES[$user['role']] ?? $user['role']) ?>)</p>
  <?php else: ?>
  <label>Username<input name="username" minlength="3" maxlength="60" required autocomplete="off" value="<?= e($username) ?>"></label>
  <label>Role<select name="role"><?php foreach ($roles as $value => $label): ?><option value="<?= $value ?>"<?= $value === $role ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <label>Password (min 10 characters)<input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
  <button class="btn" type="submit"><?= $title ?></button>
</form>
<?php admin_footer(); ?>
