<?php
// List of accounts for Super Admin and Admin. Passwords and deleting are for the Super Admin only.
require __DIR__ . '/_init.php';
require_user_manager();
$me = current_admin();
$super = is_super_admin();

if (is_post_action()) {
    require_super_admin();
    $id = (int) input('id', 10);
    $other = $id !== $me['id'] ? db_one('SELECT username FROM admins WHERE id = ?', [$id]) : null;
    if (!$other) flash('error', 'You cannot delete your own account.');
    else {
        db_run('DELETE FROM admins WHERE id = ?', [$id]);
        flash('success', "User {$other['username']} deleted.");
    }
    redirect(admin_url('users.php'));
}
$users = db_all('SELECT id, username, role, last_login_at FROM admins ORDER BY id');
admin_header('Users', 'users.php');
?>
<div class="head"><h1>Users</h1><a class="btn" href="<?= admin_url('user-edit.php') ?>">+ Add user</a></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th>User</th><th>Role</th><th>Last login</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $self = (int) $u['id'] === $me['id']; ?>
      <tr>
        <td><b><?= e($u['username']) ?></b><?= $self ? ' (you)' : '' ?></td>
        <td><span class="tag <?= ['super_admin' => 'converted', 'admin' => 'contacted'][$u['role']] ?? '' ?>"><?= e(ADMIN_ROLES[$u['role']] ?? $u['role']) ?></span></td>
        <td><?= $u['last_login_at'] ? e(date('d M Y, h:i A', strtotime($u['last_login_at']))) : 'Never' ?></td>
        <td class="actions">
          <?php if (!$super): ?>-
          <?php elseif ($self): ?>
          <a class="btn small ghost" href="<?= admin_url('account.php') ?>">Change my password</a>
          <?php else: ?>
          <a class="btn small ghost" href="<?= admin_url('user-edit.php?id=' . (int) $u['id']) ?>">Change password</a><?= action_button('delete', (int) $u['id'], 'Delete', 'danger', 'Delete this user?') ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
