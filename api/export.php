<?php
// Attendance on ?date= as a CSV file for Excel.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$date = requested_date();
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"attendance-$date.csv\"");

// Excel runs cells that start with these characters as formulas; a leading ' stops that.
$safe = fn (string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) ? "'$cell" : $cell;

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Student ID', 'Computer No.', 'Name', 'Status', 'Time'], ',', '"', '');
foreach (students_on($date) as $s) {
    fputcsv($out, [
        $safe($s['student_id']),
        $safe($s['computer_number']),
        $safe($s['name']),
        $s['present'] ? 'Present' : 'Absent',
        $s['present'] ? date('H:i:s', intdiv($s['timestamp'], 1000)) : '',
    ], ',', '"', '');
}
