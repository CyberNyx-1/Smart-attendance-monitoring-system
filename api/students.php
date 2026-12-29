<?php
// Add, delete and import students.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$data = json_body(1_000_000);

switch ($data['action'] ?? '') {
    case 'add':
        [$student, $problem] = clean_student(
            text_field($data, 'student_id'),
            text_field($data, 'computer_number'),
            text_field($data, 'name')
        );
        if ($problem) {
            fail(400, $problem);
        }
        if (!add_student($student)) {
            fail(409, 'That student ID or computer number is already in the list.');
        }
        json_out(['success' => true, 'message' => $student[2] . ' was added.']);

    case 'delete':
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || query('DELETE FROM students WHERE id = ?', [$id])->rowCount() === 0) {
            fail(404, 'Student not found.');
        }
        json_out(['success' => true, 'message' => 'Student deleted.']);

    case 'import':
        // CSV columns: student ID, computer number, name. A header row is skipped.
        $lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', text_field($data, 'csv')));
        if (count($lines) > 5001) {
            fail(413, 'Import at most 5000 students at a time.');
        }
        $separator = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $added = $duplicates = 0;
        $problems = [];
        db()->beginTransaction();
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = str_getcsv($line, $separator, '"', '');
            if ($i === 0 && !preg_match('/\d{10}/', $line)) {
                continue;
            }
            [$student, $problem] = clean_student((string) ($cells[0] ?? ''), (string) ($cells[1] ?? ''), (string) ($cells[2] ?? ''));
            if ($problem) {
                $problems[] = 'Line ' . ($i + 1) . ': ' . $problem;
            } elseif (add_student($student)) {
                $added++;
            } else {
                $duplicates++;
            }
        }
        db()->commit();
        json_out([
            'success' => $added > 0 || !$problems,
            'message' => "$added added, $duplicates already in the list, " . count($problems) . ' with problems.',
            'problems' => array_slice($problems, 0, 10),
        ]);

    default:
        fail(400, 'Unknown action.');
}
