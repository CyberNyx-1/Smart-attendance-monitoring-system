<?php
// Clears today's attendance.
require __DIR__ . '/../src/bootstrap.php';
require_admin();
json_body();

$removed = query('DELETE FROM attendance WHERE date_marked = ?', [date('Y-m-d')])->rowCount();
json_out(['success' => true, 'message' => "Attendance reset for today ($removed removed)."]);
