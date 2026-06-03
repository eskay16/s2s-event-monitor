<?php
require_once __DIR__ . '/auth.php';
require_auth();

$status = json_decode(file_get_contents(STATUS_FILE), true) ?: ['event_occurred' => false];
log_event('API', 'GET /api/status — Client: ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown')
    . ' — Returned: event_occurred=' . ($status['event_occurred'] ? 'true' : 'false'));
json_response($status);
