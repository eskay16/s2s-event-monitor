<?php
require_once __DIR__ . '/auth.php';
require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['error' => 'Method Not Allowed'], 405);
}

@mkdir(ARCHIVE_DIR, 0755, true);
$filename = 'server1_backup_' . date('Ymd_His') . '.zip';
$filepath = ARCHIVE_DIR . $filename;

$zip = new ZipArchive();
if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    log_event('API', 'POST /api/zip — FAILED to open ZipArchive');
    json_response(['success' => false, 'message' => 'Failed to create archive'], 500);
}

foreach (glob(SOURCE_DIR . '*.{php,json,txt}', GLOB_BRACE) as $file) {
    $zip->addFile($file, basename($file));
}
$zip->close();

$size = filesize($filepath);
if ($size > MAX_ZIP_MB * 1024 * 1024) {
    unlink($filepath);
    json_response(['success' => false, 'message' => 'Archive exceeds maximum allowed size'], 413);
}

log_event('API', "POST /api/zip — Created: {$filename} (" . round($size / 1024) . ' KB)');
json_response([
    'success'    => true,
    'filename'   => $filename,
    'size_bytes' => $size,
    'message'    => 'Archive created successfully',
]);
