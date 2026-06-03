<?php
require_once __DIR__ . '/auth.php';
require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    json_response(['error' => 'Method Not Allowed'], 405);
}

$filename = basename($_GET['file'] ?? '');
$filepath = ARCHIVE_DIR . $filename;

if ($filename === '' || !is_file($filepath)) {
    json_response(['error' => 'File not found'], 404);
}

if (unlink($filepath)) {
    log_event('API', "DELETE /api/cleanup/{$filename} — File deleted");
    json_response(['success' => true, 'message' => "File {$filename} deleted"]);
}

log_event('API', "DELETE /api/cleanup/{$filename} — FAILED to delete");
json_response(['success' => false, 'message' => 'Failed to delete file'], 500);
