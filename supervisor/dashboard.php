<?php
$page  = 'dashboard';
$title = 'Pending Approvals';
require_once __DIR__ . '/includes/auth.php';
require_sup();

$me  = sup_user();
$pdo = db();
$msg = $err = '';

/* ----- Decision handler ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sup_csrf_check($_POST['csrf'] ?? '')) {
        $err = 'Invalid form token. Please retry.';
    } else {
        $id      = (int)($_POST['id'] ?? 0);
        $action  = $_POST['action'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');

        // Verify the request belongs to this supervisor
        $st = $pdo->prepare(
          'SELECT * FROM leave_requests WHERE id = ? AND supervisor_id = ? AND status = "PENDING"');
        $st->execute([$id, $me['staff_id']]);
        $req = $st->fetch();
        if (!$req) {
            $err = 'Request not found, already decided, or not assigned to you.';
        } elseif ($action === 'approve' || $action === 'reject') {
            $newStatus = $action === 'approve' ? 'APPROVED' : 'REJECTED';
            $up = $pdo->prepare(
              'UPDATE leave_requests
                  SET status = ?, decided_by = ?, supervisor_remarks = ?, decided_at = NOW()
                WHERE id = ?');
            $up->execute([$newStatus, $me['staff_id'], $remarks, $id]);
            $msg = 'Request #' . $id . ' marked as ' . $newStatus . '.';
        }
    }
}

/* ----- Fetch pending requests ----- */
$st = $pdo->prepare("
  SELECT lr.*, s.full_name, s.position, s.department
  FROM leave_requests lr
  LEFT JOIN staff s ON s.staff_id = lr.staff_id
  WHERE lr.supervisor_id = ? AND lr.status = 'PENDING'
  ORDER BY lr.created_at ASC
");
$st->execute([$me['staff_id']]);
$pending = $st->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success py-2"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= h($err) ?></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-md-3">
    <div class="stat-card" style="border-left-color:#198754">
      <div class="num text-success"><?= count($pending) ?></div>
      <div class="lbl">Pending requests</div>
    </div>
  </div>
</div>

<?php if (!$pending): ?>
  <div class="card shadow-sm">
    <div class="card-body text-center text-muted py-5">
      <i class="bi bi-emoji-smile display-4"></i><br>
      No pending leave requests right now.
    </div>
  </div>
<?php else: foreach ($pending as $r):
  $mc = $r['mc_file'] ? '../uploads/mc/' . rawurlencode($r['mc_file']) : null;
?>
  <div class="card shadow-sm mb-3">
    <div class="card-body">
      <div class="row g-3">
        <div class="col-md-4">
          <div class="fw-bold"><?= h($r['full_name']) ?></div>
          <div class="small text-muted">
            ID: <?= h($r['staff_id']) ?> ·
            <?= h($r['position']) ?> ·
            <?= h($r['department']) ?>
          </div>
          <div class="mt-2">
            <span class="badge bg-primary"><?= h($r['leave_type']) ?></span>
            <span class="badge bg-light text-dark"><?= (float)$r['days_count'] ?> day<?= $r['days_count']==1?'':'s' ?></span>
            <?php if ($r['day_type']!=='FULL'): ?>
              <span class="badge bg-info text-dark">Half (<?= h($r['day_type']) ?>)</span>
            <?php endif; ?>
          </div>
          <div class="small mt-2">
            <i class="bi bi-calendar-event"></i>
            <?= h($r['start_date']) ?>
            <?php if ($r['start_date'] !== $r['end_date']): ?>
              → <?= h($r['end_date']) ?>
            <?php endif; ?>
          </div>
          <?php if ($r['reason']): ?>
            <div class="small mt-2"><strong>Reason:</strong> <?= nl2br(h($r['reason'])) ?></div>
          <?php endif; ?>
          <?php if ($mc): ?>
            <div class="mt-2">
              <a href="<?= h($mc) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-paperclip"></i> View MC
              </a>
            </div>
          <?php endif; ?>
          <div class="text-muted small mt-2">
            Submitted: <?= h($r['created_at']) ?>
          </div>
        </div>
        <div class="col-md-8">
          <form method="post" class="row g-2 align-items-end">
            <input type="hidden" name="csrf" value="<?= h(sup_csrf()) ?>">
            <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <div class="col-12">
              <label class="form-label small mb-1">Decision remarks (optional)</label>
              <textarea name="remarks" rows="3" class="form-control"
                        placeholder="Note to staff (e.g. covered by X, replanned to date Y)..."></textarea>
            </div>
            <div class="col-12 d-flex gap-2 justify-content-end">
              <button name="action" value="reject" class="btn btn-outline-danger"
                      onclick="return confirm('Reject this leave request?');">
                <i class="bi bi-x-circle"></i> Reject
              </button>
              <button name="action" value="approve" class="btn btn-success"
                      onclick="return confirm('Approve this leave request?');">
                <i class="bi bi-check2-circle"></i> Approve
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
