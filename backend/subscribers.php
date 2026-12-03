<?php
require __DIR__ . '/_init.php';
require_admin();

if (is_post_action()) {
    if (input('action', 20) === 'export') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="subscribers.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['email', 'subscribed_at']);
        foreach (db_all('SELECT email, created_at FROM subscribers ORDER BY id') as $r) {
            // stop spreadsheet formula injection
            $email = preg_match('/^[=+\-@]/', $r['email']) ? "'" . $r['email'] : $r['email'];
            fputcsv($out, [$email, $r['created_at']]);
        }
        exit;
    }
    db_run('DELETE FROM subscribers WHERE id = ?', [(int) input('id', 10)]);
    flash('success', 'Subscriber removed.');
    redirect(admin_url('subscribers.php'));
}
$pg = paginate((int) db_value('SELECT COUNT(*) FROM subscribers'), 30);
$rows = db_all('SELECT * FROM subscribers ORDER BY id DESC LIMIT ? OFFSET ?', [$pg['limit'], $pg['offset']]);
admin_header('Subscribers', 'subscribers.php');
?>
<div class="head"><h1>Subscribers</h1><?= action_button('export', 0, 'Download CSV') ?></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th>Email</th><th>Since</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?><tr><td><?= e($r['email']) ?></td><td><?= e($r['created_at']) ?></td><td><?= action_button('delete', (int) $r['id'], 'Remove', 'danger', 'Remove this subscriber?') ?></td></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="3">No subscribers yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager_html($pg) ?>
<?php admin_footer(); ?>
