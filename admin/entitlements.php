<?php
$page  = 'entitlements';
$title = 'Leave Entitlements';
require_once __DIR__ . '/includes/auth.php';
require_admin();
require_once __DIR__ . '/../api/leave_helpers.php';

$pdo = db();
$msg = $err = '';

$year = (int)($_GET['year'] ?? date('Y'));

/* ----- Save handlers ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $err = 'Invalid form token.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'save_one') {
                $sid    = trim($_POST['staff_id']);
                $yr     = (int)$_POST['year'];
                $annual = (float)$_POST['annual_days'];
                $sick   = (float)$_POST['sick_days'];
                $hosp   = (float)$_POST['hosp_days'];

                $st = $pdo->prepare(
                  'INSERT INTO leave_entitlements (staff_id, year, annual_days, sick_days, hosp_days)
                   VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE
                     annual_days = VALUES(annual_days),
                     sick_days   = VALUES(sick_days),
                     hosp_days   = VALUES(hosp_days)');
                $st->execute([$sid, $yr, $annual, $sick, $hosp]);
                $msg = "Entitlement saved for staff $sid (year $yr).";
                $year = $yr;
            }
            elseif ($action === 'bulk_set') {
                $yr     = (int)$_POST['year'];
                $annual = (float)$_POST['annual_days'];
                $sick   = (float)$_POST['sick_days'];
                $hosp   = (float)$_POST['hosp_days'];
                $only_missing = !empty($_POST['only_missing']);
                $sids = $pdo->query('SELECT staff_id FROM staff WHERE status="active"')->fetchAll(PDO::FETCH_COLUMN);
                $count = 0;
                foreach ($sids as $sid) {
                    if ($only_missing) {
                        $chk = $pdo->prepare('SELECT 1 FROM leave_entitlements WHERE staff_id=? AND year=?');
                        $chk->execute([$sid, $yr]);
                        if ($chk->fetch()) continue;
                    }
                    $st = $pdo->prepare(
                      'INSERT INTO leave_entitlements (staff_id, year, annual_days, sick_days, hosp_days)
                       VALUES (?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE
                         annual_days = VALUES(annual_days),
                         sick_days   = VALUES(sick_days),
                         hosp_days   = VALUES(hosp_days)');
                    $st->execute([$sid, $yr, $annual, $sick, $hosp]);
                    $count++;
                }
                $msg = "Applied to $count staff (year $yr)" . ($only_missing ? ', missing-only.' : '.');
                $year = $yr;
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

/* Build list: every active staff + their entitlement (if any) for $year */
$st = $pdo->prepare("
  SELECT s.staff_id, s.full_name, s.position, s.department,
         e.annual_days, e.sick_days, e.hosp_days
  FROM staff s
  LEFT JOIN leave_entitlements e
    ON e.staff_id = s.staff_id AND e.year = ?
  WHERE s.status = 'active'
  ORDER BY s.staff_id
");
$st->execute([$year]);
$rows = $st->fetchAll();

$default_annual = (float) get_setting('default_annual_days', 14);
$default_sick   = (float) get_setting('default_sick_days',   14);
$default_hosp   = (float) get_setting('default_hosp_days',   60);

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success py-2"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= h($err) ?></div><?php endif; ?>

<div class="row g-3 mb-3">
  <div class="col-md-4">
    <form method="get" class="card shadow-sm">
      <div class="card-body">
        <h6 class="card-title mb-2"><i class="bi bi-calendar3"></i> Year</h6>
        <div class="input-group">
          <input type="number" min="2020" max="2100" name="year"
                 value="<?= (int)$year ?>" class="form-control">
          <button class="btn btn-primary"><i class="bi bi-arrow-right"></i></button>
        </div>
        <small class="text-muted d-block mt-2">
          Defaults (used when no per-staff row exists for that year): Annual <?= $default_annual ?>, Sick <?= $default_sick ?>, Hospitalisation <?= $default_hosp ?>.
        </small>
      </div>
    </form>
  </div>

  <div class="col-md-8">
    <form method="post" class="card shadow-sm">
      <div class="card-body">
        <h6 class="card-title mb-2"><i class="bi bi-collection"></i> Bulk set for all active staff</h6>
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="bulk_set">
        <input type="hidden" name="year"   value="<?= (int)$year ?>">
        <div class="row g-2 align-items-end">
          <div class="col-md-3">
            <label class="form-label small mb-1">Annual</label>
            <input type="number" step="0.5" min="0" name="annual_days"
                   value="<?= $default_annual ?>" required class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label small mb-1">Sick</label>
            <input type="number" step="0.5" min="0" name="sick_days"
                   value="<?= $default_sick ?>" required class="form-control">
          </div>
          <div class="col-md-3">
            <label class="form-label small mb-1">Hospitalisation</label>
            <input type="number" step="0.5" min="0" name="hosp_days"
                   value="<?= $default_hosp ?>" required class="form-control">
          </div>
          <div class="col-md-3">
            <button class="btn btn-primary w-100"
                    onclick="return confirm('Apply to all active staff for year <?= (int)$year ?>?');">
              <i class="bi bi-check2-all"></i> Apply
            </button>
          </div>
          <div class="col-12">
            <div class="form-check">
              <input type="checkbox" name="only_missing" value="1" id="om" class="form-check-input" checked>
              <label class="form-check-label small" for="om">
                Only apply to staff who don't have an entitlement set for <?= (int)$year ?>
                (uncheck to overwrite everyone).
              </label>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="card shadow-sm">
  <div class="card-header bg-white">
    <strong><i class="bi bi-table"></i> Per-Staff Entitlements (Year <?= (int)$year ?>)</strong>
  </div>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Staff</th><th>Position</th><th>Annual</th><th>Sick</th><th>Hosp.</th><th>Source</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
        $hasRow = !is_null($r['annual_days']);
        $a = $hasRow ? $r['annual_days'] : $default_annual;
        $s = $hasRow ? $r['sick_days']   : $default_sick;
        $hp= $hasRow ? $r['hosp_days']   : $default_hosp;
      ?>
        <tr>
          <td>
            <strong><?= h($r['full_name']) ?></strong><br>
            <small class="text-muted"><?= h($r['staff_id']) ?> · <?= h($r['department']) ?></small>
          </td>
          <td><small><?= h($r['position']) ?></small></td>
          <td><span class="badge bg-primary"><?= (float)$a ?></span></td>
          <td><span class="badge bg-success"><?= (float)$s ?></span></td>
          <td><span class="badge bg-warning text-dark"><?= (float)$hp ?></span></td>
          <td>
            <?php if ($hasRow): ?>
              <small class="text-muted">Custom</small>
            <?php else: ?>
              <small class="text-muted"><em>Default</em></small>
            <?php endif; ?>
          </td>
          <td class="text-end">
            <button class="btn btn-sm btn-outline-primary"
                    data-bs-toggle="modal" data-bs-target="#entModal"
                    data-staff="<?= h($r['staff_id']) ?>"
                    data-name="<?= h($r['full_name']) ?>"
                    data-annual="<?= (float)$a ?>"
                    data-sick="<?= (float)$s ?>"
                    data-hosp="<?= (float)$hp ?>">
              <i class="bi bi-pencil"></i> Edit
            </button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Edit single entitlement -->
<div class="modal fade" id="entModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_one">
      <input type="hidden" name="year"  value="<?= (int)$year ?>">
      <input type="hidden" name="staff_id" id="ent_sid">
      <div class="modal-header">
        <h5 class="modal-title">Set entitlement (Year <?= (int)$year ?>) — <span id="ent_name"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-4">
            <label class="form-label">Annual</label>
            <input type="number" step="0.5" min="0" name="annual_days" id="ent_annual" required class="form-control">
          </div>
          <div class="col-4">
            <label class="form-label">Sick</label>
            <input type="number" step="0.5" min="0" name="sick_days" id="ent_sick" required class="form-control">
          </div>
          <div class="col-4">
            <label class="form-label">Hospitalisation</label>
            <input type="number" step="0.5" min="0" name="hosp_days" id="ent_hosp" required class="form-control">
          </div>
          <div class="col-12">
            <small class="text-muted">Emergency leave is part of the Annual bucket — no separate cap.</small>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('entModal').addEventListener('show.bs.modal', (e) => {
  const t = e.relatedTarget;
  document.getElementById('ent_sid').value     = t.getAttribute('data-staff');
  document.getElementById('ent_name').textContent = t.getAttribute('data-name');
  document.getElementById('ent_annual').value  = t.getAttribute('data-annual');
  document.getElementById('ent_sick').value    = t.getAttribute('data-sick');
  document.getElementById('ent_hosp').value    = t.getAttribute('data-hosp');
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
