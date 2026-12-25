---
title: WordPress 500 Fatal Error, WSOD, 502/504 Gateway & PHP-FPM Recovery
url: https://eosite.com/quick-fixes/
tags: 500, 502, 504, wsod, white screen, critical error, recovery mode, gateway, php-fpm, timeout, fatal, memory, error, nginx, fastcgi, crash
---

## Root Causes & Triage
1. **500 Fatal Error / WSOD / "Critical Error on This Website":** Caused by incompatible plugin/theme updates, PHP 8.x `TypeError`, or PHP `memory_limit` exhaustion (`Allowed memory size exhausted`).
2. **502 / 504 Bad Gateway:** PHP-FPM `pm.max_children` saturated by uncached bots/WooCommerce AJAX or slow upstream API blocking workers past `fastcgi_read_timeout`.

## Exact Recovery & Logging Steps
Enable safe logging in `wp-config.php` (never expose errors to visitors):
```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_MEMORY_LIMIT', '256M' );
```
Isolate a crashing plugin via WP-CLI or WordPress Recovery Mode email link:
```bash
wp plugin status
wp plugin deactivate <plugin-slug>
tail -n 60 wp-content/debug.log
```

## Verification
Check `wp-content/debug.log`, restore plugins one-by-one on staging, and verify TTFB stability at https://eosite.com/tools/speed-audit/.
