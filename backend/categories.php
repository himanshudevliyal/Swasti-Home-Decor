<?php
// List of categories. Adding and editing happen on category-edit.php.
require __DIR__ . '/_init.php';
require_admin();

if (is_post_action()) {
    db_run('DELETE FROM categories WHERE id = ?', [(int) input('id', 10)]);
    flash('success', 'Category deleted. Its posts or products are kept.');
    redirect(admin_url('categories.php'));
}
$products = has_module('products');
$rows = db_all('SELECT c.*, (SELECT COUNT(*) FROM posts p WHERE p.category_id = c.id) AS posts,
        (SELECT COUNT(*) FROM products r WHERE r.category_id = c.id) AS products
    FROM categories c' . ($products ? '' : " WHERE c.type = 'blog'") . ' ORDER BY c.type, c.name');
admin_header('Categories', 'categories.php');
?>
<div class="head"><h1>Categories</h1><?php if (can_edit()): ?><a class="btn" href="<?= admin_url('category-edit.php') ?>">+ Add category</a><?php endif; ?></div>
<div class="card table-wrap">
  <table>
    <thead><tr><th>Name</th><th>Slug</th><?php if ($products): ?><th>Type</th><?php endif; ?><th>Used in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $used = (int) ($r['type'] === 'blog' ? $r['posts'] : $r['products']); ?>
      <tr>
        <td><b><?= e($r['name']) ?></b></td>
        <td><?= e($r['slug']) ?></td>
        <?php if ($products): ?><td><span class="tag"><?= e($r['type']) ?></span></td><?php endif; ?>
        <td><?= $used ?> <?= $r['type'] === 'blog' ? 'post' : 'product' ?><?= $used === 1 ? '' : 's' ?></td>
        <td class="actions"><?php if (can_edit()): ?><a class="btn small ghost" href="<?= admin_url('category-edit.php?id=' . (int) $r['id']) ?>">Edit</a><?php endif; ?><?= action_button('delete', (int) $r['id'], 'Delete', 'danger', 'Delete this category?') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="<?= $products ? 5 : 4 ?>">No categories yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php admin_footer(); ?>
