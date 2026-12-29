<?php
declare(strict_types=1);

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
        'SELECT s.id, s.student_id, s.computer_number, s.name, a.scan_timestamp
         FROM students s LEFT JOIN attendance a ON a.student_id = s.id AND a.date_marked = ?
         ORDER BY s.name, s.student_id',
        [$date]
    )->fetchAll();
    return array_map(fn (array $row): array => [
        'id' => (int) $row['id'],
        'student_id' => $row['student_id'],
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
    $parsed = is_string($date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        fail(400, 'Invalid date.');
    }
    return $date;
}

/** Returns [cleaned student, null] or [null, problem]. */
function clean_student(string $studentId, string $computerNumber, string $name): array
{
    $studentId = strtoupper(trim($studentId));
    $computerNumber = trim($computerNumber);
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? ''); // null when the text is not valid UTF-8
    if (!preg_match('~^[A-Z0-9][A-Z0-9/_-]{0,19}\z~', $studentId)) {
        return [null, 'Student ID must be 1-20 letters, digits, "/", "_" or "-".'];
    }
    if (!preg_match('/^\d{10}\z/', $computerNumber)) {
        return [null, 'Computer number must be exactly 10 digits.'];
    }
    if (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .,'’()-]{0,99}\z/u", $name)) {
        return [null, 'Name must be 1-100 letters, spaces, or . , \' ( ) -'];
    }
    return [[$studentId, $computerNumber, $name], null];
}

/** Returns false when the student ID or computer number is already used. */
function add_student(array $student): bool
{
    try {
        query('INSERT INTO students (student_id, computer_number, name) VALUES (?, ?, ?)', $student);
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
        add_student([sprintf('STU%04d', $i), sprintf('2023%06d', $i), $first[array_rand($first)] . ' ' . $last[array_rand($last)]]);
    }
    db()->commit();
}
