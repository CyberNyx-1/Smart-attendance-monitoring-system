<?php
// Students with their attendance on ?date= (default: today).
require __DIR__ . '/../src/bootstrap.php';
require_admin();

$date = requested_date();
json_out(['success' => true, 'date' => $date, 'today' => date('Y-m-d'), 'students' => students_on($date)]);
