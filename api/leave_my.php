<?php
/* =====================================================
 * leave_my.php — staff's own leave applications
 * GET ?staff_id=...
 * ===================================================== */
require_once __DIR__ . '/leave_helpers.php';
cors();

$staff_id = trim($_GET['staff_id'] ?? '');
if ($staff_id === '') json_out(['ok' => false, 'message' => 'staff_id required'], 400);

$st = db()->prepare(
  'SELECT lr.*, s.full_name AS supervisor_name
   FROM leave_requests lr
   LEFT JOIN staff s ON s.staff_id = lr.supervisor_id
   WHERE lr.staff_id = ?
   ORDER BY lr.created_at DESC
   LIMIT 100');
$st->execute([$staff_id]);
$rows = $st->fetchAll();

// Don't expose absolute paths; just MC filename
foreach ($rows as &$r) {
    if (!empty($r['mc_file'])) {
        $r['mc_url'] = '../uploads/mc/' . rawurlencode($r['mc_file']);
    }
}
json_out(['ok' => true, 'leaves' => $rows]);
