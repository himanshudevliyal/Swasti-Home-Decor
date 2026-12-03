<?php
// Blog posts and products: sanitising, slugs, uploads, queries.
declare(strict_types=1);

/** Allow-list HTML cleaner for rich text. Everything not listed (scripts, handlers, iframes, styles) is removed. */
function clean_html(string $html): string
{
    static $purifier = null;
    if ($purifier === null) {
        $c = HTMLPurifier_Config::createDefault();
        $c->set('Cache.SerializerPath', BACKEND_DIR . '/storage/purifier');
        $c->set('HTML.Allowed', 'p,br,hr,h2,h3,h4,strong,b,em,i,u,s,ul,ol,li,blockquote,a[href|title],img[src|alt|width|height],table,thead,tbody,tr,th[colspan|rowspan],td[colspan|rowspan]');
        $c->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $c->set('Attr.EnableID', false);
        $c->set('HTML.Nofollow', false);
        $purifier = new HTMLPurifier($c);
    }
    return $purifier->purify($html);
}

/**
 * Hand-written JSON-LD, any number of blocks. Each block may be one object, a list of objects, or one or more
 * <script type="application/ld+json"> wrappers copied from a schema tool. Only schema.org data is kept and it is
 * re-encoded before output, so nothing here can run as code.
 * @param string[] $blocks
 * @return array<int,array>
 */
function parse_custom_schemas(array $blocks): array
{
    $out = [];
    foreach ($blocks as $n => $raw) {
        $raw = trim((string) $raw);
        if ($raw === '') continue;
        $where = 'Schema ' . ($n + 1) . ': ';
        // unwrap only when the whole box is made of JSON-LD script tags
        $wrapper = '#<script\s+type=(["\'])application/ld\+json\1\s*>(.*?)</script>#is';
        $parts = [$raw];
        if (preg_match_all($wrapper, $raw, $m) && trim((string) preg_replace($wrapper, '', $raw)) === '') $parts = $m[2];
        foreach ($parts as $part) {
            $data = json_decode(trim($part), true, 32);
            if (!is_array($data)) throw new InvalidArgumentException($where . 'this is not valid JSON-LD. Check commas and quotes.');
            foreach (array_is_list($data) ? $data : [$data] as $item) {
                if (!is_array($item) || !str_contains((string) ($item['@context'] ?? ''), 'schema.org') || (empty($item['@type']) && empty($item['@graph']))) {
                    throw new InvalidArgumentException($where . 'each schema needs "@context": "https://schema.org" and "@type".');
                }
                array_walk_recursive($item, function ($v) use ($where): void {
                    if (is_string($v) && has_markup($v)) throw new InvalidArgumentException($where . 'values must not contain HTML or scripts.');
                });
                $out[] = $item;
            }
        }
    }
    if (count($out) > 10) throw new InvalidArgumentException('Use at most 10 schemas on one page.');
    return $out;
}
/** Stored schemas as a list (also reads rows saved when only one was allowed) */
function schema_list(?string $stored): array
{
    $data = rows_from_json($stored);
    if (!$data) return [];
    return array_is_list($data) ? $data : [$data];
}
/** Repeatable rows (FAQs, specifications) from two parallel POST arrays, plain text only. */
function paired_rows(string $keyA, string $keyB): array
{
    $a = is_array($_POST[$keyA] ?? null) ? $_POST[$keyA] : [];
    $b = is_array($_POST[$keyB] ?? null) ? $_POST[$keyB] : [];
    $rows = [];
    foreach (array_slice($a, 0, 40, true) as $i => $first) {
        $first = input('v', 300, ['v' => $first]);
        $second = input('v', 2000, ['v' => $b[$i] ?? '']);
        if ($first === '' || $second === '') continue;
        if (has_markup($first) || has_markup($second)) throw new InvalidArgumentException('FAQs and specifications must be plain text.');
        $rows[] = [$first, $second];
    }
    return $rows;
}
function rows_from_json(?string $json): array
{
    $d = json_decode((string) $json, true);
    return is_array($d) ? $d : [];
}
function faq_schema(array $faqs): ?array
{
    if (!$faqs) return null;
    return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(
        fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs)];
}

/* ---------- slugs ---------- */
const SLUG_TABLES = ['post' => 'posts', 'product' => 'products', 'page' => 'pages'];

/** Addresses already used by the website itself: its files, folders and routes */
function reserved_slug(string $slug): bool
{
    $taken = array_merge(array_values(config('routes') ?? []), [BACKEND_WEB, 'index', 'admin', 'api', 'sitemap']);
    foreach (scandir(ROOT) ?: [] as $entry) {
        if ($entry[0] !== '.') $taken[] = strtolower(pathinfo($entry, PATHINFO_FILENAME));
    }
    return in_array($slug, $taken, true);
}

function slug_taken(string $type, string $slug, int $ignoreId): bool
{
    return (bool) db_value('SELECT id FROM ' . SLUG_TABLES[$type] . ' WHERE slug = ? AND id <> ?', [$slug, $ignoreId]);
}
/**
 * A hand-typed slug must be valid and free (error otherwise).
 * An empty one is generated from the title and numbered until free.
 */
function resolve_slug(string $type, string $typed, string $title, int $id): string
{
    if ($typed !== '') {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $typed) || strlen($typed) > 150) throw new InvalidArgumentException('Slug may use small letters, numbers and single hyphens only.');
        if ($type === 'page' && reserved_slug($typed)) throw new InvalidArgumentException("The address \"/$typed\" is already used by the website. Choose another.");
        if (slug_taken($type, $typed, $id)) throw new InvalidArgumentException("The slug \"$typed\" is already used. Choose another.");
        return $typed;
    }
    $base = slugify($title);
    if ($base === '') throw new InvalidArgumentException('Please type a slug (the title has no Latin letters or numbers to build one from).');
    for ($slug = $base, $n = 2; ($type === 'page' && reserved_slug($slug)) || slug_taken($type, $slug, $id); $n++) $slug = "$base-$n";
    return $slug;
}
function record_slug_change(string $type, int $id, string $old, string $new): void
{
    db_run('DELETE FROM slug_redirects WHERE type = ? AND old_slug = ?', [$type, $new]);
    if ($old !== '' && $old !== $new) {
        db_run('INSERT INTO slug_redirects (type, old_slug, entity_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE entity_id = VALUES(entity_id)', [$type, $old, $id]);
    }
}
/** 301 to the new address if this slug was renamed, otherwise nothing. */
function follow_old_slug(string $type, string $slug, string $prefix): void
{
    $new = db_value('SELECT t.slug FROM slug_redirects r JOIN ' . SLUG_TABLES[$type] . " t ON t.id = r.entity_id WHERE r.type = ? AND r.old_slug = ? AND t.status = 'published'", [$type, $slug]);
    if ($new) {
        header('Location: ' . url($prefix . '/' . $new), true, 301);
        exit;
    }
}

/* ---------- image upload ---------- */
/**
 * Stores an uploaded image safely: real type checked, re-encoded (strips anything hidden inside), random name.
 * @return string path relative to the site root, e.g. uploads/products/ab12.webp
 */
function store_image(array $file, string $folder): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Image upload failed (maximum size 5 MB).');
    if ($file['size'] > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) throw new InvalidArgumentException('Images must be 5 MB or smaller.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'];
    $info = @getimagesize($file['tmp_name']);
    if (!isset($types[$mime]) || !$info || $info[0] * $info[1] > 40_000_000) throw new InvalidArgumentException('Only JPG, PNG or WEBP images are allowed.');
    $src = @$types[$mime]($file['tmp_name']);
    if (!$src) throw new InvalidArgumentException('That image file is damaged.');
    [$w, $h] = [imagesx($src), imagesy($src)];
    $scale = min(1, 1600 / max($w, $h));
    $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
    $webp = function_exists('imagewebp');
    $path = 'uploads/' . $folder . '/' . bin2hex(random_bytes(12)) . ($webp ? '.webp' : '.png');
    $dir = BACKEND_DIR . '/uploads/' . $folder;
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $ok = $webp ? imagewebp($dst, BACKEND_DIR . '/' . $path, 82) : imagepng($dst, BACKEND_DIR . '/' . $path);
    imagedestroy($src);
    imagedestroy($dst);
    if (!$ok) throw new RuntimeException('Could not save the image.');
    return $path;
}
/** Copies an image that is already on this server into uploads/ (used by setup scripts). */
function import_image(string $source, string $folder): ?string
{
    if (!is_file($source)) return null;
    $path = 'uploads/' . $folder . '/' . bin2hex(random_bytes(12)) . '.webp';
    if (!is_dir(BACKEND_DIR . '/uploads/' . $folder)) mkdir(BACKEND_DIR . '/uploads/' . $folder, 0755, true);
    return copy($source, BACKEND_DIR . '/' . $path) ? $path : null;
}
/** Deletes a stored upload; ignores anything outside the uploads folder. */
function delete_upload(?string $path): void
{
    if (!$path || !preg_match('#^uploads/(posts|products|pages)/[a-f0-9]{24}\.(webp|png)$#', $path)) return;
    if (is_file(BACKEND_DIR . '/' . $path)) unlink(BACKEND_DIR . '/' . $path);
}

/* ---------- public queries ---------- */
const POST_SELECT = 'SELECT p.*, c.name AS category FROM posts p LEFT JOIN categories c ON c.id = p.category_id';
const PRODUCT_SELECT = 'SELECT p.*, c.name AS category, (SELECT path FROM product_images i WHERE i.product_id = p.id ORDER BY sort_order, id LIMIT 1) AS image
    FROM products p LEFT JOIN categories c ON c.id = p.category_id';

function published_posts(int $limit, int $offset = 0): array
{
    return db_all(POST_SELECT . " WHERE p.status = 'published' ORDER BY p.published_at DESC, p.id DESC LIMIT ? OFFSET ?", [$limit, $offset]);
}
