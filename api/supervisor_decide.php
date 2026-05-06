<?php
require_once __DIR__ . '/_sup_check.php';
cors();

$in = json_in();
$staff_id = trim($in['staff_id'] ?? '');
$pin      = trim($in['pin']      ?? '');
$leave_id = (int)  ($in['leave_id'] ?? 0);
$action   = strtolower(trim($in['action'] ?? ''));   // approve|reject
$remarks  = trim($in['remarks'] ?? '');

if (!in_array($action, ['approve', 'reject'], true)) {
    json_out(['ok' => false, 'message' => 'Invalid action'], 400);
}

$me = sup_check_pin($staff_id, $pin);

// Verify the request belongs to this supervisor and is still pending
$st = db()->prepare(
    'SELECT * FROM leave_requests
     WHERE id = ? AND supervisor_id = ? AND status = "PENDING"');
$st->execute([$leave_id, $me['staff_id']]);
$req = $st->fetch();
if (!$req) {
    json_out(['ok' => false, 'message' => 'Request not found, already decided, or not assigned to you.'], 404);
}

$newStatus = $action === 'approve' ? 'APPROVED' : 'REJECTED';
$up = db()->prepare(
    'UPDATE leave_requests
        SET status = ?, decided_by = ?, supervisor_remarks = ?, decided_at = NOW()
      WHERE id = ?');
$up->execute([$newStatus, $me['staff_id'], $remarks, $leave_id]);

json_out([
    'ok' => true,
    'message' => 'Request #' . $leave_id . ' marked as ' . $newStatus . '.',
    'status' => $newStatus,
]);
