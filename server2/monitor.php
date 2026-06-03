<?php
// CLI script — run via cron every 5 minutes: */5 * * * * php /var/www/html/monitor.php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/logger.php';
require_once __DIR__ . '/helpers/mailer.php';

// Send an HTTP request to Server 1. If $save_to is set, stream the body to that path.
function call_api(string $method, string $endpoint, ?string $save_to = null): array{
    $ctx = stream_context_create(['http' => [
        'method'        => $method,
        'header'        => 'X-API-Key: ' . API_KEY . "\r\n",
        'timeout'       => 60,
        'ignore_errors' => true,
    ]]);

    $body = file_get_contents(SERVER1_BASE_URL . $endpoint, false, $ctx);

    if ($save_to !== null) {
        file_put_contents($save_to, $body);
        return ['success' => filesize($save_to) > 0];
    }

    return json_decode($body, true) ?: ['success' => false, 'message' => 'Invalid or empty response'];
}

// Skip if today's event was already handled
@mkdir(dirname(STATE_FILE), 0755, true);
$today = date('Y-m-d');
$state = file_exists(STATE_FILE) ? json_decode(file_get_contents(STATE_FILE), true) : [];
if (($state['last_processed_date'] ?? '') === $today) {
    log_monitor('MONITOR', "Today's event already processed. Skipping.");
    exit;
}

// Step 1: Poll status
$status = call_api('GET', '/api/status');
log_monitor('MONITOR', 'Polled /api/status — event_occurred=' . (!empty($status['event_occurred']) ? 'true' : 'false'));
if (empty($status['event_occurred'])) {
    exit;
}
log_monitor('EVENT', "Event detected at {$status['timestamp']} — {$status['metric']}: {$status['value']}%");

// Step 2: Create ZIP on Server 1
$zip      = call_api('POST', '/api/zip');
$zip_ok   = !empty($zip['success']);
$filename = $zip['filename'] ?? null;
log_monitor('ZIP', $zip_ok ? "ZIP created: {$filename}" : 'ZIP creation FAILED — ' . ($zip['message'] ?? 'unknown error'));

// Step 3: Download the ZIP into a timestamped folder
$dl_ok  = false;
$folder = null;
if ($zip_ok && $filename) {
    $folder = ARCHIVE_BASE_DIR . date('Y-m-d-H-i-s') . '/';
    @mkdir($folder, 0755, true);
    $dl_ok = call_api('GET', '/api/download/' . rawurlencode($filename), $folder . $filename)['success'];
    log_monitor('DOWNLOAD', $dl_ok ? "Saved to {$folder}" : 'Download FAILED');
}

// Step 4: Delete ZIP from Server 1
$rm_ok = false;
if ($filename) {
    $rm_ok = !empty(call_api('DELETE', '/api/cleanup/' . rawurlencode($filename))['success']);
    log_monitor('CLEANUP', $rm_ok ? "Remote ZIP deleted: {$filename}" : 'Remote cleanup FAILED');
}

// Step 5: Send email report
$sent = send_report([
    'event_timestamp' => $status['timestamp'],
    'metric'          => $status['metric'],
    'value'           => $status['value'],
    'zip_status'      => [
        'success'    => $zip_ok,
        'filename'   => $filename,
        'size_bytes' => $zip['size_bytes'] ?? null,
        'message'    => $zip['message'] ?? '',
    ],
    'download_status' => ['success' => $dl_ok],
    'cleanup_status'  => ['success' => $rm_ok],
    'archive_folder'  => $folder,
]);
log_monitor('EMAIL', $sent ? 'Report sent to ' . implode(', ', NOTIFY_EMAILS) : 'Email send FAILED');

// Mark today as processed so subsequent cron runs skip
file_put_contents(STATE_FILE, json_encode(['last_processed_date' => $today]));
log_monitor('MONITOR', "Workflow complete for {$today}.");
