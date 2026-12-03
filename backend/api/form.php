<?php
// Single endpoint for all public forms. JSON for fetch(), redirect with a message without JavaScript.
require dirname(__DIR__) . '/init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
try {
    $result = handle_public_form();
} catch (Throwable $ex) {
    error_log((string) $ex);
    $result = ['ok' => false, 'status' => 500, 'message' => 'We could not save your request. Please try again or call us.'];
}

if ($wantsJson) {
    http_response_code($result['ok'] ? 200 : ($result['status'] ?? 400));
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    unset($result['status']);
    echo json_encode($result);
    exit;
}

flash($result['ok'] ? 'success' : 'error', implode(' ', array_merge([$result['message']], array_values($result['errors'] ?? []))));
$ref = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH);
redirect(is_string($ref) ? $ref : url());
