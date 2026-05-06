<?php
require_once __DIR__ . '/config.php';
cors();

$in = json_in();
$staff_id = trim($in['staff_id'] ?? '');

if ($staff_id === '') {
    json_out(['ok' => false, 'message' => 'Staff ID required']);
}

$st = db()->prepare(
    'SELECT staff_id, full_name, position, department,
            is_supervisor,
            (pin_hash IS NOT NULL) AS has_pin
     FROM staff
     WHERE staff_id = ? AND status = "active"
     LIMIT 1'
);
$st->execute([$staff_id]);
$staff = $st->fetch();

if (!$staff) {
    json_out(['ok' => false, 'message' => 'Staff ID not found or inactive']);
}

// Cast to clean booleans/ints for the JS side
$staff['is_supervisor'] = (int)$staff['is_supervisor'];
$staff['has_pin']       = (int)$staff['has_pin'];

json_out(['ok' => true, 'staff' => $staff]);
