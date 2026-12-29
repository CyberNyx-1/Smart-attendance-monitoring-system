<?php
// Forgotten password:  php bin/reset-password.php USERNAME
// The new password is read from standard input, so it does not end up in the command history.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

$username = $argv[1] ?? '';
$id = query('SELECT id FROM users WHERE username = ?', [$username])->fetchColumn();
if (!$id) {
    $names = query('SELECT username FROM users')->fetchAll(PDO::FETCH_COLUMN);
    fwrite(STDERR, "Usage: php bin/reset-password.php USERNAME\nAccounts: " . (implode(', ', $names) ?: 'none yet') . "\n");
    exit(1);
}
fwrite(STDERR, "New password for $username: ");
$password = rtrim((string) fgets(STDIN), "\r\n");
if ($problem = password_problem($password)) {
    fwrite(STDERR, "$problem\n");
    exit(1);
}
set_password((int) $id, $password);
fwrite(STDERR, "Password changed.\n");
