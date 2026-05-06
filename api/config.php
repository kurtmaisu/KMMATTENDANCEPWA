<?php
/* =====================================================
 * MIRO KEMAMAN Attendance — DB & helpers
 * ===================================================== */

// --- Database credentials (XAMPP defaults) ---
define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'miro_attendance');

// --- File paths (absolute) ---
define('PHOTO_DIR', __DIR__ . '/../uploads/photos');
define('PHOTO_URL_BASE', '../uploads/photos');

// --- Timezone ---
date_default_timezone_set('Asia/Kuala_Lumpur');

/* ---------- Connect ---------- */
function db() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'message' => 'DB connection failed: ' . $e->getMessage()]);
            exit;
        }
    }
    return $pdo;
}

/* ---------- JSON helpers ---------- */
function json_in() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
function json_out($arr, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($arr);
    exit;
}

/* ---------- Misc helpers ---------- */
function get_setting($key, $default = null) {
    $st = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ? $row['setting_value'] : $default;
}

function all_settings() {
    $rows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
    $out = [];
    foreach ($rows as $r) $out[$r['setting_key']] = $r['setting_value'];
    return $out;
}

/* Save a base64 dataURL ("data:image/jpeg;base64,...") to PHOTO_DIR.
 * Returns the saved filename (relative) or null on failure.
 */
function save_photo_data_url($dataUrl, $staffId) {
    if (!$dataUrl || !is_string($dataUrl)) return null;
    if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/i', $dataUrl, $m)) {
        return null;
    }
    $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
    $bin = base64_decode($m[2]);
    if ($bin === false) return null;

    if (!is_dir(PHOTO_DIR)) {
        @mkdir(PHOTO_DIR, 0775, true);
    }
    $name = sprintf('%s_%s_%s.%s',
        preg_replace('/[^A-Za-z0-9_-]/', '', $staffId),
        date('Ymd_His'),
        substr(bin2hex(random_bytes(3)), 0, 6),
        $ext
    );
    $path = PHOTO_DIR . DIRECTORY_SEPARATOR . $name;
    if (file_put_contents($path, $bin) === false) return null;
    return $name;
}

/* CORS helper for local dev (so PWA at file:// or other origin can call) */
function cors() {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
}
