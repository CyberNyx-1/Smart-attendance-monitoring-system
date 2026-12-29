<?php
// Attendance as a CSV file for Excel: one day (?date=) or the whole semester (?semester=1).
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$semester = isset($_GET['semester']) ? semester_report() : null;
$date = $semester ? "semester-{$semester['start']}" : requested_date();
header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"attendance-$date.csv\"");

// Excel runs cells that start with these characters as formulas; a leading ' stops that.
$safe = fn (string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) ? "'$cell" : $cell;

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
if ($semester) {
    $days = $semester['days'];
    fputcsv($out, ['Computer No.', 'Name', 'Attended', 'Missed', 'Class days', 'Rate', ...$days], ',', '"', '');
    foreach ($semester['students'] as $s) {
        $attended = count($s['attended']);
        fputcsv($out, [
            $safe($s['computer_number']),
            $safe($s['name']),
            $attended,
            count($days) - $attended,
            count($days),
            $days ? number_format($attended / count($days) * 100, 1, '.', '') . '%' : '',
            ...array_map(fn (string $day): string => in_array($day, $s['attended'], true) ? 'Present' : 'Absent', $days),
        ], ',', '"', '');
    }
    exit;
}
fputcsv($out, ['Computer No.', 'Name', 'Status', 'Time'], ',', '"', '');
foreach (students_on($date) as $s) {
    fputcsv($out, [
        $safe($s['computer_number']),
        $safe($s['name']),
        $s['present'] ? 'Present' : 'Absent',
        $s['present'] ? date('H:i:s', intdiv($s['timestamp'], 1000)) : '',
    ], ',', '"', '');
}
