<?php
declare(strict_types=1);

/* ---------- output ---------- */
function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
/** Site-relative URL that works from nested routes like /blog/some-slug */
function url(string $path = ''): string
{
    return BASE . '/' . ltrim($path, '/');
}
/** Static file URL with its modification time, so browsers pick up changes */
function asset(string $path): string
{
    $file = ROOT . '/' . $path;
    return url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}
/** URL of a file inside the backend folder */
function backend_url(string $path = ''): string
{
    return url(BACKEND_WEB . '/' . ltrim($path, '/'));
}
function backend_asset(string $path): string
{
    $file = BACKEND_DIR . '/' . $path;
    return backend_url($path) . (is_file($file) ? '?v=' . filemtime($file) : '');
}
/** Where every public form posts to */
function form_action(): string
{
    return backend_url('api/form.php');
}
function absolute_url(string $path = ''): string
{
    return APP_URL . '/' . ltrim($path, '/');
}
/** URL of a stored image: uploaded file path or an https image */
function media_url(?string $path): string
{
    if (!$path) return backend_url('assets/logo.png');
    return str_starts_with($path, 'https://') ? $path : backend_url($path);
}
/** Full address of a stored image, for Open Graph and schema */
function media_absolute(string $path): string
{
    return str_starts_with($path, 'https://') ? $path : absolute_url(BACKEND_WEB . '/' . $path);
}
function json_ld(array $data): string
{
    return '<script type="application/ld+json">'
        . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>';
}

/* ---------- headers + session ---------- */
function send_security_headers(): void
{
    if (headers_sent()) return;
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // No inline <script> is allowed anywhere; JSON-LD blocks are data, not script execution.
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob: " . env('CSP_IMG_HOSTS') . "; font-src 'self' data:; connect-src 'self'; "
        . "frame-src 'self' " . env('CSP_FRAME_HOSTS') . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if (IS_HTTPS) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('swasti_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => BASE . '/',
        'secure' => IS_HTTPS,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}
function csrf_valid(): bool
{
    $sent = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}
/** Hidden fields every public form needs: CSRF token and a honeypot bots tend to fill */
function form_guard_fields(): string
{
    return csrf_field()
        . '<div class="hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>';
}

/* ---------- input ---------- */
function input(string $key, int $max = 255, ?array $source = null): string
{
    $source ??= $_POST;
    $v = $source[$key] ?? '';
    if (!is_string($v)) return '';
    // drop invalid UTF-8 and control characters (keep newlines and tabs)
    $v = mb_convert_encoding($v, 'UTF-8', 'UTF-8');
    $v = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
    return mb_substr(trim($v), 0, $max);
}
/** True when plain-text input tries to carry markup or script */
function has_markup(string $v): bool
{
    return (bool) preg_match('/<\s*[a-z!\/?]|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|\bon[a-z]+\s*=\s*["\']/i', $v);
}

/* ---------- navigation ---------- */
function redirect(string $path): never
{
    // only ever redirect inside this site
    if (!str_starts_with($path, BASE . '/') || str_starts_with($path, '//')) $path = url();
    header('Location: ' . $path, true, 303);
    exit;
}
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}
function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- misc ---------- */
function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}
/** Fixed-window rate limiter stored in the database. Returns false when the limit is exceeded. */
function rate_limit(string $bucket, int $max, int $seconds): bool
{
    $key = hash('sha256', $bucket . '|' . client_ip());
    $now = time();
    db_run('INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, ?)
            ON DUPLICATE KEY UPDATE hits = IF(window_start < ?, 1, hits + 1), window_start = IF(window_start < ?, ?, window_start)',
        [$key, $now, $now - $seconds, $now - $seconds, $now]);
    return (int) db_value('SELECT hits FROM rate_limits WHERE bucket = ?', [$key]) <= $max;
}
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text));
    $text = str_replace('&', ' and ', $text);
    $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim(substr($text, 0, 150), '-');
}
function paginate(int $total, int $perPage): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    return ['page' => $page, 'pages' => $pages, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage];
}
function pager_html(array $p, array $keep = []): string
{
    if ($p['pages'] < 2) return '';
    $out = '<nav class="pager" aria-label="Pagination">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $q = http_build_query($keep + ['page' => $i]);
        $out .= '<a href="?' . e($q) . '"' . ($i === $p['page'] ? ' class="on" aria-current="page"' : '') . '>' . $i . '</a>';
    }
    return $out . '</nav>';
}
