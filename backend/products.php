<?php
require __DIR__ . '/_init.php';
require_module('products');

if (is_post_action()) {
    $id = (int) input('id', 10);
    $paths = db_all('SELECT path FROM product_images WHERE product_id = ?', [$id]);
    db_run('DELETE FROM products WHERE id = ?', [$id]);
    db_run("DELETE FROM slug_redirects WHERE type = 'product' AND entity_id = ?", [$id]);
    foreach ($paths as $p) delete_upload($p['path']);
    flash('success', 'Product deleted.');
    redirect(admin_url('products.php'));
}
$pg = paginate((int) db_value('SELECT COUNT(*) FROM products'), 20);
$rows = db_all(PRODUCT_SELECT . ' ORDER BY p.id DESC LIMIT ? OFFSET ?', [$pg['limit'], $pg['offset']]);
admin_header('Products', 'products.php');
?>
<div class="head"><h1>Products</h1><?php if (can_edit()): ?><a class="btn" href="<?= admin_url('product-edit.php') ?>">+ New product</a><?php endif; ?></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th></th><th>Name</th><th>URL</th><th>Category</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><img class="mini" src="<?= e(media_url($r['image'])) ?>" alt=""></td><td><?= e($r['name']) ?></td>
        <td><?php if ($r['status'] === 'published'): ?><a href="<?= e(url(config('routes')['product'] . '/' . $r['slug'])) ?>" target="_blank" rel="noopener">/<?= e(config('routes')['product']) ?>/<?= e($r['slug']) ?></a><?php else: ?>/<?= e(config('routes')['product']) ?>/<?= e($r['slug']) ?><?php endif; ?></td>
        <td><?= e($r['category']) ?></td><td><span class="tag <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
        <td class="actions"><?php if (can_edit()): ?><a class="btn small ghost" href="<?= admin_url('product-edit.php?id=' . (int) $r['id']) ?>">Edit</a><?php endif; ?><?= action_button('delete', (int) $r['id'], 'Delete', 'danger', 'Delete this product and its images?') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6">No products yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager_html($pg) ?>
<?php admin_footer(); ?>
