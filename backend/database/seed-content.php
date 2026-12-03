<?php
// Command line only: php database/seed-content.php
// Adds full text to the four starter blog posts.
// Safe to run again: it never overwrites something an administrator has edited.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/init.php';

$j = fn(array $rows) => json_encode($rows, JSON_UNESCAPED_UNICODE);

/* ------------------------------------------------------------------ blog */
$posts = require __DIR__ . '/blog-content.php';
$updated = 0;
foreach ($posts as $slug => $p) {
    $row = db_one('SELECT id, content, excerpt, faqs, meta_title, meta_description FROM posts WHERE slug = ?', [$slug]);
    // only posts that still hold nothing but the starter summary
    if (!$row || trim(strip_tags(html_entity_decode($row['content']))) !== trim($row['excerpt'])) continue;
    db_run('UPDATE posts SET content = ?, faqs = ?, meta_title = ?, meta_description = ? WHERE id = ?',
        [clean_html($p['html']), $j($p['faqs']), $p['meta'], $p['desc'], (int) $row['id']]);
    $updated++;
}
echo "Blog posts filled: $updated\n";

