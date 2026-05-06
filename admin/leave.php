<?php
$page  = 'leave';
$title = 'Leave Requests';
require_once __DIR__ . '/includes/auth.php';
require_admin();

$pdo = db();
$msg = $err = '';

/* ----- Decision handler (admin override) ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $err = 'Invalid form token.';
    } else {
        $id      = (int)($_POST['id'] ?? 0);
        $action  = $_POST['action'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');

        $st = $pdo->prepare('SELECT * FROM leave_requests WHERE id = ?');
        $st->execute([$id]);
        $req = $st->fetch();
        if (!$req) {
            $err = 'Request not found.';
        } else {
            if ($action === 'approve' || $action === 'reject') {
                $newStatus = $action === 'approve' ? 'APPROVED' : 'REJECTED';
                $up = $pdo->prepare(
                  'UPDATE leave_requests
                      SET status = ?, decided_by = "ADMIN", supervisor_remarks = ?, decided_at = NOW()
                    WHERE id = ?');
                $up->execute([$newStatus, $remarks, $id]);
                $msg = 'Request #' . $id . ' marked as ' . $newStatus . ' (admin override).';
            }
            elseif ($action === 'cancel') {
                $up = $pdo->prepare('UPDATE leave_requests SET status = "CANCELLED", decided_by="ADMIN", decided_at=NOW() WHERE id = ?');
                $up->execute([$id]);
                $msg = 'Request #' . $id . ' cancelled.';
            }
            elseif ($action === 'reopen') {
                $up = $pdo->prepare('UPDATE leave_requests
                                     SET status="PENDING", decided_by=NULL, supervisor_remarks=NULL, decided_at=NULL
                                     WHERE id = ?');
                $up->execute([$id]);
                $msg = 'Request #' . $id . ' reopened (set to PENDING).';
            }
        }
    }
}

/* ----- Filters ----- */
$status = $_GET['status'] ?? '';
$type   = $_GET['type']   ?? '';
$staff  = trim($_GET['staff'] ?? '');
$from   = $_GET['from']   ?? date('Y-01-01');
$to     = $_GET['to']     ?? date('Y-12-31');

$where  = ['(lr.start_date BETWEEN ? AND ? OR lr.end_date BETWEEN ? AND ?)'];
$params = [$from, $to, $from, $to];

if (in_array($status, ['PENDING','APPROVED','REJECTED','CANCELLED'], true)) {
    $where[] = 'lr.status = ?'; $params[] = $status;
}
if (in_array($type, ['ANNUAL','EMERGENCY','SICK','HOSPITALISATION'], true)) {
    $where[] = 'lr.leave_type = ?'; $params[] = $type;
}
if ($staff !== '') {
    $where[] = '(lr.staff_id LIKE ? OR s.full_name LIKE ?)';
    $params[] = "%$staff%"; $params[] = "%$staff%";
}

$sql = "
  SELECT lr.*, s.full_name, s.position, s.department,
         sup.full_name AS supervisor_name
  FROM leave_requests lr
  LEFT JOIN staff s   ON s.staff_id   = lr.staff_id
  LEFT JOIN staff sup ON sup.staff_id = lr.supervisor_id
  WHERE " . implode(' AND ', $where) . "
  ORDER BY lr.created_at DESC
  LIMIT 500
";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

/* counts for the header */
$counts = $pdo->query("
  SELECT status, COUNT(*) AS n FROM leave_requests
  GROUP BY status")->fetchAll();
$cmap = ['PENDING'=>0,'APPROVED'=>0,'REJECTED'=>0,'CANCELLED'=>0];
foreach ($counts as $c) $cmap[$c['status']] = (int)$c['n'];

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success py-2"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= h($err) ?></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#ffc107">
      <div class="num text-warning"><?= $cmap['PENDING'] ?></div>
      <div class="lbl">Pending (all time)</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#198754">
      <div class="num text-success"><?= $cmap['APPROVED'] ?></div>
      <div class="lbl">Approved</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#dc3545">
      <div class="num text-danger"><?= $cmap['REJECTED'] ?></div>
      <div class="lbl">Rejected</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="stat-card" style="border-left-color:#6c757d">
      <div class="num text-secondary"><?= $cmap['CANCELLED'] ?></div>
      <div class="lbl">Cancelled</div>
    </div>
  </div>
</div>

<form method="get" class="card shadow-sm mb-3">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-2">
      <label class="form-label small mb-1">From</label>
      <input type="date" name="from" value="<?= h($from) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">To</label>
      <input type="date" name="to" value="<?= h($to) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Staff</label>
      <input name="staff" value="<?= h($staff) ?>" class="form-control form-control-sm">
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Type</label>
      <select name="type" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (['ANNUAL','EMERGENCY','SICK','HOSPITALISATION'] as $t): ?>
          <option value="<?= $t ?>" <?= $type===$t?'selected':'' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label small mb-1">Status</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">All</option>
        <?php foreach (['PENDING','APPROVED','REJECTED','CANCELLED'] as $s): ?>
          <option value="<?= $s ?>" <?= $status===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel"></i> Filter</button>
    </div>
  </div>
</form>

<div class="card shadow-sm">
  <div class="card-header bg-white">
    <strong><i class="bi bi-list-ul"></i> Leave Requests (<?= count($rows) ?>)</strong>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Submitted</th><th>Staff</th><th>Supervisor</th>
          <th>Type</th><th>Period</th><th>Days</th><th>Status</th>
          <th>MC</th><th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="9" class="text-center text-muted py-4">No records.</td></tr>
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
            <small class="text-muted"><?= h($r['staff_id']) ?> · <?= h($r['department']) ?></small>
          </td>
          <td>
            <?php if ($r['supervisor_name']): ?>
              <small><?= h($r['supervisor_name']) ?></small>
            <?php else: ?>
              <small class="text-muted">— none —</small>
            <?php endif; ?>
          </td>
          <td><span class="badge bg-primary"><?= h($r['leave_type']) ?></span></td>
          <td>
            <small><?= h($r['start_date']) ?>
            <?php if ($r['start_date'] !== $r['end_date']): ?> → <?= h($r['end_date']) ?><?php endif; ?>
            <?php if ($r['day_type']!=='FULL'): ?> <em>(<?= h($r['day_type']) ?>)</em><?php endif; ?>
            </small>
          </td>
          <td><?= (float)$r['days_count'] ?></td>
          <td>
            <span class="badge <?= $badgeCls ?>"><?= h($r['status']) ?></span>
            <?php if ($r['decided_by']): ?>
              <br><small class="text-muted">by <?= h($r['decided_by']) ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($mc): ?>
              <a href="<?= h($mc) ?>" target="_blank"><i class="bi bi-paperclip"></i></a>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td class="text-end">
            <button class="btn btn-sm btn-outline-secondary"
                    data-bs-toggle="modal" data-bs-target="#detailModal"
                    data-row='<?= h(json_encode($r)) ?>'
                    data-mc='<?= h((string)$mc) ?>'>
              <i class="bi bi-three-dots"></i>
            </button>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ===== Detail / decision modal ===== -->
<div class="modal fade" id="detailModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Request <span id="dt_id"></span></h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <dl class="row mb-3">
          <dt class="col-4">Staff</dt>            <dd class="col-8" id="dt_staff"></dd>
          <dt class="col-4">Supervisor</dt>       <dd class="col-8" id="dt_sup"></dd>
          <dt class="col-4">Type</dt>             <dd class="col-8" id="dt_type"></dd>
          <dt class="col-4">Period</dt>           <dd class="col-8" id="dt_period"></dd>
          <dt class="col-4">Day Type</dt>         <dd class="col-8" id="dt_day"></dd>
          <dt class="col-4">Days</dt>             <dd class="col-8" id="dt_days"></dd>
          <dt class="col-4">Status</dt>           <dd class="col-8" id="dt_status"></dd>
          <dt class="col-4">Reason</dt>           <dd class="col-8" id="dt_reason"></dd>
          <dt class="col-4">Supervisor remarks</dt><dd class="col-8" id="dt_remarks"></dd>
          <dt class="col-4">MC</dt>               <dd class="col-8" id="dt_mc">—</dd>
        </dl>

        <form method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="id" id="dt_idfield">
          <div class="mb-2">
            <label class="form-label small">Override remarks</label>
            <textarea name="remarks" rows="2" class="form-control"></textarea>
          </div>
          <div class="d-flex gap-2 justify-content-end flex-wrap">
            <button name="action" value="reopen"
                    class="btn btn-outline-info"
                    onclick="return confirm('Reopen as PENDING?');">
              <i class="bi bi-arrow-counterclockwise"></i> Reopen
            </button>
            <button name="action" value="cancel"
                    class="btn btn-outline-secondary"
                    onclick="return confirm('Mark as CANCELLED?');">
              <i class="bi bi-x"></i> Cancel
            </button>
            <button name="action" value="reject"
                    class="btn btn-outline-danger"
                    onclick="return confirm('Reject this request as ADMIN override?');">
              <i class="bi bi-x-circle"></i> Reject
            </button>
            <button name="action" value="approve"
                    class="btn btn-success"
                    onclick="return confirm('Approve this request as ADMIN override?');">
              <i class="bi bi-check2-circle"></i> Approve
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('detailModal').addEventListener('show.bs.modal', (e) => {
  const r  = JSON.parse(e.relatedTarget.getAttribute('data-row'));
  const mc = e.relatedTarget.getAttribute('data-mc');
  const t = (id, val) => document.getElementById(id).textContent = val;
  t('dt_id', '#' + r.id);
  document.getElementById('dt_idfield').value = r.id;
  t('dt_staff', (r.full_name || '') + ' (' + r.staff_id + ')');
  t('dt_sup',   r.supervisor_name || '— none —');
  t('dt_type',  r.leave_type);
  t('dt_period', r.start_date === r.end_date ? r.start_date : (r.start_date + ' → ' + r.end_date));
  t('dt_day',   r.day_type);
  t('dt_days',  r.days_count);
  t('dt_status', r.status + (r.decided_by ? ' (by ' + r.decided_by + ')' : ''));
  t('dt_reason',  r.reason  || '—');
  t('dt_remarks', r.supervisor_remarks || '—');
  document.getElementById('dt_mc').innerHTML = mc
    ? '<a href="' + mc + '" target="_blank">View MC</a>'
    : '—';
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
