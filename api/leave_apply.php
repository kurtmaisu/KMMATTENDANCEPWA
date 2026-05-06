<?php
/* =====================================================
 * leave_apply.php — staff submits a leave request
 * Accepts multipart/form-data (so the MC file can be uploaded for SICK)
 * Required fields: staff_id, leave_type, start_date, end_date, day_type
 * Optional: reason, mc (file)
 * ===================================================== */
require_once __DIR__ . '/leave_helpers.php';
cors();

$staff_id   = trim($_POST['staff_id']   ?? '');
$leave_type = strtoupper(trim($_POST['leave_type'] ?? ''));
$start_date = trim($_POST['start_date'] ?? '');
$end_date   = trim($_POST['end_date']   ?? '');
$day_type   = strtoupper(trim($_POST['day_type'] ?? 'FULL'));
$reason     = trim($_POST['reason']     ?? '');

$valid_types = ['ANNUAL', 'EMERGENCY', 'SICK', 'HOSPITALISATION'];
if (!in_array($leave_type, $valid_types, true)) {
    json_out(['ok' => false, 'message' => 'Invalid leave type'], 400);
}
if (!in_array($day_type, ['FULL','AM','PM'], true)) $day_type = 'FULL';

$staff = get_staff($staff_id);
if (!$staff || $staff['status'] !== 'active') {
    json_out(['ok' => false, 'message' => 'Unknown or inactive staff'], 400);
}

if (!$start_date || !$end_date || strtotime($start_date) === false || strtotime($end_date) === false) {
    json_out(['ok' => false, 'message' => 'Please provide valid start & end dates'], 400);
}
if (strtotime($end_date) < strtotime($start_date)) {
    json_out(['ok' => false, 'message' => 'End date cannot be before start date'], 400);
}
if (($day_type === 'AM' || $day_type === 'PM') && $start_date !== $end_date) {
    json_out(['ok' => false, 'message' => 'Half-day leave must be a single day'], 400);
}

$days = compute_leave_days($start_date, $end_date, $day_type);
if ($days <= 0) {
    json_out(['ok' => false, 'message' => 'Invalid leave duration'], 400);
}

/* Sick leave => MC file always required (per setup) */
$mc_filename = null;
if ($leave_type === 'SICK') {
    try {
        $mc_filename = save_mc_upload('mc', $staff_id);
    } catch (Throwable $e) {
        json_out(['ok' => false, 'message' => $e->getMessage()], 400);
    }
    if (!$mc_filename) {
        json_out(['ok' => false, 'message' => 'Medical Certificate is required for sick leave'], 400);
    }
}

/* Balance check (block if not enough; admin can still grant manually later) */
$year = (int) date('Y', strtotime($start_date));
$bal  = get_leave_balance($staff_id, $year);
if (in_array($leave_type, ['ANNUAL','EMERGENCY'], true) && $days > $bal['annual_left']) {
    json_out(['ok' => false,
              'message' => "Insufficient annual leave balance ({$bal['annual_left']} days left)"], 400);
}
if ($leave_type === 'SICK' && $days > $bal['sick_left']) {
    json_out(['ok' => false,
              'message' => "Insufficient sick leave balance ({$bal['sick_left']} days left)"], 400);
}
if ($leave_type === 'HOSPITALISATION' && $days > $bal['hosp_left']) {
    json_out(['ok' => false,
              'message' => "Insufficient hospitalisation leave balance ({$bal['hosp_left']} days left)"], 400);
}

try {
    $sql = 'INSERT INTO leave_requests
            (staff_id, leave_type, start_date, end_date, day_type, days_count,
             reason, mc_file, status, supervisor_id)
            VALUES (?,?,?,?,?,?,?,?,"PENDING",?)';
    $st = db()->prepare($sql);
    $st->execute([
        $staff_id, $leave_type, $start_date, $end_date, $day_type, $days,
        $reason, $mc_filename, $staff['supervisor_id']
    ]);
    $newId = (int) db()->lastInsertId();
} catch (Throwable $e) {
    json_out(['ok' => false, 'message' => 'DB error: ' . $e->getMessage()], 500);
}

json_out([
    'ok' => true,
    'message' => 'Leave request submitted ('.$days.' day'.($days==1?'':'s').'). Pending approval.',
    'id' => $newId,
    'days_count' => $days,
    'has_supervisor' => !empty($staff['supervisor_id']),
]);
