<?php
/* Shared helper used by supervisor_pending.php and supervisor_decide.php.
 * Returns the staff row if the PIN is valid for an active supervisor, else
 * sends an error JSON response and exits. */
require_once __DIR__ . '/leave_helpers.php';

function sup_check_pin($staff_id, $pin) {
    if ($staff_id === '' || $pin === '') {
        json_out(['ok' => false, 'message' => 'Staff ID and PIN required'], 400);
    }
    $st = db()->prepare(
        'SELECT * FROM staff
         WHERE staff_id = ? AND status = "active" AND is_supervisor = 1
         LIMIT 1');
    $st->execute([$staff_id]);
    $row = $st->fetch();
    if (!$row || empty($row['pin_hash']) || !password_verify($pin, $row['pin_hash'])) {
        json_out(['ok' => false, 'message' => 'Invalid Staff ID or PIN, or you are not a supervisor.'], 401);
    }
    return $row;
}
