<?php
require __DIR__ . '/_init.php';
require_editor();
require_module('posts');
$id = (int) input('id', 10, $_GET);
$post = $id ? db_one('SELECT * FROM posts WHERE id = ?', [$id]) : null;
if ($id && !$post) redirect(admin_url('posts.php'));
$d = $post ?? ['status' => 'draft'];
$faqs = rows_from_json($post['faqs'] ?? null);
$error = '';

if (is_post_action()) {
    $d = array_merge($d, [
        'title' => input('title', 200), 'slug' => input('slug', 150), 'excerpt' => input('excerpt', 500),
        'content' => clean_html(is_string($_POST['content'] ?? null) ? mb_substr($_POST['content'], 0, 200000) : ''),
        'image_alt' => input('image_alt', 200), 'meta_title' => input('meta_title', 200), 'meta_description' => input('meta_description', 320),
        'custom_schema' => schema_inputs(), 'status' => input('status', 10) === 'published' ? 'published' : 'draft',
        'category_id' => valid_category('blog'),
    ]);
    try {
        foreach (['title', 'excerpt', 'image_alt', 'meta_title', 'meta_description'] as $f) {
            if (has_markup($d[$f])) throw new InvalidArgumentException('HTML is only allowed in the content editor.');
        }
        if ($d['title'] === '' || $d['excerpt'] === '') throw new InvalidArgumentException('Title and summary are required.');
        $faqs = paired_rows('faq_q', 'faq_a');
        $schema = parse_custom_schemas($d['custom_schema']);
        $slug = resolve_slug('post', $d['slug'], $d['title'], $id);
        $image = $post['image'] ?? null;
        if (($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $image = store_image($_FILES['image'], 'posts');

        $values = [$d['category_id'], $d['title'], $slug, $d['excerpt'], $d['content'], $image, $d['image_alt'], $d['meta_title'], $d['meta_description'],
            json_encode($faqs, JSON_UNESCAPED_UNICODE), $schema ? json_encode($schema, JSON_UNESCAPED_UNICODE) : null, $d['status'],
            $d['status'] === 'published' ? ($post['published_at'] ?? date('Y-m-d H:i:s')) : ($post['published_at'] ?? null)];
        if ($post) {
            db_run('UPDATE posts SET category_id=?, title=?, slug=?, excerpt=?, content=?, image=?, image_alt=?, meta_title=?, meta_description=?, faqs=?, custom_schema=?, status=?, published_at=? WHERE id=?', array_merge($values, [$id]));
            record_slug_change('post', $id, $post['slug'], $slug);
            if ($image !== $post['image']) delete_upload($post['image']);
        } else {
            db_run('INSERT INTO posts (category_id,title,slug,excerpt,content,image,image_alt,meta_title,meta_description,faqs,custom_schema,status,published_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', $values);
            $id = (int) db()->lastInsertId();
            record_slug_change('post', $id, '', $slug);
        }
        flash('success', 'Post saved.');
        redirect(admin_url('post-edit.php') . '?id=' . $id);
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    }
}
admin_header($post ? 'Edit post' : 'New post', 'posts.php');
?>
<div class="head"><h1><?= $post ? 'Edit post' : 'New post' ?></h1><a class="btn ghost" href="<?= admin_url('posts.php') ?>">Back</a></div>
<?php if ($error): ?><p class="alert error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <fieldset class="card"><legend>Article</legend>
    <label>Title*<input name="title" maxlength="200" required value="<?= e($d['title'] ?? '') ?>" data-title></label>
    <label>Summary*<textarea name="excerpt" maxlength="500" rows="2" required><?= e($d['excerpt'] ?? '') ?></textarea></label>
    <label>Content<textarea name="content" rows="16" data-editor><?= e($d['content'] ?? '') ?></textarea></label>
    <?= category_select('blog', isset($d['category_id']) ? (int) $d['category_id'] : null) ?>
  </fieldset>
  <fieldset class="card"><legend>Cover image</legend>
    <?php if (!empty($post['image'])): ?><img class="thumb" src="<?= e(media_url($post['image'])) ?>" alt=""><?php endif; ?>
    <label>Upload JPG, PNG or WEBP (up to 5 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
    <label>Image description (alt text)<input name="image_alt" maxlength="200" value="<?= e($d['image_alt'] ?? '') ?>"></label>
  </fieldset>
  <?= repeater('FAQs', 'faq_q', 'faq_a', 'Question', 'Answer', $faqs) ?>
  <?= seo_fields($d, config('routes')['post']) ?>
  <fieldset class="card"><legend>Publish</legend>
    <label>Status<select name="status"><option value="draft"<?= $d['status'] === 'draft' ? ' selected' : '' ?>>Draft</option><option value="published"<?= $d['status'] === 'published' ? ' selected' : '' ?>>Published</option></select></label>
    <button class="btn" type="submit">Save post</button>
  </fieldset>
</form>
<?php admin_footer(true); ?>
