<?php
$page = 'settings';
$title = 'System Settings';
require_once __DIR__ . '/includes/auth.php';
require_admin();

$pdo = db();
$msg = $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $err = 'Invalid form token.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'save_settings') {
                $fields = [
                    'company_name'     => trim($_POST['company_name']  ?? 'MIRO KEMAMAN'),
                    'company_lat'      => trim($_POST['company_lat']   ?? '0'),
                    'company_lng'      => trim($_POST['company_lng']   ?? '0'),
                    'radius_meters'    => (int)($_POST['radius_meters']?? 100),
                    'work_start_time'  => trim($_POST['work_start_time']  ?? '08:00'),
                    'work_finish_time' => trim($_POST['work_finish_time'] ?? '17:00'),
                    'late_grace_min'   => (int)($_POST['late_grace_min']  ?? 0),
                ];
                $st = $pdo->prepare(
                  'INSERT INTO settings (setting_key, setting_value) VALUES (?,?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
                foreach ($fields as $k => $v) {
                    $st->execute([$k, (string)$v]);
                }
                $msg = 'Settings saved.';
            }
            elseif ($action === 'change_password') {
                $cur = $_POST['current'] ?? '';
                $new = $_POST['new']     ?? '';
                $cf  = $_POST['confirm'] ?? '';
                if (strlen($new) < 6)              throw new Exception('New password must be at least 6 characters.');
                if ($new !== $cf)                  throw new Exception('Confirmation does not match.');
                $me  = admin_user();
                $row = $pdo->prepare('SELECT password FROM admins WHERE id=?');
                $row->execute([$me['id']]);
                $hash = $row->fetchColumn();
                if (!$hash || !password_verify($cur, $hash)) {
                    throw new Exception('Current password is incorrect.');
                }
                $upd = $pdo->prepare('UPDATE admins SET password=? WHERE id=?');
                $upd->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
                $msg = 'Admin password updated.';
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}

$s = all_settings();

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($msg): ?><div class="alert alert-success py-2"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger py-2"><?= h($err) ?></div><?php endif; ?>

<div class="row g-3">
  <!-- ===== Company / GPS settings ===== -->
  <div class="col-md-7">
    <form method="post" class="card shadow-sm">
      <div class="card-header bg-white"><strong><i class="bi bi-geo-alt"></i> Company & GPS</strong></div>
      <div class="card-body">
        <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_settings">

        <div class="mb-3">
          <label class="form-label">Company Name</label>
          <input name="company_name" value="<?= h($s['company_name'] ?? 'MIRO KEMAMAN') ?>" class="form-control">
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label">Latitude</label>
            <input name="company_lat" value="<?= h($s['company_lat'] ?? '') ?>" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Longitude</label>
            <input name="company_lng" value="<?= h($s['company_lng'] ?? '') ?>" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Allowed Radius (meters)</label>
            <input type="number" min="10" max="5000" name="radius_meters"
                   value="<?= h($s['radius_meters'] ?? '100') ?>" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Late Grace (minutes)</label>
            <input type="number" min="0" max="120" name="late_grace_min"
                   value="<?= h($s['late_grace_min'] ?? '0') ?>" class="form-control">
          </div>
        </div>

        <hr>
        <h6 class="mb-3"><i class="bi bi-clock"></i> Working Hours</h6>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label">Work Start Time</label>
            <input type="time" name="work_start_time"
                   value="<?= h($s['work_start_time'] ?? '08:00') ?>" class="form-control">
          </div>
          <div class="col-6">
            <label class="form-label">Work Finish Time</label>
            <input type="time" name="work_finish_time"
                   value="<?= h($s['work_finish_time'] ?? '17:00') ?>" class="form-control">
          </div>
        </div>
      </div>
      <div class="card-footer bg-white text-end">
        <button class="btn btn-primary"><i class="bi bi-save"></i> Save Settings</button>
      </div>
    </form>
  </div>

  <!-- ===== Admin password ===== -->
  <div class="col-md-5">
    <form method="post" class="card shadow-sm">
      <div class="card-header bg-white"><strong><i class="bi bi-shield-lock"></i> Change My Password</strong></div>
      <div class="card-body">
        <input type="hidden" name="csrf"   value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="change_password">
        <div class="mb-3">
          <label class="form-label">Current Password</label>
          <input type="password" name="current" required class="form-control">
        </div>
        <div class="mb-3">
          <label class="form-label">New Password</label>
          <input type="password" name="new" required minlength="6" class="form-control">
        </div>
        <div class="mb-3">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm" required minlength="6" class="form-control">
        </div>
      </div>
      <div class="card-footer bg-white text-end">
        <button class="btn btn-primary"><i class="bi bi-save"></i> Update Password</button>
      </div>
    </form>

    <div class="card shadow-sm mt-3">
      <div class="card-header bg-white"><strong><i class="bi bi-info-circle"></i> Notes</strong></div>
      <div class="card-body small text-muted">
        Staff log in by Staff ID only (no password). To prevent abuse, the system requires a
        mandatory selfie at every clock in/out — admins can review photos in the Attendance page.<br><br>
        For HTTPS / camera access from mobile devices on the local network, use Chrome's
        <code>chrome://flags/#unsafely-treat-insecure-origin-as-secure</code>
        or set up XAMPP with a self-signed cert.
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
