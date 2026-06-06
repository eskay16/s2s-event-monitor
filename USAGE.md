# S2S Project — Manual Testing Guide

## Credentials

| Item | Value |
|---|---|
| Server 1 (Event Server) | `5.199.169.230` |
| Server 2 (Monitor Server) | `84.32.97.169` |
| API Key | `APIKey12345` |
| Notify Emails | `santausng@gmail.com`, `quwamodefemi@gmail.com` |

## Deployment Paths (confirmed)

| Server | Web root |
|---|---|
| Server 1 | `/var/www/html/` |
| Server 2 | `/var/www/html/` |

---

## Known Issues & Fixes Applied

### Apache mod_rewrite (Server 1) — already fixed
The `.htaccess` URL routing requires `mod_rewrite` and `AllowOverride All`.
These were enabled during the first debug session. No action needed unless
Apache is reinstalled.

To re-apply if ever needed (SSH into Server 1):
```bash
a2enmod rewrite
# Add AllowOverride All inside the <VirtualHost> block in:
nano /etc/apache2/sites-enabled/000-default.conf
systemctl restart apache2
```

### Gmail App Password (Server 2) — action required
SMTP authentication fails with the current password. To fix:

1. Go to **Google Account → Security → 2-Step Verification → App Passwords**
2. Generate a new App Password for "Mail"
3. SSH into Server 2 and update the config:
```bash
ssh root@84.32.97.169
nano /var/www/html/config.php   # update SMTP_PASS
```

---

## Server 1 — API Tests (run from any machine)

### 1. Auth check — must return 401
```bash
curl -i http://5.199.169.230/api/status
```

### 2. GET status — before event (expect event_occurred: false)
```bash
curl -s -H "X-API-Key: APIKey12345" http://5.199.169.230/api/status
```

### 3. Manually fire the event on Server 1
SSH into Server 1 and run:
```bash
ssh root@5.199.169.230
echo '{"event_occurred":true,"timestamp":"'$(date '+%Y-%m-%d %H:%M:%S')'","event_type":"threshold_exceeded","metric":"cpu_load","value":94.7}' \
  > /var/www/html/status.json
```

### 4. Confirm event is live
```bash
curl -s -H "X-API-Key: APIKey12345" http://5.199.169.230/api/status
```

### 5. Create ZIP archive on Server 1
```bash
curl -s -X POST -H "X-API-Key: APIKey12345" http://5.199.169.230/api/zip
```

### 6. Download the ZIP (replace FILENAME with value returned from step 5)
```bash
curl -H "X-API-Key: APIKey12345" \
     -o /tmp/test_download.zip \
     http://5.199.169.230/api/download/FILENAME
ls -lh /tmp/test_download.zip
```

### 7. Delete the ZIP from Server 1
```bash
curl -s -X DELETE -H "X-API-Key: APIKey12345" \
     http://5.199.169.230/api/cleanup/FILENAME
```

---

## Server 1 — Reset state after testing
```bash
ssh root@5.199.169.230
echo '{"event_occurred":false}' > /var/www/html/status.json
```

## Server 1 — Check logs
```bash
ssh root@5.199.169.230
tail -50 /var/www/html/logs/event.log
```

---

## Server 2 — Run monitor manually

### 1. Reset state (allows re-running the workflow today)
```bash
ssh root@84.32.97.169
echo '{}' > /var/www/html/state/processed.json
```

### 2. Run monitor.php directly (bypasses cron)
```bash
php /var/www/html/monitor.php
```

### 3. Watch the log
```bash
tail -f /var/www/html/logs/monitor.log
```

### 4. Confirm archive was saved
```bash
ls -lh /var/www/html/archives/
```

### 5. Confirm state file was updated
```bash
cat /var/www/html/state/processed.json
```

---

## Full End-to-End Test Sequence

Run these steps in order to test the complete workflow from scratch:

```bash
# 1. On Server 2 — reset processed state
ssh root@84.32.97.169 "echo '{}' > /var/www/html/state/processed.json"

# 2. On Server 1 — reset status to no-event
ssh root@5.199.169.230 "echo '{\"event_occurred\":false}' > /var/www/html/status.json"

# 3. On Server 1 — fire the event manually
ssh root@5.199.169.230 "echo '{\"event_occurred\":true,\"timestamp\":\"'$(date '+%Y-%m-%d %H:%M:%S')'\",\"event_type\":\"threshold_exceeded\",\"metric\":\"cpu_load\",\"value\":94.7}' > /var/www/html/status.json"

# 4. On Server 2 — run the monitor
ssh root@84.32.97.169 "php /var/www/html/monitor.php"

# 5. Check the log
ssh root@84.32.97.169 "cat /var/www/html/logs/monitor.log"

# 6. Confirm archive saved on Server 2
ssh root@84.32.97.169 "ls -lh /var/www/html/archives/"

# 7. Confirm ZIP is gone from Server 1
ssh root@5.199.169.230 "ls /var/www/html/archives/"
```

Expected log output on Server 2 when everything works:
```
[MONITOR   ] Polled /api/status — event_occurred=true
[EVENT     ] Event detected at ... — cpu_load: 94.7%
[ZIP       ] ZIP created: server1_backup_XXXXXXXX_XXXXXX.zip
[DOWNLOAD  ] Saved to /var/www/html/archives/YYYY-MM-DD-HH-MM-SS/
[CLEANUP   ] Remote ZIP deleted: server1_backup_XXXXXXXX_XXXXXX.zip
[EMAIL     ] Report sent to santausng@gmail.com, quwamodefemi@gmail.com
[MONITOR   ] Workflow complete for YYYY-MM-DD.
```
