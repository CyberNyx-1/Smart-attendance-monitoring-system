<?php
// Lecturer marks a student present by hand.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$number = text_field(json_body(), 'computer_number');
if (!preg_match('/^\d{10}\z/', $number)) {
    fail(400, 'Computer number must be exactly 10 digits.');
}
$student = query('SELECT id, name FROM students WHERE computer_number = ?', [$number])->fetch();
if (!$student) {
    fail(404, 'No student has that computer number.');
}
if (!mark_present((int) $student['id'])) {
    fail(409, $student['name'] . ' is already marked present today.');
}
json_out(['success' => true, 'message' => $student['name'] . ' is present.']);
