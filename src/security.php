<?php
declare(strict_types=1);

const QR_LIFETIME = 15;        // seconds between new QR codes
const TICKET_LIFETIME = 180;   // seconds a student has to type their number after scanning
const SESSION_LIFETIME = 43200; // 12 hours

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
}

function send_security_headers(): void
{
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; "
        . "img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Cache-Control: no-store');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    // No Access-Control-Allow-Origin header on purpose: other websites may not read our responses.
}

// --- Who may see the admin side ---------------------------------------------------------------

function is_local_request(): bool
{
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
}

function require_admin_location(): void
{
    if (config('admin_local_only') !== '0' && !is_local_request()) {
        fail(403, 'The dashboard only opens on the computer that runs the server, at http://localhost. '
            . 'Students: please scan the QR code instead.');
    }
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dir = config('data_dir') . '/sessions';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    session_save_path($dir);
    session_name('attendance_session');
    session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => 1,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => is_https() ? 1 : 0,
        'gc_maxlifetime' => SESSION_LIFETIME,
        'gc_probability' => 1,
        'gc_divisor' => 100,
        'cache_limiter' => '',
    ]);
}

function has_users(): bool
{
    return (bool) query('SELECT 1 FROM users LIMIT 1')->fetchColumn();
}

/** The signed-in user, or null. Changing the password signs out every other session. */
function current_user(): ?array
{
    start_session();
    if (!isset($_SESSION['user_id']) || time() - $_SESSION['signed_in_at'] > SESSION_LIFETIME) {
        return null;
    }
    $user = query('SELECT id, username, password_hash FROM users WHERE id = ?', [$_SESSION['user_id']])->fetch();
    if (!$user || !hash_equals($_SESSION['password_mark'], hash('sha256', $user['password_hash']))) {
        return null;
    }
    return $user;
}

function sign_in(array $user): void
{
    start_session();
    session_regenerate_id(true);
    $_SESSION = [
        'user_id' => $user['id'],
        'signed_in_at' => time(),
        'password_mark' => hash('sha256', $user['password_hash']),
    ];
}

/** Guards every admin page and endpoint. Changes also need the CSRF token. */
function require_admin(): array
{
    require_admin_location();
    $user = current_user();
    if ($user === null) {
        if (IS_API) {
            fail(401, 'Please sign in again.');
        }
        header('Location: ' . (has_users() ? 'login.php' : 'setup.php'));
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        check_csrf();
    }
    return $user;
}

function csrf_token(): string
{
    start_session();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_input(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        fail(403, 'This page is out of date. Reload it and try again.');
    }
}

// --- Passwords --------------------------------------------------------------------------------

/** What is wrong with a new password, or null when it is fine. */
function password_problem(string $password): ?string
{
    if (strlen($password) < 10) {
        return 'Use a password of at least 10 characters.';
    }
    if (strlen($password) > 72) { // bcrypt ignores everything after 72 bytes
        return 'Use a password of at most 72 characters.';
    }
    return null;
}

function find_user(string $username, string $password): ?array
{
    $user = query('SELECT id, username, password_hash FROM users WHERE username = ?', [$username])->fetch();
    // Always verify something, so the response time does not reveal which usernames exist.
    $hash = $user['password_hash'] ?? '$2y$12$pRl8e7ZvjN1MkADoGBw8JOS17awKO2EAxkR2gUtTTkulcUwj731d2';
    $matches = password_verify($password, $hash);
    if (!$user || !$matches) {
        return null;
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $user['password_hash'] = set_password((int) $user['id'], $password);
    }
    return $user;
}

function set_password(int $userId, string $password): string
{
    $hash = password_hash($password, PASSWORD_DEFAULT);
    query('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $userId]);
    return $hash;
}

// --- Rate limiting ----------------------------------------------------------------------------

/** Counts this attempt and stops the request when there were too many in the current window. */
function rate_limit(string $action, string $who, int $max, int $seconds): void
{
    $now = time();
    $window = intdiv($now, $seconds);
    $bucket = hash('sha256', "$action|$who|$window");
    $update = is_sqlite(db())
        ? 'ON CONFLICT(bucket) DO UPDATE SET hits = hits + 1'
        : 'ON DUPLICATE KEY UPDATE hits = hits + 1';
    query("INSERT INTO rate_limits (bucket, hits, expires_at) VALUES (?, 1, ?) $update", [$bucket, ($window + 1) * $seconds]);
    $hits = (int) query('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket])->fetchColumn();
    if ($hits === 1) {
        query('DELETE FROM rate_limits WHERE expires_at < ?', [$now]);
    }
    if ($hits > $max) {
        $wait = ($window + 1) * $seconds - $now;
        header("Retry-After: $wait");
        fail(429, 'Too many attempts. Please wait ' . ($wait > 90 ? ceil($wait / 60) . ' minutes' : "$wait seconds") . ' and try again.');
    }
}

function client_ip(): string
{
    // Deliberately not X-Forwarded-For: anyone can fake that header.
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

// --- QR codes ---------------------------------------------------------------------------------

function sign(string $message): string
{
    static $key = null;
    $key ??= query("SELECT value FROM settings WHERE name = 'app_key'")->fetchColumn();
    return rtrim(strtr(base64_encode(substr(hash_hmac('sha256', $message, $key, true), 0, 18)), '+/', '-_'), '=');
}

/** The token shown in the QR code during a given 15-second slot. */
function qr_token(int $slot): string
{
    return sign("qr|$slot");
}

/** Accepts the code on screen and the one just before it, for scans during a refresh. */
function is_valid_qr_token(string $token): bool
{
    $slot = intdiv(time(), QR_LIFETIME);
    return hash_equals(qr_token($slot), $token) || hash_equals(qr_token($slot - 1), $token);
}

/** Lets the phone that scanned a valid code take its time typing. Useless on another device. */
function make_ticket(): string
{
    $expires = time() + TICKET_LIFETIME;
    return $expires . '.' . sign("ticket|$expires|" . client_ip());
}

function is_valid_ticket(string $ticket): bool
{
    [$expires, $signature] = explode('.', $ticket, 2) + ['', ''];
    return ctype_digit($expires) && (int) $expires >= time()
        && hash_equals(sign("ticket|$expires|" . client_ip()), $signature);
}
