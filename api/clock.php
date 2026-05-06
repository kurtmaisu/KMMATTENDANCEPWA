<?php
/* =====================================================
 * clock.php
 * Receives a clock IN / OUT record (live or replayed
 * from offline queue) and stores it.
 * ===================================================== */
require_once __DIR__ . '/config.php';
cors();

$in = json_in();

$staff_id   = trim($in['staff_id'] ?? '');
$clock_type = strtoupper(trim($in['clock_type'] ?? ''));
$clock_time = trim($in['clock_time'] ?? '');

if ($staff_id === '' || !in_array($clock_type, ['IN', 'OUT'], true)) {
    json_out(['ok' => false, 'message' => 'Missing or invalid fields'], 400);
}

// Validate staff exists & active
$st = db()->prepare('SELECT staff_id FROM staff WHERE staff_id = ? AND status = "active"');
$st->execute([$staff_id]);
if (!$st->fetch()) {
    json_out(['ok' => false, 'message' => 'Unknown staff ID'], 400);
}

// Date/time
if ($clock_time === '' || strtotime($clock_time) === false) {
    $clock_time = date('Y-m-d H:i:s');
}
$clock_time = date('Y-m-d H:i:s', strtotime($clock_time));

// GPS / location label
$lat = isset($in['latitude'])  && $in['latitude']  !== null && $in['latitude']  !== ''
       ? (float)$in['latitude']  : null;
$lng = isset($in['longitude']) && $in['longitude'] !== null && $in['longitude'] !== ''
       ? (float)$in['longitude'] : null;
$dist   = isset($in['distance_m']) && $in['distance_m'] !== null && $in['distance_m'] !== ''
          ? (int)$in['distance_m'] : null;
$inside = !empty($in['inside_office']) ? 1 : 0;
$label  = trim($in['location_label'] ?? '');
if ($label === '') $label = 'GPS COORDINATE NOT AVAILABLE';

// Late check (only for clock IN)
$is_late = 0;
if ($clock_type === 'IN') {
    $work_start = get_setting('work_start_time', '08:00');
    $grace      = (int) get_setting('late_grace_min', 0);
    $start_ts   = strtotime(date('Y-m-d', strtotime($clock_time)) . ' ' . $work_start) + ($grace * 60);
    if (strtotime($clock_time) > $start_ts) $is_late = 1;
}

// Photo
$photoFile = save_photo_data_url($in['photo_data'] ?? null, $staff_id);

$remarks = trim($in['remarks'] ?? '');
$device  = substr(trim($in['device_info'] ?? ''), 0, 250);
$synced  = !empty($in['synced_offline']) ? 1 : 0;

try {
    $sql = 'INSERT INTO attendance
            (staff_id, clock_type, clock_time, latitude, longitude, distance_m,
             location_label, inside_office, is_late, photo, remarks,
             synced_offline, device_info)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)';
    $st = db()->prepare($sql);
    $st->execute([
        $staff_id, $clock_type, $clock_time, $lat, $lng, $dist,
        $label, $inside, $is_late, $photoFile, $remarks,
        $synced, $device
    ]);
} catch (Throwable $e) {
    json_out(['ok' => false, 'message' => 'DB error: ' . $e->getMessage()], 500);
}

json_out([
    'ok' => true,
    'message' => sprintf('%s recorded at %s.', $clock_type, $clock_time),
    'is_late' => (bool)$is_late,
    'inside_office' => (bool)$inside,
]);
