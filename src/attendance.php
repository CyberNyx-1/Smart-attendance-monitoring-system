<?php
declare(strict_types=1);

const SEMESTER_MONTHS = 5;

/** Returns false when the student was already marked today. */
function mark_present(int $studentId): bool
{
    try {
        query(
            'INSERT INTO attendance (student_id, scan_timestamp, date_marked) VALUES (?, ?, ?)',
            [$studentId, (int) round(microtime(true) * 1000), date('Y-m-d')]
        );
        return true;
    } catch (PDOException $e) {
        if (is_duplicate($e)) {
            return false;
        }
        throw $e;
    }
}

/** All students with their check-in time on a day (null when absent), ordered by name. */
function students_on(string $date): array
{
    $rows = query(
        'SELECT s.id, s.computer_number, s.name, a.scan_timestamp
         FROM students s LEFT JOIN attendance a ON a.student_id = s.id AND a.date_marked = ?
         ORDER BY s.name, s.computer_number',
        [$date]
    )->fetchAll();
    return array_map(fn (array $row): array => [
        'id' => (int) $row['id'],
        'computer_number' => $row['computer_number'],
        'name' => $row['name'],
        'present' => $row['scan_timestamp'] !== null,
        'timestamp' => $row['scan_timestamp'] === null ? null : (int) $row['scan_timestamp'],
    ], $rows);
}

/** The ?date= parameter, or today. */
function requested_date(): string
{
    $date = $_GET['date'] ?? date('Y-m-d');
    if (!is_string($date) || !is_date($date)) {
        fail(400, 'Invalid date.');
    }
    return $date;
}

function is_date(string $date): bool
{
    return preg_match('/^[12]\d{3}-\d\d-\d\d\z/', $date)
        && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
}

/** First and last day of the semester. Until the lecturer sets a start, it is the first day with a check-in. */
function semester(): array
{
    $start = query("SELECT value FROM settings WHERE name = 'semester_start'")->fetchColumn()
        ?: query('SELECT MIN(date_marked) FROM attendance')->fetchColumn()
        ?: date('Y-m-d');
    $first = new DateTimeImmutable($start);
    $month = $first->modify('first day of this month')->modify('+' . SEMESTER_MONTHS . ' months');
    $day = min((int) $first->format('j'), (int) $month->format('t')); // 30 September + 5 months is 28 February
    $end = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day)->modify('-1 day');
    return ['start' => $start, 'end' => $end->format('Y-m-d')];
}

/** The semester, its class days (days on which anyone checked in) and the days each student attended. */
function semester_report(): array
{
    $semester = semester();
    $attended = $days = [];
    $rows = query(
        'SELECT student_id, date_marked FROM attendance WHERE date_marked BETWEEN ? AND ? ORDER BY date_marked',
        [$semester['start'], $semester['end']]
    );
    foreach ($rows as $row) {
        $attended[$row['student_id']][] = $row['date_marked'];
        $days[$row['date_marked']] = true;
    }
    $students = query('SELECT id, computer_number, name FROM students ORDER BY name, computer_number')->fetchAll();
    return $semester + [
        'days' => array_keys($days),
        'students' => array_map(fn (array $s): array => [
            'computer_number' => $s['computer_number'],
            'name' => $s['name'],
            'attended' => $attended[$s['id']] ?? [],
        ], $students),
    ];
}

/** Returns [cleaned student, null] or [null, problem]. */
function clean_student(string $computerNumber, string $name): array
{
    $computerNumber = trim($computerNumber);
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? ''); // null when the text is not valid UTF-8
    if (!preg_match('/^\d{10}\z/', $computerNumber)) {
        return [null, 'Computer number must be exactly 10 digits.'];
    }
    if (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .,'’()-]{0,99}\z/u", $name)) {
        return [null, 'Name must be 1-100 letters, spaces, or . , \' ( ) -'];
    }
    return [[$computerNumber, $name], null];
}

/** Finds the columns of a CSV file by their headings. Returns null when the headings are not clear. */
function csv_columns(array $headings): ?array
{
    $columns = ['number' => null, 'names' => []];
    foreach ($headings as $i => $heading) {
        $heading = preg_replace('/[^a-z]/', '', strtolower((string) $heading));
        if (preg_match('/^comp(uter)?(no|num|number)?$/', $heading)) {
            $columns['number'] ??= $i;
        } elseif (preg_match('/^((sur|last|family|first|middle|other|given|full|student)?names?|forenames?)$/', $heading)) {
            $columns['names'][] = $i;
        }
    }
    return $columns['number'] === null || !$columns['names'] ? null : $columns;
}

/**
 * Returns [computer number, name] from one CSV row. Without clear headings, the last 10-digit cell is the
 * computer number and the cells after it are the name. Several name columns are joined in file order.
 */
function csv_student(array $cells, ?array $columns): array
{
    $cells = array_map(fn ($cell): string => trim((string) $cell), $cells);
    if ($columns === null) {
        $number = array_key_last(preg_grep('/^\d{10}\z/', $cells)) ?? 0;
        return [$cells[$number] ?? '', implode(' ', array_slice($cells, $number + 1))];
    }
    $names = array_map(fn (int $i): string => $cells[$i] ?? '', $columns['names']);
    return [$cells[$columns['number']] ?? '', implode(' ', $names)];
}

/** Returns false when the computer number is already used. */
function add_student(array $student): bool
{
    try {
        query('INSERT INTO students (computer_number, name) VALUES (?, ?)', $student);
        return true;
    } catch (PDOException $e) {
        if (is_duplicate($e)) {
            return false;
        }
        throw $e;
    }
}

function add_demo_students(): void
{
    $first = ['James', 'Mary', 'John', 'Patricia', 'Robert', 'Jennifer', 'Michael', 'Linda', 'William', 'Elizabeth', 'David', 'Barbara', 'Oliver', 'Emma', 'Noah', 'Olivia', 'Liam', 'Ava'];
    $last = ['Smith', 'Johnson', 'Williams', 'Brown', 'Jones', 'Garcia', 'Miller', 'Davis', 'Martinez', 'Lopez', 'Wilson', 'Anderson', 'Taylor', 'Moore', 'Jackson', 'Martin'];
    db()->beginTransaction();
    for ($i = 1; $i <= 137; $i++) {
        add_student([sprintf('2023%06d', $i), $first[array_rand($first)] . ' ' . $last[array_rand($last)]]);
    }
    db()->commit();
}
