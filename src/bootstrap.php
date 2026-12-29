<?php
declare(strict_types=1);

// Loaded first by every page and API endpoint.

const APP_ROOT = __DIR__ . '/..';

function config(string $name): string
{
    static $local = null;
    if ($local === null) {
        $file = APP_ROOT . '/config.local.php';
        $local = is_file($file) ? require $file : [];
    }
    $defaults = [
        'data_dir' => APP_ROOT . '/storage',
        'db_dsn' => '',
        'db_user' => '',
        'db_pass' => '',
        'timezone' => 'Africa/Lusaka',
        'admin_local_only' => '1',
        'public_url' => '',
    ];
    $env = getenv('ATTENDANCE_' . strtoupper($name));
    return $env !== false ? $env : (string) ($local[$name] ?? $defaults[$name]);
}

// Never show errors to visitors; write them to a log instead.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', config('data_dir') . '/php-error.log');
date_default_timezone_set(config('timezone'));

// API responses are JSON; everything else is HTML.
define('IS_API', basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'api');

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Error: see php-error.log\n");
        exit(1);
    }
    fail(500, 'Server error. Please try again.');
});

require __DIR__ . '/db.php';
require __DIR__ . '/security.php';
require __DIR__ . '/attendance.php';

if (PHP_SAPI !== 'cli') {
    send_security_headers();
}

/** Escape text for HTML. */
function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Stop with an error, as JSON for the API and as a small page otherwise. */
function fail(int $status, string $message): never
{
    if (IS_API) {
        json_out(['success' => false, 'message' => $message], $status);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    page_top('Error');
    echo '<h1>Something is not right</h1><p class="subtitle">' . e($message) . '</p>';
    page_bottom();
    exit;
}

/** Shared frame of the small pages: login, setup, account, errors. */
function page_top(string $title): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . e($title) . ' - SmartAttendance</title>'
        . '<link rel="icon" href="assets/favicon.ico"><link rel="stylesheet" href="assets/boxicons.css"><link rel="stylesheet" href="assets/style.css">'
        . '</head><body class="auth-page"><main class="glass-card auth-card">'
        . '<div class="auth-logo"><i class="bx bx-qr-scan"></i> SmartAttendance</div>';
}

function page_bottom(): void
{
    echo '</main></body></html>';
}

/** The decoded JSON body of a POST request. */
function json_body(int $maxBytes = 10_000): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        fail(405, 'Use POST for this request.');
    }
    // Browsers cannot send this content type across sites without CORS permission, which we never give.
    if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        fail(415, 'Send JSON.');
    }
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (strlen($raw) > $maxBytes) {
        fail(413, 'That is too much data.');
    }
    $data = json_decode($raw, true, 8);
    if (!is_array($data)) {
        fail(400, 'Invalid request.');
    }
    return $data;
}

/** A trimmed string field; anything that is not text counts as empty. */
function text_field(array $data, string $key): string
{
    $value = $data[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}
