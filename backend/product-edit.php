<?php
require __DIR__ . '/_init.php';
require_editor();
require_module('products');
$id = (int) input('id', 10, $_GET);
$product = $id ? db_one('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$product) redirect(admin_url('products.php'));
$d = $product ?? ['status' => 'draft'];
$faqs = rows_from_json($product['faqs'] ?? null);
$specs = rows_from_json($product['specifications'] ?? null);
$error = '';

if (is_post_action()) {
    $d = array_merge($d, [
        'name' => input('name', 200), 'slug' => input('slug', 150), 'short_description' => input('short_description', 500),
        'content' => clean_html(is_string($_POST['content'] ?? null) ? mb_substr($_POST['content'], 0, 200000) : ''),
        'meta_title' => input('meta_title', 200), 'meta_description' => input('meta_description', 320),
        'custom_schema' => schema_inputs(), 'status' => input('status', 10) === 'published' ? 'published' : 'draft',
        'category_id' => valid_category('product'),
    ]);
    $stored = [];
    try {
        foreach (['name', 'short_description', 'meta_title', 'meta_description'] as $f) {
            if (has_markup($d[$f])) throw new InvalidArgumentException('HTML is only allowed in the description editor.');
        }
        if ($d['name'] === '') throw new InvalidArgumentException('Product name is required.');
        $faqs = paired_rows('faq_q', 'faq_a');
        $specs = paired_rows('spec_k', 'spec_v');
        $schema = parse_custom_schemas($d['custom_schema']);
        $slug = resolve_slug('product', $d['slug'], $d['name'], $id);

        $files = $_FILES['images'] ?? null;
        if ($files) {
            foreach (array_slice(array_keys($files['name']), 0, 10) as $i) {
                if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                $stored[] = store_image(['tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]], 'products');
            }
        }
        $values = [$d['category_id'], $d['name'], $slug, $d['short_description'], $d['content'], json_encode($specs, JSON_UNESCAPED_UNICODE),
            json_encode($faqs, JSON_UNESCAPED_UNICODE), $schema ? json_encode($schema, JSON_UNESCAPED_UNICODE) : null, $d['meta_title'], $d['meta_description'], $d['status']];
        db()->beginTransaction();
        if ($product) {
            db_run('UPDATE products SET category_id=?, name=?, slug=?, short_description=?, content=?, specifications=?, faqs=?, custom_schema=?, meta_title=?, meta_description=?, status=? WHERE id=?', array_merge($values, [$id]));
            record_slug_change('product', $id, $product['slug'], $slug);
        } else {
            db_run('INSERT INTO products (category_id,name,slug,short_description,content,specifications,faqs,custom_schema,meta_title,meta_description,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $values);
            $id = (int) db()->lastInsertId();
            record_slug_change('product', $id, '', $slug);
        }
        $remove = [];
        foreach (array_map('intval', (array) ($_POST['remove_image'] ?? [])) as $imageId) {
            if ($img = db_one('SELECT path FROM product_images WHERE id = ? AND product_id = ?', [$imageId, $id])) {
                db_run('DELETE FROM product_images WHERE id = ?', [$imageId]);
                $remove[] = $img['path'];
            }
        }
        $order = (int) db_value('SELECT COALESCE(MAX(sort_order), 0) FROM product_images WHERE product_id = ?', [$id]);
        foreach ($stored as $path) db_run('INSERT INTO product_images (product_id, path, alt, sort_order) VALUES (?,?,?,?)', [$id, $path, $d['name'], ++$order]);
        db()->commit();
        foreach ($remove as $path) delete_upload($path);
        flash('success', 'Product saved.');
        redirect(admin_url('product-edit.php') . '?id=' . $id);
    } catch (InvalidArgumentException $ex) {
        foreach ($stored as $path) delete_upload($path);
        $error = $ex->getMessage();
    }
}
$images = $id ? db_all('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order, id', [$id]) : [];
admin_header($product ? 'Edit product' : 'New product', 'products.php');
?>
<div class="head"><h1><?= $product ? 'Edit product' : 'New product' ?></h1><a class="btn ghost" href="<?= admin_url('products.php') ?>">Back</a></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <fieldset class="card"><legend>Product</legend>
    <label>Name*<input name="name" maxlength="200" required value="<?= e($d['name'] ?? '') ?>" data-title></label>
    <label>Short description<textarea name="short_description" maxlength="500" rows="2"><?= e($d['short_description'] ?? '') ?></textarea></label>
    <label>Page content<textarea name="content" rows="14" data-editor><?= e($d['content'] ?? '') ?></textarea></label>
    <?= category_select('product', isset($d['category_id']) ? (int) $d['category_id'] : null) ?>
  </fieldset>
  <fieldset class="card"><legend>Images</legend>
    <?php if ($images): ?><div class="thumbs"><?php foreach ($images as $img): ?><label class="thumb-item"><img class="thumb" src="<?= e(media_url($img['path'])) ?>" alt=""><span><input type="checkbox" name="remove_image[]" value="<?= (int) $img['id'] ?>"> Remove</span></label><?php endforeach; ?></div><?php endif; ?>
    <label>Add images (JPG, PNG or WEBP, up to 5 MB each)<input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
  </fieldset>
  <?= repeater('Specifications', 'spec_k', 'spec_v', 'Name (e.g. Fabric)', 'Value (e.g. Cotton blend)', $specs) ?>
  <?= repeater('FAQs', 'faq_q', 'faq_a', 'Question', 'Answer', $faqs) ?>
  <?= seo_fields($d, config('routes')['product']) ?>
  <fieldset class="card"><legend>Publish</legend>
    <label>Status<select name="status"><option value="draft"<?= $d['status'] === 'draft' ? ' selected' : '' ?>>Draft</option><option value="published"<?= $d['status'] === 'published' ? ' selected' : '' ?>>Published</option></select></label>
    <button class="btn" type="submit">Save product</button>
  </fieldset>
</form>
<?php admin_footer(true); ?>
