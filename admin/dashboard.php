<?php
$page = 'dashboard';
$title = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$today = date('Y-m-d');

/* ----- Today's stats ----- */
$pdo = db();

// Total active staff
$totalStaff = (int)$pdo->query('SELECT COUNT(*) FROM staff WHERE status="active"')->fetchColumn();

// Latest event of today per staff (subquery)
$sql = "
SELECT a.*
FROM attendance a
INNER JOIN (
  SELECT staff_id, MAX(clock_time) AS latest
  FROM attendance
  WHERE DATE(clock_time) = ?
  GROUP BY staff_id
) x ON x.staff_id = a.staff_id AND x.latest = a.clock_time
";
$st = $pdo->prepare($sql);
$st->execute([$today]);
$latestEvents = $st->fetchAll();

$inOffice = $outsideOffice = $clockedOut = $late = 0;
foreach ($latestEvents as $e) {
    if ($e['clock_type'] === 'IN') {
        if ($e['inside_office'])  $inOffice++;
        else                       $outsideOffice++;
    } else {
        $clockedOut++;
    }
    if ($e['is_late']) $late++;
}
$noClockYet = max(0, $totalStaff - count($latestEvents));

/* ----- Recent records ----- */
$recent = $pdo->prepare("
  SELECT a.*, s.full_name
  FROM attendance a
  LEFT JOIN staff s ON s.staff_id = a.staff_id
  WHERE DATE(a.clock_time) = ?
  ORDER BY a.clock_time DESC
  LIMIT 15
");
$recent->execute([$today]);
$recent = $recent->fetchAll();

/* ----- Leave summary ----- */
$pendingLeaves = (int) $pdo->query(
  "SELECT COUNT(*) FROM leave_requests WHERE status='PENDING'")->fetchColumn();

$st = $pdo->prepare(
  "SELECT COUNT(DISTINCT staff_id) FROM leave_requests
   WHERE status='APPROVED' AND ? BETWEEN start_date AND end_date");
$st->execute([$today]);
$onLeaveToday = (int) $st->fetchColumn();

$st = $pdo->prepare(
  "SELECT lr.*, s.full_name
   FROM leave_requests lr LEFT JOIN staff s ON s.staff_id = lr.staff_id
   WHERE lr.status='APPROVED' AND ? BETWEEN lr.start_date AND lr.end_date
   ORDER BY lr.staff_id");
$st->execute([$today]);
$onLeaveList = $st->fetchAll();
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#0d6efd">
      <div class="num text-primary"><?= $totalStaff ?></div>
      <div class="lbl">Total Active Staff</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#198754">
      <div class="num text-success"><?= $inOffice ?></div>
      <div class="lbl">In Office Now</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#ffc107">
      <div class="num text-warning"><?= $outsideOffice ?></div>
      <div class="lbl">Outside Office</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#dc3545">
      <div class="num text-danger"><?= $late ?></div>
      <div class="lbl">Late Today</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#6c757d">
      <div class="num text-secondary"><?= $clockedOut ?></div>
      <div class="lbl">Clocked Out</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#0dcaf0">
      <div class="num" style="color:#0dcaf0"><?= $noClockYet ?></div>
      <div class="lbl">Not Clocked In Yet</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <a href="leave.php" class="text-decoration-none">
      <div class="stat-card" style="border-left-color:#fd7e14">
        <div class="num" style="color:#fd7e14"><?= $pendingLeaves ?></div>
        <div class="lbl">Pending Leave Requests</div>
      </div>
    </a>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#6610f2">
      <div class="num" style="color:#6610f2"><?= $onLeaveToday ?></div>
      <div class="lbl">On Leave Today</div>
    </div>
  </div>
</div>

<?php if ($onLeaveList): ?>
<div class="card shadow-sm mb-3">
  <div class="card-header bg-white">
    <strong><i class="bi bi-airplane"></i> On Leave Today</strong>
  </div>
  <ul class="list-group list-group-flush">
    <?php foreach ($onLeaveList as $l): ?>
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <div>
          <strong><?= h($l['full_name'] ?? $l['staff_id']) ?></strong>
          <small class="text-muted">· <?= h($l['staff_id']) ?></small>
        </div>
        <div>
          <span class="badge bg-primary"><?= h($l['leave_type']) ?></span>
          <small class="text-muted ms-2"><?= h($l['start_date']) ?>
            <?php if ($l['start_date'] !== $l['end_date']): ?> → <?= h($l['end_date']) ?><?php endif; ?>
          </small>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <strong><i class="bi bi-clock-history"></i> Recent Activity (Today)</strong>
    <a href="attendance.php" class="btn btn-sm btn-outline-primary">View all</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Time</th><th>Staff</th><th>Type</th><th>Location</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$recent): ?>
        <tr><td colspan="5" class="text-center text-muted py-4">No activity yet today.</td></tr>
      <?php else: foreach ($recent as $r): ?>
        <tr>
          <td><?= h(date('H:i:s', strtotime($r['clock_time']))) ?></td>
          <td>
            <strong><?= h($r['full_name'] ?? $r['staff_id']) ?></strong>
            <small class="text-muted d-block">ID: <?= h($r['staff_id']) ?></small>
          </td>
          <td>
            <?php if ($r['clock_type']==='IN'): ?>
              <span class="badge bg-success">IN</span>
            <?php else: ?>
              <span class="badge bg-secondary">OUT</span>
            <?php endif; ?>
          </td>
          <td><small><?= h($r['location_label']) ?></small></td>
          <td>
            <?php if ($r['inside_office']): ?>
              <span class="badge bg-primary">In Office</span>
            <?php elseif (!is_null($r['latitude'])): ?>
              <span class="badge bg-warning text-dark">Outside</span>
            <?php else: ?>
              <span class="badge bg-dark">No GPS</span>
            <?php endif; ?>
            <?php if ($r['is_late']): ?>
              <span class="badge bg-danger">Late</span>
            <?php endif; ?>
            <?php if ($r['synced_offline']): ?>
              <span class="badge bg-info text-dark" title="Captured offline, synced later">Synced</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
