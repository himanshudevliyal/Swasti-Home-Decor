<?php
require __DIR__ . '/_init.php';
require_module('posts');

if (is_post_action()) {
    $id = (int) input('id', 10);
    if ($post = db_one('SELECT image FROM posts WHERE id = ?', [$id])) {
        db_run('DELETE FROM posts WHERE id = ?', [$id]);
        db_run("DELETE FROM slug_redirects WHERE type = 'post' AND entity_id = ?", [$id]);
        delete_upload($post['image']);
        flash('success', 'Post deleted.');
    }
    redirect(admin_url('posts.php'));
}
$pg = paginate((int) db_value('SELECT COUNT(*) FROM posts'), 20);
$rows = db_all(POST_SELECT . ' ORDER BY p.id DESC LIMIT ? OFFSET ?', [$pg['limit'], $pg['offset']]);
admin_header('Blog posts', 'posts.php');
?>
<div class="head"><h1>Blog posts</h1><?php if (can_edit()): ?><a class="btn" href="<?= admin_url('post-edit.php') ?>">+ New post</a><?php endif; ?></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th>Title</th><th>URL</th><th>Category</th><th>Status</th><th>Published</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['title']) ?></td>
        <td><?php if ($r['status'] === 'published'): ?><a href="<?= e(url(config('routes')['post'] . '/' . $r['slug'])) ?>" target="_blank" rel="noopener">/<?= e(config('routes')['post']) ?>/<?= e($r['slug']) ?></a><?php else: ?>/<?= e(config('routes')['post']) ?>/<?= e($r['slug']) ?><?php endif; ?></td>
        <td><?= e($r['category']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
        <td><?= $r['status'] === 'published' && $r['published_at'] ? e(date('d M Y, g:i a', strtotime($r['published_at']))) : '-' ?></td>
        <td><?= e(date('d M Y, g:i a', strtotime($r['updated_at']))) ?></td>
        <td class="actions"><?php if (can_edit()): ?><a class="btn small ghost" href="<?= admin_url('post-edit.php?id=' . (int) $r['id']) ?>">Edit</a><?php endif; ?><?= action_button('delete', (int) $r['id'], 'Delete', 'danger', 'Delete this post?') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7">No posts yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager_html($pg) ?>
<?php admin_footer(); ?>
