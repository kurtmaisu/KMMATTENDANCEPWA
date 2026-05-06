<?php
require_once __DIR__ . '/auth.php';
require_admin();
$page = $page ?? '';
$title = $title ?? 'Admin';
$me = admin_user();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($title) ?> &middot; MIRO Attendance Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="d-flex">
  <!-- Sidebar -->
  <nav class="sidebar" style="width:230px;">
    <div class="text-center mb-3">
      <img src="../icons/icon-192.png" width="48" height="48">
      <div class="text-white fw-bold mt-2">MIRO ADMIN</div>
      <small class="text-secondary">Attendance System</small>
    </div>
    <h6>Main</h6>
    <a href="dashboard.php"  class="<?= $page=='dashboard'  ? 'active':'' ?>"><i class="bi bi-speedometer2"></i> Dashboard</a>
    <a href="attendance.php" class="<?= $page=='attendance' ? 'active':'' ?>"><i class="bi bi-calendar-check"></i> Attendance</a>
    <a href="leave.php"      class="<?= $page=='leave'      ? 'active':'' ?>"><i class="bi bi-calendar-plus"></i> Leave Requests</a>
    <a href="entitlements.php" class="<?= $page=='entitlements' ? 'active':'' ?>"><i class="bi bi-wallet2"></i> Leave Entitlements</a>
    <h6>Manage</h6>
    <a href="staff.php"      class="<?= $page=='staff'      ? 'active':'' ?>"><i class="bi bi-people"></i> Staff</a>
    <a href="settings.php"   class="<?= $page=='settings'   ? 'active':'' ?>"><i class="bi bi-gear"></i> Settings</a>
    <h6>Account</h6>
    <a href="logout.php"><i class="bi bi-box-arrow-left"></i> Sign out</a>
  </nav>

  <!-- Main -->
  <main class="flex-grow-1" style="min-width:0;">
    <header class="bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0"><?= h($title) ?></h5>
        <small class="text-muted"><?= date('l, d F Y') ?></small>
      </div>
      <div class="text-end">
        <div class="fw-semibold"><?= h($me['full_name']) ?></div>
        <small class="text-muted">@<?= h($me['username']) ?></small>
      </div>
    </header>
    <div class="p-4">
