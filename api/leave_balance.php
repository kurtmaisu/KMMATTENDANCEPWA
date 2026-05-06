<?php
/* =====================================================
 * leave_balance.php — staff balance summary
 * GET ?staff_id=...&year=YYYY (year optional, default current)
 * ===================================================== */
require_once __DIR__ . '/leave_helpers.php';
cors();

$staff_id = trim($_GET['staff_id'] ?? '');
$year     = (int) ($_GET['year'] ?? date('Y'));
if ($staff_id === '') json_out(['ok' => false, 'message' => 'staff_id required'], 400);

$staff = get_staff($staff_id);
if (!$staff) json_out(['ok' => false, 'message' => 'Staff not found'], 404);

json_out(['ok' => true, 'balance' => get_leave_balance($staff_id, $year)]);
