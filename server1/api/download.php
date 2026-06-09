<?php
require_once __DIR__ . '/auth.php';
require_auth();

$filename = basename($_GET['file'] ?? '');
$filepath = ARCHIVE_DIR . $filename;

if ($filename === '' || !is_file($filepath)) {
    json_response(['error' => 'File not found'], 404);
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);

log_event('API', "GET /api/download/{$filename} — Transfer complete");

exit;