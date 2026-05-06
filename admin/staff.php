<?php
$page = 'staff';
$title = 'Staff Management';
require_once __DIR__ . '/includes/auth.php';
require_admin();

$msg = '';
$err = '';
$generated_pin = '';   // displayed once after PIN reset
$pdo = db();

/* helper: random 6-digit numeric PIN */
function gen_pin() { return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT); }

/* ----- POST handlers ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $err = 'Invalid form token. Please retry.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'add') {
                $is_sup = !empty($_POST['is_supervisor']) ? 1 : 0;
                $pin_hash = null;
                if ($is_sup) {
                    $generated_pin = gen_pin();
                    $pin_hash = password_hash($generated_pin, PASSWORD_DEFAULT);
                }
                $st = $pdo->prepare(
                    'INSERT INTO staff
                     (staff_id, full_name, position, department, supervisor_id, is_supervisor, pin_hash, phone, email, status)
                     VALUES (?,?,?,?,?,?,?,?,?,?)');
                $st->execute([
                    trim($_POST['staff_id']),
                    trim($_POST['full_name']),
                    trim($_POST['position']),
                    trim($_POST['department']),
                    trim($_POST['supervisor_id']) ?: null,
                    $is_sup,
                    $pin_hash,
                    trim($_POST['phone']),
                    trim($_POST['email']),
                    $_POST['status'] ?? 'active'
                ]);
                $msg = 'Staff added successfully.';
                if ($generated_pin) $msg .= ' Supervisor PIN generated below.';
            }
            elseif ($action === 'edit') {
                $id = (int)$_POST['id'];
                // Find current row to compare is_supervisor flag
                $cur = $pdo->prepare('SELECT staff_id, is_supervisor, pin_hash FROM staff WHERE id=?');
                $cur->execute([$id]);
                $crow = $cur->fetch();

                $is_sup = !empty($_POST['is_supervisor']) ? 1 : 0;

                $set_pin = '';
                $params = [
                    trim($_POST['full_name']),
                    trim($_POST['position']),
                    trim($_POST['department']),
                    trim($_POST['supervisor_id']) ?: null,
                    $is_sup,
                    trim($_POST['phone']),
                    trim($_POST['email']),
                    $_POST['status'] ?? 'active',
                ];
                // If they just became a supervisor and have no PIN -> generate one
                if ($is_sup && empty($crow['pin_hash'])) {
                    $generated_pin = gen_pin();
                    $set_pin = ', pin_hash = ?';
                    $params[] = password_hash($generated_pin, PASSWORD_DEFAULT);
                }
                // If they were demoted from supervisor -> clear pin
                elseif (!$is_sup && !empty($crow['pin_hash'])) {
                    $set_pin = ', pin_hash = NULL';
                }
                $params[] = $id;

                $sql = 'UPDATE staff
                        SET full_name=?, position=?, department=?, supervisor_id=?, is_supervisor=?,
                            phone=?, email=?, status=?'
                       . $set_pin .
                       ' WHERE id=?';
                $st = $pdo->prepare($sql);
                $st->execute($params);
                $msg = 'Staff updated.' . ($generated_pin ? ' New PIN generated below.' : '');
            }
            elseif ($action === 'reset_pin') {
                $id = (int)$_POST['id'];
                $generated_pin = gen_pin();
                $hash = password_hash($generated_pin, PASSWORD_DEFAULT);
                $st = $pdo->prepare('UPDATE staff SET pin_hash=?, is_supervisor=1 WHERE id=?');
                $st->execute([$hash, $id]);
                $msg = 'Supervisor PIN reset. Show it to the supervisor below — it will not be displayed again.';
            }
            elseif ($action === 'delete') {
                $id = (int)$_POST['id'];
                $st = $pdo->prepare('DELETE FROM staff WHERE id=?');
                $st->execute([$id]);
                $msg = 'Staff deleted (and their attendance + leave records).';
            }
        } catch (Throwable $e) {
            $err = 'Database error: ' . $e->getMessage();
        }
    }
}

/* ----- Search / list ----- */
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $st = $pdo->prepare(
        'SELECT * FROM staff
         WHERE staff_id LIKE ? OR full_name LIKE ? OR position LIKE ? OR department LIKE ?
         ORDER BY id DESC');
    $like = "%$q%";
    $st->execute([$like, $like, $like, $like]);
} else {
    $st = $pdo->query('SELECT * FROM staff ORDER BY id DESC');
}
$rows = $st->fetchAll();

/* Build supervisor lookup (staff_id => name) */
$supList = $pdo->query(
  'SELECT staff_id, full_name FROM staff WHERE status="active" ORDER BY full_name')->fetchAll();
$supLookup = [];
foreach ($supList as $s) $supLookup[$s['staff_id']] = $s['full_name'];

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success py-2"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= h($err) ?></div><?php endif; ?>

<?php if ($generated_pin): ?>
<div class="alert alert-warning border-warning">
  <h5 class="alert-heading"><i class="bi bi-key"></i> New Supervisor PIN</h5>
  <p class="mb-1">Write this down and give it to the supervisor — it will not be shown again.</p>
  <div class="display-6 fw-bold font-monospace text-center bg-white border rounded py-2">
    <?= h($generated_pin) ?>
  </div>
</div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
    <form method="get" class="d-flex gap-2" style="max-width:360px;">
      <input name="q" value="<?= h($q) ?>" class="form-control" placeholder="Search by ID / name / department">
      <button class="btn btn-outline-secondary"><i class="bi bi-search"></i></button>
    </form>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">
      <i class="bi bi-person-plus"></i> Add Staff
    </button>
  </div>
</div>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Staff ID</th><th>Full Name</th><th>Position</th><th>Department</th>
          <th>Supervisor</th><th>Role</th><th>Status</th><th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="text-center text-muted py-4">No staff found.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= h($r['staff_id']) ?></strong></td>
          <td><?= h($r['full_name']) ?></td>
          <td><?= h($r['position']) ?></td>
          <td><?= h($r['department']) ?></td>
          <td>
            <?php if (!empty($r['supervisor_id'])): ?>
              <small><?= h($supLookup[$r['supervisor_id']] ?? $r['supervisor_id']) ?></small>
            <?php else: ?>
              <small class="text-muted">—</small>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!empty($r['is_supervisor'])): ?>
              <span class="badge bg-success">Supervisor</span>
            <?php else: ?>
              <span class="badge bg-light text-dark border">Staff</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['status']==='active'): ?>
              <span class="badge bg-success">Active</span>
            <?php else: ?>
              <span class="badge bg-secondary">Inactive</span>
            <?php endif; ?>
          </td>
          <td class="text-end">
            <button class="btn btn-sm btn-outline-primary"
                    data-bs-toggle="modal" data-bs-target="#editModal"
                    data-row='<?= h(json_encode($r)) ?>'>
              <i class="bi bi-pencil"></i>
            </button>
            <?php if (!empty($r['is_supervisor'])): ?>
              <form method="post" class="d-inline" onsubmit="return confirm('Generate a new PIN for this supervisor?');">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="reset_pin">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-outline-warning" title="Reset PIN">
                  <i class="bi bi-key"></i>
                </button>
              </form>
            <?php endif; ?>
            <form method="post" class="d-inline" onsubmit="return confirm('Delete this staff and ALL their attendance + leave records?');">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ============= ADD MODAL ============= -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="add">
      <div class="modal-header"><h5 class="modal-title">Add Staff</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">Staff ID *</label>
            <input name="staff_id" required class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Full Name *</label>
            <input name="full_name" required class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Position</label>
            <input name="position" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Department</label>
            <input name="department" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Phone</label>
            <input name="phone" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control">
          </div>

          <div class="col-12"><hr class="my-1"></div>

          <div class="col-6">
            <label class="form-label">Supervisor (assign to)</label>
            <select name="supervisor_id" class="form-select">
              <option value="">— None —</option>
              <?php foreach ($supList as $s): ?>
                <option value="<?= h($s['staff_id']) ?>"><?= h($s['full_name']) ?> (<?= h($s['staff_id']) ?>)</option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted">This supervisor will approve their leave.</small>
          </div>
          <div class="col-6 d-flex align-items-center">
            <div class="form-check form-switch mt-3">
              <input class="form-check-input" type="checkbox" id="add_is_sup" name="is_supervisor" value="1">
              <label class="form-check-label" for="add_is_sup">
                Make this person a supervisor<br>
                <small class="text-muted">A 6-digit PIN will be auto-generated.</small>
              </label>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Add Staff</button>
      </div>
    </form>
  </div>
</div>

<!-- ============= EDIT MODAL ============= -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="ed_id">
      <div class="modal-header"><h5 class="modal-title">Edit Staff</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">Staff ID</label>
            <input id="ed_staff_id" class="form-control" disabled>
            <small class="text-muted">ID cannot be changed.</small>
          </div>
          <div class="col-6">
            <label class="form-label">Status</label>
            <select name="status" id="ed_status" class="form-select">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Full Name *</label>
            <input name="full_name" id="ed_full_name" required class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Position</label>
            <input name="position" id="ed_position" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Department</label>
            <input name="department" id="ed_department" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Phone</label>
            <input name="phone" id="ed_phone" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Email</label>
            <input type="email" name="email" id="ed_email" class="form-control">
          </div>

          <div class="col-12"><hr class="my-1"></div>

          <div class="col-6">
            <label class="form-label">Supervisor</label>
            <select name="supervisor_id" id="ed_supervisor" class="form-select">
              <option value="">— None —</option>
              <?php foreach ($supList as $s): ?>
                <option value="<?= h($s['staff_id']) ?>"><?= h($s['full_name']) ?> (<?= h($s['staff_id']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 d-flex align-items-center">
            <div class="form-check form-switch mt-3">
              <input class="form-check-input" type="checkbox" id="ed_is_sup" name="is_supervisor" value="1">
              <label class="form-check-label" for="ed_is_sup">
                This person is a supervisor<br>
                <small class="text-muted">PIN will be auto-generated when first enabled.</small>
              </label>
            </div>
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
document.getElementById('editModal').addEventListener('show.bs.modal', (e) => {
  const row = JSON.parse(e.relatedTarget.getAttribute('data-row'));
  document.getElementById('ed_id').value          = row.id;
  document.getElementById('ed_staff_id').value    = row.staff_id;
  document.getElementById('ed_full_name').value   = row.full_name  || '';
  document.getElementById('ed_position').value    = row.position   || '';
  document.getElementById('ed_department').value  = row.department || '';
  document.getElementById('ed_phone').value       = row.phone      || '';
  document.getElementById('ed_email').value       = row.email      || '';
  document.getElementById('ed_status').value      = row.status     || 'active';
  document.getElementById('ed_supervisor').value  = row.supervisor_id || '';
  document.getElementById('ed_is_sup').checked    = !!Number(row.is_supervisor);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
