# Server-to-Server Communication — Internship Project

> **Two-server event monitoring system using REST APIs, file archiving, and SMTP email notifications.**

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Learning Objectives](#2-learning-objectives)
3. [System Architecture](#3-system-architecture)
4. [Communication Flow](#4-communication-flow)
5. [API Specification](#5-api-specification)
6. [Email Notification Format](#6-email-notification-format)
7. [Logging Format](#7-logging-format)
8. [Security Design](#8-security-design)
9. [PHP Implementation](#9-php-implementation)
10. [Cron Setup](#10-cron-setup)
11. [Testing Checklist](#11-testing-checklist)
12. [Glossary](#12-glossary)

---

## 1. Project Overview

This project demonstrates **server-to-server (S2S) communication** in a practical, event-driven scenario.

**Server 1 (Event Server)** runs a long-running daily script that simulates a system monitoring process. At a randomly chosen time each day, a simulated CPU threshold is exceeded — this is the **"event"**. Server 1 exposes a REST API that allows external systems to query its state and trigger actions.

**Server 2 (Monitor Server)** polls Server 1's REST API every 5 minutes. When it detects that the event has occurred, it orchestrates the following automated sequence:

1. Calls Server 1's API to **create a ZIP archive** of its files
2. **Downloads** the archive to a timestamped local folder
3. Calls Server 1's API to **delete** the ZIP from the remote server
4. **Sends an email report** via SMTP with the full status of all steps

All actions on Server 1 are **logged to a file** with timestamps.

---

## 2. Learning Objectives

| Concept | Where It Appears |
|---|---|
| REST API design | Server 1 exposes structured HTTP endpoints |
| REST API consumption | Server 2 calls those endpoints with auth headers |
| Event-driven architecture | Server 2 reacts only when an event is detected |
| API key authentication | All requests validated with a shared secret |
| File compression | Server 1 zips its own files on demand |
| File transfer over HTTP | Server 2 streams the ZIP download from Server 1 |
| SMTP email notifications | Server 2 sends a formatted status report |
| Cron-based scheduling | Both scripts run automatically on a schedule |
| Server-side logging | Server 1 logs every API call and system event |
| State management | Server 2 tracks whether today's event was already handled |

---

## 3. System Architecture

```
┌──────────────────────────────────────────┐       ┌──────────────────────────────────────────┐
│              SERVER 1                    │       │              SERVER 2                    │
│           (Event Server)                 │       │           (Monitor Server)               │
│                                          │       │                                          │
│  ┌────────────────────────────────────┐  │       │  ┌────────────────────────────────────┐  │
│  │  event_simulator                   │  │       │  │  monitor  (cron: every 5 min)      │  │
│  │  - Runs once at midnight via cron  │  │       │  │  - Polls GET /api/status           │  │
│  │  - Picks a random event time       │  │       │  │  - On event → POST /api/zip        │  │
│  │  - Waits, then fires the event     │  │       │  │  - Downloads archive               │  │
│  │  - Writes to status.json           │  │       │  │  - DELETE /api/cleanup/{file}      │  │
│  └────────────────────────────────────┘  │       │  │  - Sends email report              │  │
│                                          │       │  └────────────────────────────────────┘  │
│  ┌────────────────────────────────────┐  │       │                                          │
│  │  REST API  (Apache + PHP)          │◄─┼───────┤  ┌────────────────────────────────────┐  │
│  │  GET    /api/status                │  │ HTTP  │  │  /archives/                        │  │
│  │  POST   /api/zip                   │  │       │  │  └── 2025-06-02-14-23-45/          │  │
│  │  GET    /api/download/{file}       │  │       │  │      └── server1_20250602.zip      │  │
│  │  DELETE /api/cleanup/{file}        │  │       │  └────────────────────────────────────┘  │
│  └────────────────────────────────────┘  │       │                                          │
│                                          │       │  ┌────────────────────────────────────┐  │
│  ┌────────────────────────────────────┐  │       │  │  📧 SMTP Email Notification        │  │
│  │  logs/event.log                    │  │       │  └────────────────────────────────────┘  │
│  └────────────────────────────────────┘  │       │                                          │
└──────────────────────────────────────────┘       └──────────────────────────────────────────┘
```

---

## 4. Communication Flow

```
Server 2 (every 5 min)                                Server 1
        │                                                  │
        │─── GET /api/status ──────────────────────────►  │
        │◄── { "event_occurred": false } ─────────────── │
        │                      ... repeats ...             │
        │                                                  │   ← random event fires internally
        │─── GET /api/status ──────────────────────────►  │
        │◄── { "event_occurred": true, "ts": "..." } ─── │
        │                                                  │
        │─── POST /api/zip ────────────────────────────►  │  ← creates ZIP archive
        │◄── { "success": true, "filename": "..." } ───── │
        │                                                  │
        │─── GET /api/download/{filename} ─────────────►  │  ← streams binary ZIP
        │◄── [binary ZIP data] ─────────────────────────  │
        │  (saved to /archives/Y-m-d-H-i-s/ locally)      │
        │                                                  │
        │─── DELETE /api/cleanup/{filename} ───────────►  │  ← deletes ZIP from Server 1
        │◄── { "success": true } ───────────────────────  │
        │                                                  │
        │─── SMTP ──────────────────────────────────────────────────► 📧 Email Report
```

---

## 5. API Specification

All endpoints must include the header:

```
X-API-Key: <your_shared_secret>
```

Requests missing or providing an invalid key receive a `401 Unauthorized` response.

---

### `GET /api/status`

Returns whether today's event has occurred.

**Response (before event):**
```json
{
  "event_occurred": false,
  "timestamp": null,
  "event_type": null,
  "metric": null,
  "value": null
}
```

**Response (after event):**
```json
{
  "event_occurred": true,
  "timestamp": "2025-06-02 14:23:45",
  "event_type": "threshold_exceeded",
  "metric": "cpu_load",
  "value": 94.7
}
```

---

### `POST /api/zip`

Triggers ZIP creation of server files. Returns the filename and size.

**Response:**
```json
{
  "success": true,
  "filename": "server1_backup_20250602_142350.zip",
  "size_bytes": 204800,
  "message": "Archive created successfully"
}
```

**Error:**
```json
{
  "success": false,
  "message": "Failed to create archive"
}
```

---

### `GET /api/download/{filename}`

Streams the ZIP file as a binary download. Returns `404` if the file does not exist.

---

### `DELETE /api/cleanup/{filename}`

Deletes the specified ZIP archive from Server 1.

**Response:**
```json
{
  "success": true,
  "message": "File server1_backup_20250602_142350.zip deleted"
}
```

---

## 6. Email Notification Format

**Subject:** `[S2S Monitor] Event Detected — 2025-06-02 14:23:45`

```
============================================================
  SERVER-TO-SERVER MONITOR — EVENT REPORT
============================================================

  Event Detected At : 2025-06-02 14:23:45
  Event Type        : Threshold Exceeded
  Metric            : CPU Load
  Value             : 94.7%

------------------------------------------------------------
  ACTION STATUS
------------------------------------------------------------

  [✅] Zip Creation      SUCCESS
       File: server1_backup_20250602_142350.zip
       Size: 200 KB

  [✅] Archive Download  SUCCESS
       Saved to: /archives/2025-06-02-14-23-50/

  [✅] Remote Cleanup    SUCCESS
       ZIP deleted from Server 1

------------------------------------------------------------
  This report was generated automatically by the S2S Monitor.
============================================================
```

If any step fails, the corresponding line shows `[❌] FAILED — <reason>`.

---

## 7. Logging Format

All events on **Server 1** are appended to `logs/event.log` using the format:

```
[YYYY-MM-DD HH:MM:SS] [CATEGORY]  Message
```

**Example log output:**
```
[2025-06-02 00:00:01] [SIMULATOR]  Daily event scheduled for 14:23:45
[2025-06-02 14:23:45] [EVENT]      Threshold exceeded — CPU Load: 94.7% — Status file updated
[2025-06-02 14:24:01] [API]        GET /api/status — Client: 192.168.1.2 — Returned: event_occurred=true
[2025-06-02 14:24:05] [API]        POST /api/zip — Created: server1_backup_20250602_142350.zip (200 KB)
[2025-06-02 14:24:09] [API]        GET /api/download/server1_backup_20250602_142350.zip — Transfer complete
[2025-06-02 14:24:12] [API]        DELETE /api/cleanup/server1_backup_20250602_142350.zip — File deleted
```

---

## 8. Security Design

| Concern | Solution |
|---|---|
| Unauthorised API access | All endpoints require `X-API-Key` header validated against a shared secret |
| API key storage | Stored in `config.php`, never hardcoded or committed to version control |
| ZIP path traversal | `{filename}` parameter is sanitised with `basename()` before any file operation |
| Zip bomb / large files | Set a maximum archive size limit and reject if exceeded |
| SMTP credentials | Stored in config file outside the web root, loaded at runtime |
| Replay protection | Server 1 only keeps one ZIP at a time; old ones are overwritten |

> **Note:** For production use, add HTTPS (TLS) to encrypt traffic between servers.

---

## 9. PHP Implementation

### Directory Structure

```
server1/                         server2/
├── config.php                   ├── config.php
├── event_simulator.php          ├── monitor.php
├── helpers/                     ├── helpers/
│   └── logger.php               │   ├── logger.php
├── api/                         │   └── mailer.php
│   ├── auth.php                 ├── archives/        ← timestamped folders saved here
│   ├── status.php               ├── state/
│   ├── zip.php                  │   └── processed.json
│   ├── download.php             └── logs/
│   └── cleanup.php                  └── monitor.log
├── archives/                    
│   └── (temporary ZIPs)         
├── status.json                  
├── .htaccess                    
└── logs/
    └── event.log
```

---

### PHP — Server 1 Code

#### `config.php`
```php
<?php
define('API_KEY',     'your_strong_secret_key_here');
define('STATUS_FILE', __DIR__ . '/status.json');
define('ARCHIVE_DIR', __DIR__ . '/archives/');
define('SOURCE_DIR',  __DIR__ . '/');   // Directory to ZIP
define('LOG_FILE',    __DIR__ . '/logs/event.log');
define('MAX_ZIP_MB',  50);              // Max allowed ZIP size in MB
```

---

#### `helpers/logger.php`
```php
<?php
require_once dirname(__DIR__) . '/config.php';

// Append "[time] [CATEGORY] message" to the log file.
function log_event(string $category, string $message): void
{
    $line = sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), strtoupper($category), $message);
    @mkdir(dirname(LOG_FILE), 0755, true);
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}
```

---

#### `event_simulator.php` *(CLI — run via cron at midnight)*
```php
<?php
// Picks a random event time between 06:00 and 22:00, waits, then fires the event.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/logger.php';

// Reset today's status
file_put_contents(STATUS_FILE, json_encode(['event_occurred' => false]));

// Pick a random moment later today and wait for it
$event_ts = rand(mktime(6, 0, 0), mktime(22, 0, 0));
log_event('SIMULATOR', 'Daily event scheduled for ' . date('H:i:s', $event_ts));

while (time() < $event_ts) {
    sleep(30);
}

// Fire the event
$cpu = round(mt_rand(850, 999) / 10, 1);   // e.g. 94.7
file_put_contents(STATUS_FILE, json_encode([
    'event_occurred' => true,
    'timestamp'      => date('Y-m-d H:i:s'),
    'event_type'     => 'threshold_exceeded',
    'metric'         => 'cpu_load',
    'value'          => $cpu,
]));
log_event('EVENT', "Threshold exceeded — CPU Load: {$cpu}%");
```

---

#### `api/auth.php`
```php
<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/helpers/logger.php';

// Stop the request unless the X-API-Key header matches.
function require_auth(): void
{
    $key = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if (!hash_equals(API_KEY, $key)) {
        json_response(['error' => 'Unauthorized'], 401);
    }
}

// Send a JSON response and end the script.
function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
```

---

#### `api/status.php`
```php
<?php
require_once __DIR__ . '/auth.php';
require_auth();

$status = json_decode(file_get_contents(STATUS_FILE), true) ?: ['event_occurred' => false];
log_event('API', 'GET /api/status — event_occurred=' . ($status['event_occurred'] ? 'true' : 'false'));
json_response($status);
```

---

#### `api/zip.php`
```php
<?php
require_once __DIR__ . '/auth.php';
require_auth();

@mkdir(ARCHIVE_DIR, 0755, true);
$filename = 'server1_backup_' . date('Ymd_His') . '.zip';
$filepath = ARCHIVE_DIR . $filename;

$zip = new ZipArchive();
if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    json_response(['success' => false, 'message' => 'Failed to create archive'], 500);
}

// Add the source files (top-level php/json/txt only)
foreach (glob(SOURCE_DIR . '*.{php,json,txt}', GLOB_BRACE) as $file) {
    $zip->addFile($file, basename($file));
}
$zip->close();

// Reject if the archive is too large
$size = filesize($filepath);
if ($size > MAX_ZIP_MB * 1024 * 1024) {
    unlink($filepath);
    json_response(['success' => false, 'message' => 'Archive exceeds maximum size'], 413);
}

log_event('API', "POST /api/zip — Created: {$filename} (" . round($size / 1024) . ' KB)');
json_response([
    'success'    => true,
    'filename'   => $filename,
    'size_bytes' => $size,
    'message'    => 'Archive created successfully',
]);
```

---

#### `api/download.php`
```php
<?php
require_once __DIR__ . '/auth.php';
require_auth();

$filename = basename($_GET['file'] ?? '');   // basename() blocks path traversal
$filepath = ARCHIVE_DIR . $filename;

if ($filename === '' || !is_file($filepath)) {
    json_response(['error' => 'File not found'], 404);
}

log_event('API', "GET /api/download/{$filename} — Transfer complete");

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
exit;
```

---

#### `api/cleanup.php`
```php
<?php
require_once __DIR__ . '/auth.php';
require_auth();

$filename = basename($_GET['file'] ?? '');
$filepath = ARCHIVE_DIR . $filename;

if ($filename === '' || !is_file($filepath)) {
    json_response(['error' => 'File not found'], 404);
}

if (unlink($filepath)) {
    log_event('API', "DELETE /api/cleanup/{$filename} — File deleted");
    json_response(['success' => true, 'message' => "File {$filename} deleted"]);
}
json_response(['success' => false, 'message' => 'Failed to delete file'], 500);
```

---

#### `.htaccess` *(for Apache on Server 1)*
```apache
RewriteEngine On

RewriteRule ^api/status$        api/status.php       [L]
RewriteRule ^api/zip$           api/zip.php          [L]
RewriteRule ^api/download/(.+)$ api/download.php?file=$1 [L,QSA]
RewriteRule ^api/cleanup/(.+)$  api/cleanup.php?file=$1  [L,QSA]

# Protect sensitive files
<FilesMatch "(config\.php|status\.json|event\.log)">
    Require all denied
</FilesMatch>
```

---

### PHP — Server 2 Code

#### `config.php`
```php
<?php
define('SERVER1_BASE_URL', 'http://your-server1-ip-or-domain');
define('API_KEY',          'your_strong_secret_key_here');   // Must match Server 1

define('ARCHIVE_BASE_DIR', __DIR__ . '/archives/');
define('STATE_FILE',       __DIR__ . '/state/processed.json');
define('LOG_FILE',         __DIR__ . '/logs/monitor.log');

// Email settings
define('SMTP_USER',    'your_gmail@gmail.com');
define('SMTP_PASS',    'your_gmail_app_password');   // Use a Gmail App Password
define('NOTIFY_EMAIL', 'you@example.com');
```

---

#### `helpers/logger.php` *(Server 2)*
```php
<?php
require_once dirname(__DIR__) . '/config.php';

function log_monitor(string $category, string $message): void
{
    $line = sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), strtoupper($category), $message);
    @mkdir(dirname(LOG_FILE), 0755, true);
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}
```

---

#### `helpers/mailer.php`
```php
<?php
require_once dirname(__DIR__) . '/config.php';

// Builds the status report (see section 6) and sends it via mail().
function send_report(array $r): bool
{
    $zip = $r['zip_status'];
    $zi  = $zip['success'] ? '✅' : '❌';
    $di  = $r['download_status']['success'] ? '✅' : '❌';
    $ri  = $r['cleanup_status']['success'] ? '✅' : '❌';

    $body  = str_repeat('=', 60) . "\n";
    $body .= "  SERVER-TO-SERVER MONITOR — EVENT REPORT\n";
    $body .= str_repeat('=', 60) . "\n\n";
    $body .= "  Event Detected At : {$r['event_timestamp']}\n";
    $body .= "  Metric            : " . strtoupper(str_replace('_', ' ', $r['metric'])) . "\n";
    $body .= "  Value             : {$r['value']}%\n\n";
    $body .= str_repeat('-', 60) . "\n  ACTION STATUS\n" . str_repeat('-', 60) . "\n\n";

    $body .= "  [{$zi}] Zip Creation      "
           . ($zip['success'] ? "SUCCESS\n       File: {$zip['filename']}\n" : "FAILED — {$zip['message']}\n");
    $body .= "  [{$di}] Archive Download  "
           . ($r['download_status']['success'] ? "SUCCESS\n       Saved to: {$r['archive_folder']}\n" : "FAILED\n");
    $body .= "  [{$ri}] Remote Cleanup    "
           . ($r['cleanup_status']['success'] ? "SUCCESS\n" : "FAILED\n");
    $body .= "\n" . str_repeat('=', 60) . "\n";

    $subject = "[S2S Monitor] Event Detected — {$r['event_timestamp']}";
    $headers = "From: S2S Monitor <" . SMTP_USER . ">\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    return mail(NOTIFY_EMAIL, $subject, $body, $headers);
}
```

> **Tip:** PHP's `mail()` needs sendmail configured on the server. For reliable Gmail delivery, install [PHPMailer](https://github.com/PHPMailer/PHPMailer) (`composer require phpmailer/phpmailer`) and send through SMTP using `SMTP_USER` / `SMTP_PASS`.

---

#### `monitor.php` *(CLI — run via cron every 5 minutes)*
```php
<?php
// Server 2 Monitor — polls Server 1 and runs the response workflow.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers/logger.php';
require_once __DIR__ . '/helpers/mailer.php';

// Call a Server 1 endpoint. If $save_to is set, stream the body to that file.
function call_api(string $method, string $endpoint, ?string $save_to = null): array
{
    $ctx = stream_context_create(['http' => [
        'method'        => $method,
        'header'        => 'X-API-Key: ' . API_KEY,
        'timeout'       => 60,
        'ignore_errors' => true,
    ]]);

    $body = file_get_contents(SERVER1_BASE_URL . $endpoint, false, $ctx);

    if ($save_to !== null) {
        file_put_contents($save_to, $body);
        return ['success' => filesize($save_to) > 0];
    }
    return json_decode($body, true) ?: ['success' => false, 'message' => 'Invalid response'];
}

// Skip if today's event was already handled
@mkdir(dirname(STATE_FILE), 0755, true);
$today = date('Y-m-d');
$state = file_exists(STATE_FILE) ? json_decode(file_get_contents(STATE_FILE), true) : [];
if (($state['last_processed_date'] ?? '') === $today) {
    log_monitor('MONITOR', "Today's event already processed. Skipping.");
    exit;
}

// Step 1: poll status
$status = call_api('GET', '/api/status');
log_monitor('MONITOR', 'Polled /api/status — event_occurred=' . (!empty($status['event_occurred']) ? 'true' : 'false'));
if (empty($status['event_occurred'])) {
    exit;   // no event yet — try again next poll
}
log_monitor('EVENT', "Event detected at {$status['timestamp']} — {$status['metric']}: {$status['value']}%");

// Step 2: create the ZIP on Server 1
$zip      = call_api('POST', '/api/zip');
$zip_ok   = !empty($zip['success']);
$filename = $zip['filename'] ?? null;
log_monitor('ZIP', $zip_ok ? "ZIP created: {$filename}" : 'ZIP creation FAILED');

// Step 3: download it into a timestamped folder
$dl_ok  = false;
$folder = null;
if ($zip_ok && $filename) {
    $folder = ARCHIVE_BASE_DIR . date('Y-m-d-H-i-s') . '/';
    @mkdir($folder, 0755, true);
    $dl_ok = call_api('GET', '/api/download/' . $filename, $folder . $filename)['success'];
    log_monitor('DOWNLOAD', $dl_ok ? "Saved to {$folder}" : 'Download FAILED');
}

// Step 4: delete it from Server 1
$rm_ok = false;
if ($filename) {
    $rm_ok = !empty(call_api('DELETE', '/api/cleanup/' . $filename)['success']);
    log_monitor('CLEANUP', $rm_ok ? "Remote ZIP deleted: {$filename}" : 'Remote cleanup FAILED');
}

// Step 5: email the report
$sent = send_report([
    'event_timestamp' => $status['timestamp'],
    'metric'          => $status['metric'],
    'value'           => $status['value'],
    'zip_status'      => ['success' => $zip_ok, 'filename' => $filename, 'message' => $zip['message'] ?? ''],
    'download_status' => ['success' => $dl_ok],
    'cleanup_status'  => ['success' => $rm_ok],
    'archive_folder'  => $folder,
]);
log_monitor('EMAIL', $sent ? 'Report sent to ' . NOTIFY_EMAIL : 'Email send FAILED');

// Mark today as processed
file_put_contents(STATE_FILE, json_encode(['last_processed_date' => $today]));
log_monitor('MONITOR', "Workflow complete for {$today}.");
```

---

## 10. Cron Setup

### Server 1

```bash
# Edit crontab
crontab -e

# Run event simulator at midnight every day
0 0 * * * php /var/www/server1/event_simulator.php >> /var/www/server1/logs/cron.log 2>&1
```

### Server 2

```bash
crontab -e

# Poll Server 1 every 5 minutes
*/5 * * * * php /var/www/server2/monitor.php >> /var/www/server2/logs/cron.log 2>&1
```

> **Gmail App Password:** Go to your Google Account → Security → 2-Step Verification → App Passwords. Generate one for "Mail" and use it as `SMTP_PASS`. Your regular Gmail password will not work.

---

## 11. Testing Checklist

Use this checklist to verify each part of the system works before running end-to-end.

### Server 1 API

```bash
# Test auth (should return 401)
curl -i http://server1/api/status

# Test status (no event yet — should return event_occurred: false)
curl -H "X-API-Key: your_key" http://server1/api/status

# Manually fire the event (set status.json event_occurred: true), then:
curl -H "X-API-Key: your_key" http://server1/api/status
# Expect: event_occurred: true

# Test ZIP creation
curl -X POST -H "X-API-Key: your_key" http://server1/api/zip

# Test download (replace filename)
curl -H "X-API-Key: your_key" \
     -o test_download.zip \
     http://server1/api/download/server1_backup_XXXXXXXX_XXXXXX.zip

# Test cleanup
curl -X DELETE -H "X-API-Key: your_key" \
     http://server1/api/cleanup/server1_backup_XXXXXXXX_XXXXXX.zip
```

### Server 2 Monitor

- [ ] Set `status.json` on Server 1 to `event_occurred: true` manually
- [ ] Run `php monitor.php` directly (not via cron)
- [ ] Confirm archive appears in `/archives/YYYY-MM-DD-HH-MM-SS/`
- [ ] Confirm ZIP is deleted from Server 1's `archives/` folder
- [ ] Confirm email arrives with correct status report
- [ ] Confirm `state/processed.json` is updated with today's date
- [ ] Run monitor again — confirm it exits early ("already processed")

### Logs

- [ ] `server1/logs/event.log` contains all expected entries
- [ ] `server2/logs/monitor.log` contains all expected entries

---

## 12. Glossary

| Term | Definition |
|---|---|
| **REST API** | An interface where resources are accessed over HTTP using standard methods (GET, POST, DELETE) |
| **API Key** | A shared secret passed in a request header to authenticate between servers |
| **Cron** | A Linux scheduler that runs commands at defined time intervals |
| **ZIP Archive** | A compressed file container; used here to bundle Server 1 files for transfer |
| **SMTP** | Simple Mail Transfer Protocol — the standard protocol for sending email |
| **Gmail App Password** | A one-time password generated by Google for use with third-party apps (replaces your regular password) |
| **Path Traversal** | An attack where `../` in a filename is used to access files outside the intended directory; mitigated with `basename()` |
| **Daemon / Long-running script** | A script that runs continuously in the background, as opposed to a short one-off task |
| **Polling** | Repeatedly checking a resource at regular intervals to detect a change |
| **Event-driven** | A system design where actions are triggered by specific conditions, not on a fixed schedule |
