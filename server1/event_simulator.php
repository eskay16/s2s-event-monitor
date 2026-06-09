    <?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/logger.php';

file_put_contents(STATUS_FILE, json_encode(['event_occurred' => false]));

$event_ts = rand(mktime(6, 0, 0), mktime(22, 0, 0));
log_event('SIMULATOR', 'Daily event scheduled for ' . date('H:i:s', $event_ts));

while (time() < $event_ts) {
    sleep(30);
}

$cpu = round(mt_rand(850, 999) / 10, 1);
file_put_contents(STATUS_FILE, json_encode([
    'event_occurred' => true,
    'timestamp'      => date('Y-m-d H:i:s'),
    'event_type'     => 'threshold_exceeded',
    'metric'         => 'cpu_load',
    'value'          => $cpu,
]));
log_event('EVENT', "Threshold exceeded — CPU Load: {$cpu}% — Status file updated");