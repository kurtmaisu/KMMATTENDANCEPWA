<?php
require_once __DIR__ . '/includes/auth.php';

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    if (admin_login($u, $p)) {
        header('Location: dashboard.php'); exit;
    } else {
        $err = 'Invalid username or password.';
    }
}
if (admin_logged_in()) { header('Location: dashboard.php'); exit; }
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Sign In · MIRO Attendance</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
  body { background:linear-gradient(135deg,#0d6efd,#0a3d8c); min-height:100vh; }
  .login-card { max-width:400px; margin:6rem auto; }
</style>
</head>
<body>
<div class="container">
  <div class="login-card card shadow-lg border-0">
    <div class="card-body p-4">
      <div class="text-center mb-4">
        <img src="../icons/icon-192.png" width="64">
        <h4 class="mt-2 mb-0 fw-bold">MIRO KEMAMAN</h4>
        <small class="text-muted">Admin Dashboard</small>
      </div>
      <?php if ($err): ?>
        <div class="alert alert-danger py-2 small"><?= h($err) ?></div>
      <?php endif; ?>
      <form method="post">
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input name="username" required autofocus class="form-control form-control-lg">
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" name="password" required class="form-control form-control-lg">
        </div>
        <button class="btn btn-primary btn-lg w-100">
          <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>
      </form>
      <div class="text-center mt-3">
        <a href="../index.html" class="small text-muted">Back to staff app</a>
      </div>
    </div>
  </div>
  <p class="text-center text-white-50 small">Default: admin / admin123 (change after first login)</p>
</div>
</body>
</html>
