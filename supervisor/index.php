<?php
require_once __DIR__ . '/includes/auth.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sid = trim($_POST['staff_id'] ?? '');
    $pin = $_POST['pin'] ?? '';
    if (sup_login($sid, $pin)) {
        header('Location: dashboard.php'); exit;
    } else {
        $err = 'Invalid Staff ID or PIN, or you are not registered as a supervisor.';
    }
}
if (sup_logged_in()) { header('Location: dashboard.php'); exit; }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Supervisor Sign In · MIRO Attendance</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body { background:linear-gradient(135deg,#0f5132,#198754); min-height:100vh; }
  .login-card { max-width:400px; margin:6rem auto; }
</style>
</head>
<body>
<div class="container">
  <div class="login-card card shadow-lg border-0">
    <div class="card-body p-4">
      <div class="text-center mb-4">
        <img src="../icons/icon-192.png" width="64">
        <h4 class="mt-2 mb-0 fw-bold">SUPERVISOR PORTAL</h4>
        <small class="text-muted">Leave Administration</small>
      </div>
      <?php if ($err): ?>
        <div class="alert alert-danger py-2 small"><?= h($err) ?></div>
      <?php endif; ?>
      <form method="post">
        <div class="mb-3">
          <label class="form-label">Staff ID</label>
          <input name="staff_id" required autofocus class="form-control form-control-lg">
        </div>
        <div class="mb-3">
          <label class="form-label">PIN</label>
          <input type="password" name="pin" required inputmode="numeric"
                 class="form-control form-control-lg">
        </div>
        <button class="btn btn-success btn-lg w-100">
          <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>
      </form>
      <div class="text-center mt-3">
        <a href="../index.html" class="small text-muted">Staff app</a> ·
        <a href="../admin/" class="small text-muted">Admin</a>
      </div>
    </div>
  </div>
  <p class="text-center text-white-50 small">PIN is set by admin in Staff Management.</p>
</div>
</body>
</html>
