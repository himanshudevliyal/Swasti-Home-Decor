<?php
// Add a category, or edit one (?id=).
require __DIR__ . '/_init.php';
require_editor();
require_admin();

$id = (int) input('id', 10, $_GET);
$category = $id ? db_one('SELECT * FROM categories WHERE id = ?', [$id]) : null;
if ($id && !$category) redirect(admin_url('categories.php'));
$d = $category ?? ['type' => 'blog', 'name' => '', 'slug' => ''];
$error = '';

if (is_post_action()) {
    $d['name'] = input('name', 100);
    $d['slug'] = input('slug', 150);
    // the type of an existing category never changes
    if (!$category) $d['type'] = input('type', 10) === 'product' && has_module('products') ? 'product' : 'blog';
    $slug = slugify($d['slug'] ?: $d['name']);
    if ($d['name'] === '' || $slug === '' || has_markup($d['name'])) $error = 'Please enter a plain-text name.';
    elseif (db_value('SELECT id FROM categories WHERE type = ? AND slug = ? AND id <> ?', [$d['type'], $slug, $id])) $error = 'A category with this slug already exists.';
    else {
        if ($category) db_run('UPDATE categories SET name = ?, slug = ? WHERE id = ?', [$d['name'], $slug, $id]);
        else db_run('INSERT INTO categories (type, name, slug) VALUES (?,?,?)', [$d['type'], $d['name'], $slug]);
        flash('success', 'Category saved.');
        redirect(admin_url('categories.php'));
    }
}
admin_header($category ? 'Edit category' : 'Add category', 'categories.php');
?>
<div class="head"><h1><?= $category ? 'Edit category' : 'Add category' ?></h1><a class="btn ghost" href="<?= admin_url('categories.php') ?>">Back to list</a></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="card narrow">
  <?= csrf_field() ?>
  <?php if (!$category && has_module('products')): ?>
  <label>Type<select name="type"><option value="blog">Blog</option><option value="product"<?= $d['type'] === 'product' ? ' selected' : '' ?>>Product</option></select></label>
  <?php endif; ?>
  <label>Name*<input name="name" maxlength="100" required value="<?= e($d['name']) ?>" data-title></label>
  <label>Slug <small>Leave empty to create it from the name.</small><input name="slug" maxlength="150" value="<?= e($d['slug']) ?>" data-slug></label>
  <button class="btn" type="submit"><?= $category ? 'Save category' : 'Add category' ?></button>
</form>
<?php admin_footer(); ?>
