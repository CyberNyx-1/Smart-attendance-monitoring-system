<?php
// Students check in here, from checkin.php (with a ticket) or the Android app (with the QR token).
// This is the only endpoint that works without signing in.
require __DIR__ . '/../src/bootstrap.php';

// Generous, because a whole class can share one address behind a router.
rate_limit('checkin', client_ip(), 60, 60);

$data = json_body();
$ticket = text_field($data, 'ticket');
$allowed = $ticket !== '' ? is_valid_ticket($ticket) : is_valid_qr_token(text_field($data, 'token'));
if (!$allowed) {
    fail(403, 'This QR code has expired. Please scan the new QR code from the projector.');
}

$number = text_field($data, 'computer_number');
if (!preg_match('/^\d{10}\z/', $number)) {
    fail(400, 'Computer number must be exactly 10 digits.');
}
$student = query('SELECT id, name FROM students WHERE computer_number = ?', [$number])->fetch();
if (!$student) {
    fail(404, 'Computer number not found. Please enter your correct computer number.');
}
if (!mark_present((int) $student['id'])) {
    fail(409, 'This computer number is already marked present today.');
}
json_out(['success' => true, 'message' => 'Welcome, ' . $student['name'] . '! You are now marked as present.']);
