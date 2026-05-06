<?php
$page = 'attendance';
$title = 'Attendance Records';
require_once __DIR__ . '/includes/auth.php';
require_admin();

$pdo = db();

// Filters
$from   = $_GET['from']   ?? date('Y-m-d');
$to     = $_GET['to']     ?? date('Y-m-d');
$staff  = trim($_GET['staff'] ?? '');
$status = $_GET['status'] ?? '';     // '', 'in_office', 'outside', 'no_gps', 'late'
$type   = $_GET['type']   ?? '';     // '', 'IN', 'OUT'

$where  = ['DATE(a.clock_time) BETWEEN ? AND ?'];
$params = [$from, $to];

if ($staff !== '') {
    $where[] = '(a.staff_id LIKE ? OR s.full_name LIKE ?)';
    $params[] = "%$staff%"; $params[] = "%$staff%";
}
if ($type === 'IN' || $type === 'OUT') {
    $where[] = 'a.clock_type = ?'; $params[] = $type;
}
if     ($status === 'in_office') $where[] = 'a.inside_office = 1';
elseif ($status === 'outside')   $where[] = '(a.inside_office = 0 AND a.latitude IS NOT NULL)';
elseif ($status === 'no_gps')    $where[] = 'a.latitude IS NULL';
elseif ($status === 'late')      $where[] = 'a.is_late = 1';

$sql = "
SELECT a.*, s.full_name, s.position, s.department
FROM attendance a
LEFT JOIN staff s ON s.staff_id = a.staff_id
WHERE " . implode(' AND ', $where) . "
ORDER BY a.clock_time DESC
";

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_'.$from.'_to_'.$to.'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date','Time','Staff ID','Full Name','Department','Position','Type',
                   'Inside Office','Late','Distance (m)','Latitude','Longitude',
                   'Location Label','Remarks','Synced Offline','Photo']);
    while ($r = $st->fetch()) {
        fputcsv($out, [
            date('Y-m-d', strtotime($r['clock_time'])),
            date('H:i:s', strtotime($r['clock_time'])),
            $r['staff_id'],
            $r['full_name'],
            $r['department'],
            $r['position'],
            $r['clock_type'],
            $r['inside_office'] ? 'YES' : 'NO',
            $r['is_late']       ? 'YES' : 'NO',
            $r['distance_m'],
            $r['latitude'],
            $r['longitude'],
            $r['location_label'],
            $r['remarks'],
            $r['synced_offline'] ? 'YES' : 'NO',
            $r['photo']
        ]);
    }
    fclose($out);
    exit;
}

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<form method="get" class="card shadow-sm mb-3">
  <div class="card-body">
    <div class="row g-2 align-items-end">
      <div class="col-md-2">
        <label class="form-label small mb-1">From</label>
        <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">To</label>
        <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Staff (ID or name)</label>
        <input name="staff" value="<?= h($staff) ?>" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Type</label>
        <select name="type" class="form-select form-select-sm">
          <option value="">All</option>
          <option value="IN"  <?= $type==='IN' ?'selected':''?>>Clock IN</option>
          <option value="OUT" <?= $type==='OUT'?'selected':''?>>Clock OUT</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">All</option>
          <option value="in_office" <?= $status==='in_office'?'selected':''?>>Inside office</option>
          <option value="outside"   <?= $status==='outside'  ?'selected':''?>>Outside office</option>
          <option value="no_gps"    <?= $status==='no_gps'   ?'selected':''?>>No GPS</option>
          <option value="late"      <?= $status==='late'     ?'selected':''?>>Late</option>
        </select>
      </div>
      <div class="col-md-2 d-grid gap-1">
        <button class="btn btn-primary btn-sm"><i class="bi bi-funnel"></i> Filter</button>
        <a class="btn btn-outline-success btn-sm"
           href="?<?= h(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>">
          <i class="bi bi-file-earmark-spreadsheet"></i> Export CSV
        </a>
      </div>
    </div>
  </div>
</form>

<div class="card shadow-sm">
  <div class="card-header bg-white d-flex justify-content-between align-items-center">
    <strong><i class="bi bi-list-ul"></i> Records (<?= count($rows) ?>)</strong>
    <small class="text-muted"><?= h($from) ?> &rarr; <?= h($to) ?></small>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Date / Time</th><th>Staff</th><th>Type</th>
          <th>Location</th><th>Distance</th><th>Status</th>
          <th>Remarks</th><th>Photo</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="text-center text-muted py-4">No records.</td></tr>
      <?php else: foreach ($rows as $r):
        $photoUrl = $r['photo']
          ? '../uploads/photos/' . rawurlencode($r['photo'])
          : null;
      ?>
        <tr>
          <td>
            <strong><?= h(date('Y-m-d', strtotime($r['clock_time']))) ?></strong><br>
            <small><?= h(date('H:i:s', strtotime($r['clock_time']))) ?></small>
          </td>
          <td>
            <?= h($r['full_name'] ?? '—') ?><br>
            <small class="text-muted"><?= h($r['staff_id']) ?> · <?= h($r['department']) ?></small>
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
            <?php if (!is_null($r['distance_m'])): ?>
              <small><?= (int)$r['distance_m'] ?> m</small>
            <?php else: ?>
              <small class="text-muted">—</small>
            <?php endif; ?>
          </td>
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
              <span class="badge bg-info text-dark">Offline</span>
            <?php endif; ?>
          </td>
          <td><small><?= h($r['remarks']) ?></small></td>
          <td>
            <?php if ($photoUrl): ?>
              <img src="<?= h($photoUrl) ?>" width="48" height="48"
                   style="object-fit:cover; cursor:pointer; border-radius:4px;"
                   data-bs-toggle="modal" data-bs-target="#photoModal"
                   data-src="<?= h($photoUrl) ?>"
                   data-staff="<?= h($r['full_name']) ?>"
                   data-time="<?= h($r['clock_time']) ?>">
            <?php else: ?>
              <small class="text-muted">—</small>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Photo modal -->
<div class="modal fade" id="photoModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title" id="phTitle">Photo</h6>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <img id="phImg" class="img-fluid rounded">
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('photoModal').addEventListener('show.bs.modal', (e) => {
  const t = e.relatedTarget;
  document.getElementById('phImg').src = t.getAttribute('data-src');
  document.getElementById('phTitle').textContent =
    (t.getAttribute('data-staff') || '') + ' — ' + (t.getAttribute('data-time') || '');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
