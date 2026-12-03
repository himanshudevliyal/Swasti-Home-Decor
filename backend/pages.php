<?php
require __DIR__ . '/_init.php';
require_module('pages');

if (is_post_action()) {
    $id = (int) input('id', 10);
    if ($page = db_one('SELECT image FROM pages WHERE id = ?', [$id])) {
        db_run('DELETE FROM pages WHERE id = ?', [$id]);
        db_run("DELETE FROM slug_redirects WHERE type = 'page' AND entity_id = ?", [$id]);
        delete_upload($page['image']);
        flash('success', 'Page deleted.');
    }
    redirect(admin_url('pages.php'));
}
$pg = paginate((int) db_value('SELECT COUNT(*) FROM pages'), 20);
$rows = db_all('SELECT id, title, slug, status, created_at, updated_at FROM pages ORDER BY id DESC LIMIT ? OFFSET ?', [$pg['limit'], $pg['offset']]);
admin_header('Pages', 'pages.php');
?>
<div class="head"><h1>Custom pages</h1><?php if (can_edit()): ?><a class="btn" href="<?= admin_url('page-edit.php') ?>">+ New page</a><?php endif; ?></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th>Title</th><th>URL</th><th>Status</th><th>Created</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['title']) ?></td>
        <td><?php if ($r['status'] === 'published'): ?><a href="<?= e(url($r['slug'])) ?>" target="_blank" rel="noopener">/<?= e($r['slug']) ?></a><?php else: ?>/<?= e($r['slug']) ?><?php endif; ?></td>
        <td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td><td><?= e(date('d M Y, g:i a', strtotime($r['updated_at']))) ?></td>
        <td class="actions"><?php if (can_edit()): ?><a class="btn small ghost" href="<?= admin_url('page-edit.php?id=' . (int) $r['id']) ?>">Edit</a><?php endif; ?><?= action_button('delete', (int) $r['id'], 'Delete', 'danger', 'Delete this page?') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No pages yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager_html($pg) ?>
<?php admin_footer(); ?>
