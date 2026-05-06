<?php
/* =====================================================
 * leave_helpers.php
 * Shared leave-module helpers (used by api/, admin/, supervisor/)
 * ===================================================== */
require_once __DIR__ . '/config.php';

define('MC_DIR', __DIR__ . '/../uploads/mc');

/* Compute number of leave days from start/end + day_type.
 * Returns float (e.g. 0.5 / 1 / 2 / 3.5).
 * For AM/PM, start_date must equal end_date.
 */
function compute_leave_days($start_date, $end_date, $day_type) {
    $start = strtotime($start_date);
    $end   = strtotime($end_date);
    if ($start === false || $end === false || $end < $start) return 0;

    if ($day_type === 'AM' || $day_type === 'PM') {
        return ($start === $end) ? 0.5 : 0;
    }
    // FULL: inclusive day count
    $days = (int) round(($end - $start) / 86400) + 1;
    return (float) $days;
}

/* Get the entitlement for a staff & year.
 * Falls back to settings defaults if no per-staff row exists. */
function get_entitlement($staff_id, $year) {
    $st = db()->prepare(
      'SELECT annual_days, sick_days, hosp_days
       FROM leave_entitlements WHERE staff_id = ? AND year = ?');
    $st->execute([$staff_id, $year]);
    $row = $st->fetch();
    if ($row) {
        return [
            'annual_days' => (float) $row['annual_days'],
            'sick_days'   => (float) $row['sick_days'],
            'hosp_days'   => (float) $row['hosp_days'],
        ];
    }
    return [
        'annual_days' => (float) get_setting('default_annual_days', 14),
        'sick_days'   => (float) get_setting('default_sick_days',   14),
        'hosp_days'   => (float) get_setting('default_hosp_days',   60),
    ];
}

/* Sum of approved + pending days for a staff, year, and one or more leave types.
 * Annual + Emergency are summed together against the annual bucket. */
function sum_used_days($staff_id, $year, array $types) {
    $placeholders = implode(',', array_fill(0, count($types), '?'));
    $sql = "SELECT COALESCE(SUM(days_count), 0)
            FROM leave_requests
            WHERE staff_id = ?
              AND status IN ('APPROVED','PENDING')
              AND leave_type IN ($placeholders)
              AND YEAR(start_date) = ?";
    $params = array_merge([$staff_id], $types, [$year]);
    $st = db()->prepare($sql);
    $st->execute($params);
    return (float) $st->fetchColumn();
}

/* Returns balance summary for staff in a given year. */
function get_leave_balance($staff_id, $year) {
    $ent  = get_entitlement($staff_id, $year);
    $used_annual = sum_used_days($staff_id, $year, ['ANNUAL', 'EMERGENCY']);
    $used_sick   = sum_used_days($staff_id, $year, ['SICK']);
    $used_hosp   = sum_used_days($staff_id, $year, ['HOSPITALISATION']);
    return [
        'year'          => (int) $year,
        'annual_total'  => $ent['annual_days'],
        'annual_used'   => $used_annual,
        'annual_left'   => max(0, $ent['annual_days'] - $used_annual),
        'sick_total'    => $ent['sick_days'],
        'sick_used'     => $used_sick,
        'sick_left'     => max(0, $ent['sick_days'] - $used_sick),
        'hosp_total'    => $ent['hosp_days'],
        'hosp_used'     => $used_hosp,
        'hosp_left'     => max(0, $ent['hosp_days'] - $used_hosp),
    ];
}

/* Save uploaded MC file. Accepts $_FILES entry; returns saved filename or null. */
function save_mc_upload($file_field, $staff_id) {
    if (empty($_FILES[$file_field]) || $_FILES[$file_field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$file_field];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('MC upload failed (code ' . $f['error'] . ')');
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        throw new Exception('MC file too large (max 5 MB)');
    }
    $okExt = ['jpg' => 1, 'jpeg' => 1, 'png' => 1, 'pdf' => 1, 'webp' => 1];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!isset($okExt[$ext])) {
        throw new Exception('MC file must be JPG/PNG/PDF/WEBP');
    }
    if (!is_dir(MC_DIR)) @mkdir(MC_DIR, 0775, true);
    $name = sprintf('mc_%s_%s_%s.%s',
        preg_replace('/[^A-Za-z0-9_-]/', '', $staff_id),
        date('Ymd_His'),
        substr(bin2hex(random_bytes(3)), 0, 6),
        $ext);
    $dest = MC_DIR . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        throw new Exception('Could not save MC file');
    }
    return $name;
}

/* Lookup helper */
function get_staff($staff_id) {
    $st = db()->prepare('SELECT * FROM staff WHERE staff_id = ? LIMIT 1');
    $st->execute([$staff_id]);
    return $st->fetch() ?: null;
}
