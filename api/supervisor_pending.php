<?php
/* =====================================================
 * supervisor_pending.php — list team leave records for the
 * logged-in supervisor (used by the staff PWA approval screen).
 *
 * POST JSON: { staff_id, pin, view? }
 *   view = "pending"  (default) — PENDING requests, approve/reject targets
 *        = "upcoming"           — APPROVED requests still active (end_date >= today)
 *        = "history"            — APPROVED / REJECTED / CANCELLED, latest 50
 * ===================================================== */
require_once __DIR__ . '/_sup_check.php';
cors();

$in       = json_in();
$staff_id = trim($in['staff_id'] ?? '');
$pin      = trim($in['pin']      ?? '');
$view     = strtolower(trim($in['view'] ?? 'pending'));

$me = sup_check_pin($staff_id, $pin);

switch ($view) {
    case 'upcoming':
        $sql = "
          SELECT lr.*, s.full_name, s.position, s.department
          FROM leave_requests lr
          LEFT JOIN staff s ON s.staff_id = lr.staff_id
          WHERE lr.supervisor_id = ?
            AND lr.status = 'APPROVED'
            AND lr.end_date >= CURDATE()
          ORDER BY lr.start_date ASC";
        break;
    case 'history':
        $sql = "
          SELECT lr.*, s.full_name, s.position, s.department
          FROM leave_requests lr
          LEFT JOIN staff s ON s.staff_id = lr.staff_id
          WHERE lr.supervisor_id = ?
            AND lr.status IN ('APPROVED','REJECTED','CANCELLED')
          ORDER BY COALESCE(lr.decided_at, lr.created_at) DESC
          LIMIT 50";
        break;
    case 'pending':
    default:
        $view = 'pending';
        $sql = "
          SELECT lr.*, s.full_name, s.position, s.department
          FROM leave_requests lr
          LEFT JOIN staff s ON s.staff_id = lr.staff_id
          WHERE lr.supervisor_id = ? AND lr.status = 'PENDING'
          ORDER BY lr.created_at ASC";
        break;
}

$st = db()->prepare($sql);
$st->execute([$me['staff_id']]);
$rows = $st->fetchAll();

foreach ($rows as &$r) {
    if (!empty($r['mc_file'])) {
        $r['mc_url'] = '../uploads/mc/' . rawurlencode($r['mc_file']);
    }
}

/* Always include a fresh pending count so the PWA can update its badge */
$cnt = db()->prepare(
  "SELECT COUNT(*) FROM leave_requests
   WHERE supervisor_id = ? AND status = 'PENDING'");
$cnt->execute([$me['staff_id']]);
$pending_count = (int)$cnt->fetchColumn();

json_out([
    'ok'            => true,
    'view'          => $view,
    'items'         => $rows,
    'count'         => count($rows),
    'pending_count' => $pending_count,
    /* keep "pending" key for backward compat with the previous PWA build */
    'pending'       => $view === 'pending' ? $rows : [],
]);
