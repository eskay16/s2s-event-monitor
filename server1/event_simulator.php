<?php
// CLI script — run via cron at midnight: 0 0 * * * php /var/www/server1/event_simulator.php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/logger.php';

// Reset today's status at midnight
file_put_contents(STATUS_FILE, json_encode(['event_occurred' => false]));

// Pick a random moment between 06:00 and 22:00 today and wait for it
$event_ts = rand(mktime(6, 0, 0), mktime(22, 0, 0));
log_event('SIMULATOR', 'Daily event scheduled for ' . date('H:i:s', $event_ts));

while (time() < $event_ts) {
    sleep(30);
}

// Fire the event — simulate a CPU threshold being exceeded
$cpu = round(mt_rand(850, 999) / 10, 1);
file_put_contents(STATUS_FILE, json_encode([
    'event_occurred' => true,
    'timestamp'      => date('Y-m-d H:i:s'),
    'event_type'     => 'threshold_exceeded',
    'metric'         => 'cpu_load',
    'value'          => $cpu,
]));
log_event('EVENT', "Threshold exceeded — CPU Load: {$cpu}% — Status file updated");