<?php
/* =====================================================
 * Supervisor portal — auth helpers
 * Login is by Staff ID + PIN.
 * Only staff with is_supervisor=1 may log in.
 * ===================================================== */
require_once __DIR__ . '/../../api/leave_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name('MIRO_SUP');
    session_start();
}

function sup_logged_in() { return !empty($_SESSION['sup_id']); }

function require_sup() {
    if (!sup_logged_in()) {
        header('Location: index.php');
        exit;
    }
}

function sup_user() {
    return [
        'staff_id'  => $_SESSION['sup_id']        ?? '',
        'full_name' => $_SESSION['sup_full_name'] ?? '',
        'position'  => $_SESSION['sup_position']  ?? '',
    ];
}

function sup_login($staff_id, $pin) {
    $st = db()->prepare(
       'SELECT * FROM staff
        WHERE staff_id = ? AND status = "active" AND is_supervisor = 1
        LIMIT 1');
    $st->execute([$staff_id]);
    $row = $st->fetch();
    if (!$row) return false;
    if (empty($row['pin_hash']) || !password_verify($pin, $row['pin_hash'])) return false;
    $_SESSION['sup_id']        = $row['staff_id'];
    $_SESSION['sup_full_name'] = $row['full_name'];
    $_SESSION['sup_position']  = $row['position'];
    return true;
}

function sup_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function sup_csrf() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}
function sup_csrf_check($t) {
    return !empty($t) && hash_equals($_SESSION['csrf'] ?? '', $t);
}
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
