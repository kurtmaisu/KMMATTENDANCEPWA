<?php
require_once __DIR__ . '/auth.php';
require_sup();
$page  = $page ?? '';
$title = $title ?? 'Supervisor';
$me    = sup_user();
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($title) ?> · Supervisor Portal</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
<style>
  .sidebar { background:#0f5132; }   /* greenish to differentiate from admin */
  .sidebar a.active, .sidebar a:hover { background:#198754; }
</style>
</head>
<body class="bg-light">

<div class="d-flex">
  <nav class="sidebar" style="width:230px;">
    <div class="text-center mb-3">
      <img src="../icons/icon-192.png" width="48" height="48">
      <div class="text-white fw-bold mt-2">SUPERVISOR</div>
      <small class="text-secondary">Leave Administration</small>
    </div>
    <h6>Main</h6>
    <a href="dashboard.php" class="<?= $page=='dashboard'? 'active':''?>"><i class="bi bi-clipboard-check"></i> Pending Approvals</a>
    <a href="history.php"   class="<?= $page=='history'?   'active':''?>"><i class="bi bi-clock-history"></i> Team History</a>
    <h6>Account</h6>
    <a href="logout.php"><i class="bi bi-box-arrow-left"></i> Sign out</a>
  </nav>

  <main class="flex-grow-1" style="min-width:0;">
    <header class="bg-white border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
      <div>
        <h5 class="mb-0"><?= h($title) ?></h5>
        <small class="text-muted"><?= date('l, d F Y') ?></small>
      </div>
      <div class="text-end">
        <div class="fw-semibold"><?= h($me['full_name']) ?></div>
        <small class="text-muted">ID: <?= h($me['staff_id']) ?></small>
      </div>
    </header>
    <div class="p-4">
