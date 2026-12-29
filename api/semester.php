<?php
// Every student's attendance over the semester. POST {start: "YYYY-MM-DD"} changes its first day.
require __DIR__ . '/../src/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $start = text_field(json_body(), 'start');
    if (!is_date($start)) {
        fail(400, 'Invalid date.');
    }
    set_setting('semester_start', $start);
}
json_out(['success' => true] + semester_report());
