<?php
// Loaded by every PHP entry point (site, API, admin, CLI).
declare(strict_types=1);

define('BACKEND_DIR', dirname(__DIR__));
define('BACKEND_WEB', basename(BACKEND_DIR)); // folder name used in URLs
define('ROOT', dirname(BACKEND_DIR));         // the website that contains the backend
require BACKEND_DIR . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(BACKEND_DIR)->safeLoad();

function config(string $key): mixed
{
    static $c = null;
    $c ??= require BACKEND_DIR . '/config.php';
    return $c[$key] ?? null;
}

function env(string $key, string $default = ''): string
{
    $v = $_ENV[$key] ?? getenv($key);
    return ($v === false || $v === null || $v === '') ? $default : (string) $v;
}

define('IS_PROD', env('APP_ENV', 'production') !== 'development');
define('APP_URL', rtrim(env('APP_URL'), '/'));
// Path the site lives under, e.g. "/swasti-home-decor" or ""
define('BASE', rtrim((string) parse_url(APP_URL, PHP_URL_PATH), '/'));
define('IS_HTTPS', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || str_starts_with(APP_URL, 'https://'));

error_reporting(E_ALL);
ini_set('display_errors', IS_PROD ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', BACKEND_DIR . '/storage/logs/php-error.log');
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Kolkata'));
mb_internal_encoding('UTF-8');

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $e): void {
        error_log((string) $e);
        if (!headers_sent()) http_response_code(500);
        echo IS_PROD ? 'Something went wrong. Please try again later.' : '<pre>' . htmlspecialchars((string) $e) . '</pre>';
        exit;
    });
    send_security_headers();
    start_secure_session();
}
