<?php
require_once dirname(__DIR__) . '/config.php';

function log_monitor(string $category, string $message): void{
    $line = sprintf("[%s] [%-10s] %s\n", date('Y-m-d H:i:s'), strtoupper($category), $message);
    @mkdir(dirname(LOG_FILE), 0755, true);
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}