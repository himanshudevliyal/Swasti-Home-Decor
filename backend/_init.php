<?php
// Required first by every admin page.
require __DIR__ . '/init.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

const ADMIN_IDLE_SECONDS = 1800;
const ADMIN_ROLES = ['user' => 'User', 'admin' => 'Admin', 'super_admin' => 'Super Admin'];
// which roles each role may create; only a super admin changes passwords or deletes accounts
const ROLE_MAY_CREATE = ['super_admin' => ['user', 'admin', 'super_admin'], 'admin' => ['user'], 'user' => []];

function admin_url(string $page = ''): string
{
    return backend_url($page);
}
function has_module(string $name): bool
{
    return in_array($name, config('modules') ?? [], true);
}
/** Pages of a switched-off module are not reachable */
function require_module(string $name): void
{
    require_admin();
    if (!has_module($name)) redirect(admin_url('dashboard.php'));
}
function current_admin(): ?array
{
    $a = $_SESSION['admin'] ?? null;
    if (!$a) return null;
    // expire idle sessions and refuse a session that moved to another browser
    $stale = time() - $a['seen'] > ADMIN_IDLE_SECONDS || $a['agent'] !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    // the database decides: a deleted account or a changed password ends the session, and the role is always current
    $row = $stale ? null : db_one('SELECT username, password_hash, role FROM admins WHERE id = ?', [$a['id']]);
    if (!$row || ($a['pw'] ?? '') !== hash('sha256', $row['password_hash'])) {
        unset($_SESSION['admin']);
        return null;
    }
    $_SESSION['admin']['seen'] = time();
    return ['id' => $a['id'], 'name' => $row['username'], 'role' => $row['role']];
}
function is_super_admin(): bool
{
    return (current_admin()['role'] ?? '') === 'super_admin';
}
function require_super_admin(): void
{
    require_admin();
    if (is_super_admin()) return;
    flash('error', 'Only a super admin can do that.');
    redirect(admin_url('dashboard.php'));
}
function require_admin(): void
{
    if (!current_admin()) redirect(admin_url('index.php'));
}
/** @return array<string,string> roles the signed-in person may give to a new account */
function creatable_roles(): array
{
    return array_intersect_key(ADMIN_ROLES, array_flip(ROLE_MAY_CREATE[current_admin()['role'] ?? ''] ?? []));
}
function require_user_manager(): void
{
    require_admin();
    if (creatable_roles()) return;
    flash('error', 'You cannot manage users.');
    redirect(admin_url('dashboard.php'));
}
/** The User role can only look at things */
function can_edit(): bool
{
    return in_array(current_admin()['role'] ?? '', ['super_admin', 'admin'], true);
}
function require_editor(): void
{
    require_admin();
    if (can_edit()) return;
    flash('error', 'Your account can only view. Ask an admin to make changes.');
    redirect(admin_url('dashboard.php'));
}
/** Every state-changing admin request must be a POST with a valid CSRF token. */
function is_post_action(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return false;
    if (!csrf_valid()) {
        // an oversized upload empties $_POST entirely
        flash('error', empty($_POST) ? 'The upload was too large. Use smaller images.' : 'Session expired. Please try again.');
        redirect((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    }
    require_editor();
    return true;
}
/** Dark and light version of the logo; CSS shows the one that suits the theme */
function admin_logo(): string
{
    $alt = e(config('name'));
    return '<img class="on-light" src="' . backend_asset('assets/logo.png') . '" alt="' . $alt . '"><img class="on-dark" src="' . backend_asset('assets/logo-white.png') . '" alt="' . $alt . '">';
}
/** Small line icons, drawn inline so the panel needs no icon library */
function icon(string $name): string
{
    $paths = [
        'dashboard.php' => '<rect x="4" y="4" width="6" height="6" rx="2"/><rect x="14" y="4" width="6" height="6" rx="2"/><rect x="4" y="14" width="6" height="6" rx="2"/><rect x="14" y="14" width="6" height="6" rx="2"/>',
        'inbox' => '<path d="M4 13l3-8h10l3 8v6H4z"/><path d="M4 13h5l1 2h4l1-2h5"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M4 7l8 6 8-6"/>',
        'pen' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13 7l4 4"/>',
        'box' => '<path d="M12 3l8 4v10l-8 4-8-4V7z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
        'tag' => '<path d="M4 4h7l9 9-7 7-9-9z"/><circle cx="8.5" cy="8.5" r="1.2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M5 20c1-4 4-6 7-6s6 2 7 6"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
        'logout' => '<path d="M10 4H5v16h5"/><path d="M14 8l4 4-4 4M18 12H9"/>',
        'file' => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'moon' => '<path d="M20 14.5A8 8 0 019.5 4a8 8 0 1010.5 10.5z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'arrow' => '<path d="M7 17L17 7M9 7h8v8"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="3"/><path d="M4 10h16M8 3v4M16 3v4"/>',
    ];
    $alias = ['enquiries.php' => 'inbox', 'subscribers.php' => 'mail', 'posts.php' => 'pen', 'products.php' => 'box', 'pages.php' => 'file', 'categories.php' => 'tag', 'account.php' => 'user'];
    return '<svg class="ic" viewBox="0 0 24 24" aria-hidden="true">' . ($paths[$alias[$name] ?? $name] ?? '') . '</svg>';
}
function admin_header(string $title, string $active): void
{
    $me = current_admin();
    $super = ($me['role'] ?? '') === 'super_admin';
    $nav = ['dashboard.php' => 'Dashboard']
        + (creatable_roles() ? ['users.php' => 'Users'] : [])
        + ['enquiries.php' => 'Enquiries', 'subscribers.php' => 'Subscribers', 'report.php' => 'Reports']
        + (has_module('posts') ? ['posts.php' => 'Blogs'] : [])
        + (has_module('pages') ? ['pages.php' => 'Pages'] : [])
        + (has_module('products') ? ['products.php' => 'Products'] : [])
        + (has_module('posts') || has_module('products') ? ['categories.php' => 'Categories'] : []);
    // quick "add new" shortcuts of the left rail
    $add = creatable_roles() ? [['user-edit.php', 'user', 'Add user']] : [];
    if (has_module('posts')) $add[] = ['post-edit.php', 'pen', 'New blog post'];
    if (has_module('pages')) $add[] = ['page-edit.php', 'file', 'New page'];
    if (has_module('products')) $add[] = ['product-edit.php', 'box', 'New product'];
    if (has_module('posts') || has_module('products')) $add[] = ['category-edit.php', 'tag', 'Add category'];
    $theme = ($_COOKIE['admin_theme'] ?? '') === 'dark' ? 'dark' : 'light';
    if (!can_edit()) $add = [];
    ?><!DOCTYPE html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | <?= e(config('name')) ?> Admin</title>
<link rel="icon" href="<?= backend_asset('assets/favicon.png') ?>" type="image/png">
<link rel="stylesheet" href="<?= backend_asset('assets/theme.css') ?>">
<link rel="stylesheet" href="<?= backend_asset('assets/admin.css') ?>">
</head>
<body class="<?= $me ? 'app' : 'auth' ?>">
<?php if ($me): $name = ucfirst($me['name']); ?>
<aside class="rail" aria-label="Shortcuts">
  <a class="r-btn" href="<?= admin_url('dashboard.php') ?>" data-back data-tip="Back" aria-label="Back"><?= icon('back') ?></a>
  <?php if ($add): ?><hr><?php endif; ?>
  <?php foreach ($add as [$to, $ic, $label]): ?>
  <a class="r-btn add" href="<?= admin_url($to) ?>" data-tip="<?= e($label) ?>" aria-label="<?= e($label) ?>"><?= icon($ic) ?><b aria-hidden="true">+</b></a>
  <?php endforeach; ?>
  <div class="r-theme" role="group" aria-label="Theme">
    <button type="button" data-theme-set="dark" data-tip="Dark theme" aria-label="Dark theme" aria-pressed="<?= $theme === 'dark' ? 'true' : 'false' ?>"><?= icon('moon') ?></button>
    <button type="button" data-theme-set="light" data-tip="Light theme" aria-label="Light theme" aria-pressed="<?= $theme === 'light' ? 'true' : 'false' ?>"><?= icon('sun') ?></button>
  </div>
  <form method="post" action="<?= admin_url('logout.php') ?>"><?= csrf_field() ?><button class="r-btn" type="submit" data-tip="Log out" aria-label="Log out"><?= icon('logout') ?></button></form>
</aside>
<header class="topbar">
  <div class="topnav">
    <a class="brand" href="<?= admin_url('dashboard.php') ?>"><?= admin_logo() ?></a>
    <nav><?php foreach ($nav as $file => $label): ?><a href="<?= admin_url($file) ?>"<?= $file === $active ? ' class="on" aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
    <details class="usermenu">
      <summary><i aria-hidden="true"><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></i><span><?= e($name) ?></span></summary>
      <div class="menu">
        <div class="who"><i><?= icon('user') ?></i><span><b><?= e($name) ?></b><small><?= e(ADMIN_ROLES[$me['role']] ?? $me['role']) ?></small></span></div>
        <?php if ($super): ?><a href="<?= admin_url('account.php') ?>"><?= icon('key') ?>Change password</a><?php endif; ?>
        <a href="<?= url() ?>" target="_blank" rel="noopener"><?= icon('globe') ?>View website</a>
        <form method="post" action="<?= admin_url('logout.php') ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?>Log out</button></form>
      </div>
    </details>
  </div>
</header>
<?php endif; ?>
<main>
<?php foreach (take_flashes() as [$type, $message]): ?><p class="alert <?= e($type) ?>" role="alert"><?= e($message) ?></p><?php endforeach;
}
function admin_footer(bool $editor = false): void
{
    ?></main>
<?php if ($editor): ?><script src="<?= backend_asset('assets/tinymce/tinymce.min.js') ?>"></script><?php endif; ?>
<script src="<?= backend_asset('assets/admin.js') ?>"></script>
</body>
</html>
<?php
}
/** One-button POST form (delete, status change) */
function action_button(string $action, int $id, string $label, string $class = '', string $confirm = ''): string
{
    if (!can_edit()) return '';
    return '<form method="post" class="inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn small ' . e($class) . '" type="submit">' . e($label) . '</button></form>';
}
/** FAQ / specification editor rows */
function repeater(string $title, string $nameA, string $nameB, string $labelA, string $labelB, array $rows): string
{
    $row = fn(string $a, string $b) => '<div class="rep-row"><input name="' . $nameA . '[]" maxlength="300" placeholder="' . e($labelA) . '" value="' . e($a) . '">'
        . '<textarea name="' . $nameB . '[]" maxlength="2000" rows="2" placeholder="' . e($labelB) . '">' . e($b) . '</textarea>'
        . '<button type="button" class="btn small danger" data-remove>Remove</button></div>';
    $html = '<fieldset class="card"><legend>' . e($title) . '</legend><div data-rows>';
    foreach ($rows as [$a, $b]) $html .= $row((string) $a, (string) $b);
    return $html . '</div><template>' . $row('', '') . '</template><button type="button" class="btn small ghost" data-add>+ Add</button></fieldset>';
}
/** What the admin typed into the schema boxes */
function schema_inputs(): array
{
    $blocks = is_array($_POST['custom_schema'] ?? null) ? array_slice(array_values($_POST['custom_schema']), 0, 10) : [];
    return array_map(fn($v) => input('v', 12000, ['v' => $v]), $blocks);
}
/** Schema editor: one box per schema, as many as needed */
function schema_fields(array|string|null $value): string
{
    // an array means the form is being shown again after an error: keep the typed text
    $boxes = is_array($value) ? $value : array_map(fn($s) => json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), schema_list($value));
    if (!$boxes) $boxes = [''];
    $example = '{&quot;@context&quot;: &quot;https://schema.org&quot;, &quot;@type&quot;: &quot;Service&quot;, &quot;name&quot;: &quot;Curtain Stitching&quot;}';
    $box = fn(string $text) => '<div class="schema-box"><textarea name="custom_schema[]" rows="7" spellcheck="false" class="code" placeholder="' . $example . '">' . e($text) . '</textarea>'
        . '<button type="button" class="btn small danger" data-remove>Remove this schema</button></div>';
    $html = '<fieldset class="card"><legend>Schema markup (optional)</legend>'
        . '<p class="hint">Add as many as you need. Paste JSON-LD, with or without the &lt;script type="application/ld+json"&gt; tags. FAQ schema is added automatically.</p><div data-rows>';
    foreach ($boxes as $text) $html .= $box((string) $text);
    return $html . '</div><template>' . $box('') . '</template><button type="button" class="btn small ghost" data-add>+ Add another schema</button></fieldset>';
}
/** Shared SEO block of the post and product editors */
function seo_fields(array $d, string $prefix): string
{
    return '<fieldset class="card"><legend>URL and SEO</legend>'
        . '<label>Slug <small>Leave empty to create it from the title. Changing it keeps the old link working.</small>'
        . '<span class="prefix"><em>' . e(rtrim(url($prefix), '/') . '/') . '</em><input name="slug" maxlength="150" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="' . e($d['slug'] ?? '') . '" data-slug></span></label>'
        . '<label>SEO title<input name="meta_title" maxlength="200" value="' . e($d['meta_title'] ?? '') . '"></label>'
        . '<label>Meta description<textarea name="meta_description" maxlength="320" rows="2">' . e($d['meta_description'] ?? '') . '</textarea></label>'
        . '</fieldset>' . schema_fields($d['custom_schema'] ?? null);
}
function category_select(string $type, ?int $current): string
{
    $html = '<label>Category<select name="category_id"><option value="">None</option>';
    foreach (db_all('SELECT id, name FROM categories WHERE type = ? ORDER BY name', [$type]) as $c) {
        $html .= '<option value="' . (int) $c['id'] . '"' . ((int) $c['id'] === $current ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $html . '</select></label>';
}
function valid_category(string $type): ?int
{
    $id = (int) input('category_id', 10);
    return $id && db_value('SELECT id FROM categories WHERE id = ? AND type = ?', [$id, $type]) ? $id : null;
}
