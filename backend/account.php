<?php
// Own password. Passwords can only be changed by a super admin.
require __DIR__ . '/_init.php';
require_super_admin();
$me = current_admin();

if (is_post_action()) {
    $current = is_string($_POST['current'] ?? null) ? $_POST['current'] : '';
    $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
    $hash = (string) db_value('SELECT password_hash FROM admins WHERE id = ?', [$me['id']]);
    if (!rate_limit('password', 5, 900)) flash('error', 'Too many attempts. Try later.');
    elseif (!password_verify($current, $hash)) flash('error', 'Current password is wrong.');
    elseif (strlen($new) < 10) flash('error', 'New password must be at least 10 characters.');
    elseif ($new !== ($_POST['confirm'] ?? '')) flash('error', 'The two new passwords do not match.');
    else {
        $fresh = password_hash($new, PASSWORD_DEFAULT);
        db_run('UPDATE admins SET password_hash = ? WHERE id = ?', [$fresh, $me['id']]);
        session_regenerate_id(true);
        $_SESSION['admin']['pw'] = hash('sha256', $fresh); // keep this session, end all others
        flash('success', 'Password changed.');
    }
    redirect(admin_url('account.php'));
}
admin_header('Change password', 'account.php');
?>
<h1>Change password</h1>
<form method="post" class="card narrow">
  <?= csrf_field() ?>
  <p>Signed in as <b><?= e($me['name']) ?></b></p>
  <label>Current password<input type="password" name="current" required autocomplete="current-password"></label>
  <label>New password (min 10 characters)<input type="password" name="new" minlength="10" required autocomplete="new-password"></label>
  <label>Repeat new password<input type="password" name="confirm" minlength="10" required autocomplete="new-password"></label>
  <button class="btn" type="submit">Change password</button>
</form>
<?php admin_footer(); ?>
