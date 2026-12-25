---
title: WP-Cron Missed Schedule, High admin-ajax.php CPU & Cron Bloat
url: https://eosite.com/quick-fixes/
tags: cron, wp-cron, missed schedule, high cpu, admin-ajax, action scheduler, heartbeat, timeout, loopbacks
---

## Why Missed Schedule & CPU Spikes Happen
1. **Traffic-Dependent Virtual Cron:** Default `wp-cron.php` fires on visitor page loads; low-traffic sites miss scheduled posts, while high-traffic bursts spawn concurrent PHP-FPM workers.
2. **Loopback Failures & `cron` Option Bloat:** Basic auth, Cloudflare bot challenges, or DNS loopback blocks cause `wp-cron.php` HTTP `403`/`401` failures, piling orphaned events inside `wp_options.cron` (inflating autoload size).

## Exact Fix: Disable Virtual Cron & Switch to System Cron
Add `DISABLE_WP_CRON` to `wp-config.php` above `/* That's all, stop editing! */`:
```php
define( 'DISABLE_WP_CRON', true );
```
Then schedule a real server cron (every 5 minutes in Hostinger hPanel -> Cron Jobs or crontab):
```bash
*/5 * * * * cd /home/USER/domains/example.com/public_html && wp cron event run --due-now >/dev/null 2>&1
```

## Audit Cron Queue & admin-ajax.php Load
List overdue or duplicate hooks via WP-CLI:
```bash
wp cron event list --fields=hook,next_run_relative,recurrence
```
Throttle aggressive WP Heartbeat polling on non-editor pages instead of blocking `/wp-admin/admin-ajax.php` globally, and audit `wp_options` cron bloat with **EOSITE Autoload Profiler** (`/open-source/`).
