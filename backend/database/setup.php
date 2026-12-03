<?php
// Command line only.
//   php backend/database/setup.php                      create database + tables, seed the first blog posts
//   php backend/database/setup.php --admin=yourname     also create / reset an admin (asks for the password)
//   add --super to give that account the super admin role (only a super admin can change passwords)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/init.php';

$name = env('DB_NAME');
if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) exit("DB_NAME in .env must contain only letters, numbers and underscores.\n");

$server = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')), env('DB_USER'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) db()->exec($statement);
// upgrades for databases created by an earlier version
db()->exec('ALTER TABLE enquiries MODIFY type VARCHAR(30) NOT NULL');
db()->exec('ALTER TABLE slug_redirects MODIFY type VARCHAR(10) NOT NULL');
db()->exec("ALTER TABLE enquiries MODIFY status VARCHAR(20) NOT NULL DEFAULT 'new'");
db()->exec("UPDATE enquiries SET status = 'contacted' WHERE status = 'closed'");
if (!db_one("SHOW COLUMNS FROM enquiries LIKE 'follow_up_date'")) db()->exec('ALTER TABLE enquiries ADD follow_up_date DATE NULL AFTER status');
if (!db_one("SHOW COLUMNS FROM enquiries LIKE 'extra'")) db()->exec('ALTER TABLE enquiries ADD extra TEXT NULL AFTER message');
if (!db_one("SHOW COLUMNS FROM admins LIKE 'role'")) db()->exec("ALTER TABLE admins ADD role VARCHAR(20) NOT NULL DEFAULT 'admin' AFTER password_hash");
// there must always be one super admin: the oldest account gets the role
if (!db_value("SELECT COUNT(*) FROM admins WHERE role = 'super_admin'")) db()->exec("UPDATE admins SET role = 'super_admin' ORDER BY id LIMIT 1");
echo "Tables ready in database `$name`.\n";

// Starter posts of this website. Delete this block (and seed-content.php) in another project.
if (config('name') === 'Swasti Home Decor' && (int) db_value('SELECT COUNT(*) FROM posts') === 0) {
    // website photos are copied into the uploads folder, so no external links are stored
    $img = fn(string $id) => import_image(ROOT . '/assets/img/photos/' . $id . '.webp', 'posts');
    $posts = [
        ['Curtains', 'How to Choose the Right Curtain Fabric for Every Room', "Blackout for bedrooms, sheer for living rooms, cotton for kids' rooms. Here is a simple guide to picking fabric that looks great and lasts for years.", $img('side-cabinet'), '2026-12-02'],
        ['Fittings', 'Curtain Rod, Track or Channel: Which Fitting Suits Your Home?', 'Each fitting changes how your curtains hang and move. We explain the difference so you can decide before the measurement visit.', $img('sofa-with-cushions'), '2026-11-18'],
        ['Sofa Covers', 'Sofa Covers vs Reupholstery: What Makes Sense for You?', 'Fresh look, lower cost, and no heavy lifting. See when a custom-stitched cover is the smarter choice for your sofa.', $img('tufted-chair'), '2026-10-27'],
        ['Wallpaper', 'Wallpaper Ideas to Make a Small Room Feel Bigger', 'The right pattern and colour can open up a room. Simple wallpaper ideas that work well in Greater Noida homes.', $img('bedroom-orange'), '2026-10-09'],
    ];
    foreach ($posts as [$cat, $title, $excerpt, $image, $date]) {
        db_run("INSERT IGNORE INTO categories (type, name, slug) VALUES ('blog', ?, ?)", [$cat, slugify($cat)]);
        $catId = (int) db_value("SELECT id FROM categories WHERE type='blog' AND slug=?", [slugify($cat)]);
        db_run("INSERT INTO posts (category_id, title, slug, excerpt, content, image, image_alt, status, published_at) VALUES (?,?,?,?,?,?,?,'published',?)",
            [$catId, $title, slugify($title), $excerpt, '<p>' . htmlspecialchars($excerpt, ENT_NOQUOTES) . '</p>', $image, $title, $date . ' 10:00:00']);
    }
    echo "Added the 4 existing blog posts.\n";
}

foreach ($argv as $arg) {
    if (!str_starts_with($arg, '--admin=')) continue;
    $user = trim(substr($arg, 8));
    if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $user)) exit("Username: 3-60 letters, numbers, dot, dash or underscore.\n");
    $pass = getenv('ADMIN_PASSWORD') ?: '';
    if ($pass === '') {
        echo "Password for '$user' (min 10 characters, will be visible while typing): ";
        $pass = trim((string) fgets(STDIN));
    }
    if (strlen($pass) < 10) exit("Password must be at least 10 characters.\n");
    // --super makes this account a super admin; the very first account always is one
    $super = in_array('--super', $argv, true) || !db_value("SELECT COUNT(*) FROM admins WHERE role = 'super_admin'");
    db_run('INSERT INTO admins (username, password_hash, role) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)' . ($super ? ", role = 'super_admin'" : ''),
        [$user, password_hash($pass, PASSWORD_DEFAULT), $super ? 'super_admin' : 'admin']);
    echo "Admin '$user' saved" . ($super ? ' (super admin)' : '') . ".\n";
}
if ((int) db_value('SELECT COUNT(*) FROM admins') === 0) echo "No admin yet. Run: php backend/database/setup.php --admin=yourname\n";
