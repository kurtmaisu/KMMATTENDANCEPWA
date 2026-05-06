<?php
require_once __DIR__ . '/config.php';
cors();
json_out(['ok' => true, 'settings' => all_settings()]);
