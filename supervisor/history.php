<?php
$page  = 'history';
$title = 'Team Leave History';
require_once __DIR__ . '/includes/auth.php';
require_sup();

$me  = sup_user();
$pdo = db();

$status = $_GET['status'] ?? '';
$from   = $_GET['from'] ?? date('Y-01-01');
$to     = $_GET['to']   ?? date('Y-12-31');

$where  = ['lr.supervisor_id = ?'];
$params = [$me['staff_id']];

$where[] = '(lr.start_date BETWEEN ? AND ? OR lr.end_date BETWEEN ? AND ?)';
$params[] = $from; $params[] = $to; $params[] = $from; $params[] = $to;

if (in_array($status, ['PENDING','APPROVED','REJECTED','CANCELLED'], true)) {
    $where[] = 'lr.status = ?'; $params[] = $status;
}

$sql = "
  SELECT lr.*, s.full_name, s.position
  FROM leave_requests lr
  LEFT JOIN staff s ON s.staff_id = lr.staff_id
  WHERE " . implode(' AND ', $where) . "
  ORDER BY lr.start_date DESC
";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<form method="get" class="card shadow-sm mb-3">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label small mb-1">From</label>
      <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">To</label>
      <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-md-3">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (['PENDING','APPROVED','REJECTED','CANCELLED'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <button class="btn btn-success btn-sm w-100"><i class="bi bi-funnel"></i> Filter</button>
    </div>
  </div>
</form>

<div class="card shadow-sm">
  <div class="card-header bg-white">
    <strong><i class="bi bi-list-ul"></i> Records (<?= count($rows) ?>)</strong>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Submitted</th><th>Staff</th><th>Type</th>
          <th>Period</th><th>Days</th><th>Status</th><th>MC</th><th>Remarks</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="text-center text-muted py-4">No records.</td></tr>
      <?php else: foreach ($rows as $r):
        $mc = $r['mc_file'] ? '../uploads/mc/' . rawurlencode($r['mc_file']) : null;
        $badgeCls = [
          'PENDING'   => 'bg-warning text-dark',
          'APPROVED'  => 'bg-success',
          'REJECTED'  => 'bg-danger',
          'CANCELLED' => 'bg-secondary',
        ][$r['status']] ?? 'bg-secondary';
      ?>
        <tr>
          <td><small><?= h(date('Y-m-d H:i', strtotime($r['created_at']))) ?></small></td>
          <td>
            <?= h($r['full_name']) ?><br>
            <small class="text-muted"><?= h($r['staff_id']) ?></small>
          </td>
          <td><span class="badge bg-primary"><?= h($r['leave_type']) ?></span></td>
          <td>
            <small><?= h($r['start_date']) ?>
            <?php if ($r['start_date'] !== $r['end_date']): ?> → <?= h($r['end_date']) ?><?php endif; ?>
            <?php if ($r['day_type']!=='FULL'): ?> <em>(<?= h($r['day_type']) ?>)</em><?php endif; ?>
            </small>
          </td>
          <td><?= (float)$r['days_count'] ?></td>
          <td><span class="badge <?= $badgeCls ?>"><?= h($r['status']) ?></span></td>
          <td>
            <?php if ($mc): ?>
              <a href="<?= h($mc) ?>" target="_blank"><i class="bi bi-paperclip"></i></a>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td>
            <?php if ($r['supervisor_remarks']): ?>
              <small><?= h($r['supervisor_remarks']) ?></small>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
