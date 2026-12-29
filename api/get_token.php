<?php
// The token for the QR code on screen, and how long it stays there.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$now = time();
json_out([
    'success' => true,
    'token' => qr_token(intdiv($now, QR_LIFETIME)),
    'seconds_left' => QR_LIFETIME - $now % QR_LIFETIME,
    'lifetime' => QR_LIFETIME,
]);
