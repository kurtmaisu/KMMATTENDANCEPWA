<?php
/* =====================================================
 * Admin authentication helper
 * ===================================================== */
require_once __DIR__ . '/../../api/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function admin_logged_in() {
    return !empty($_SESSION['admin_id']);
}
function require_admin() {
    if (!admin_logged_in()) {
        header('Location: index.php');
        exit;
    }
}
function admin_user() {
    return [
        'id'        => $_SESSION['admin_id']        ?? null,
        'username'  => $_SESSION['admin_username']  ?? '',
        'full_name' => $_SESSION['admin_full_name'] ?? '',
    ];
}
function admin_login($username, $password) {
    $st = db()->prepare('SELECT * FROM admins WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $row = $st->fetch();
    if (!$row) return false;
    if (!password_verify($password, $row['password'])) return false;
    $_SESSION['admin_id']        = $row['id'];
    $_SESSION['admin_username']  = $row['username'];
    $_SESSION['admin_full_name'] = $row['full_name'];
    return true;
}
function admin_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function csrf_check($token) {
    return !empty($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
