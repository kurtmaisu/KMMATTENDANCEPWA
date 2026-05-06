<?php
require_once __DIR__ . '/includes/auth.php';
sup_logout();
header('Location: index.php');
exit;
