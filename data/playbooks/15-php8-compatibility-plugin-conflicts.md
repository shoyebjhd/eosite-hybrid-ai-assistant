---
title: PHP 8.2 / 8.3 Compatibility, TypeError Fatals & Plugin Conflict Isolation
url: https://eosite.com/quick-fixes/
tags: php 8.3, php 8.2, typeerror, deprecated, fatal, plugin conflict, health check, wp-cli, mu-plugins, white screen, wsod
---

## Why PHP 8.2 / 8.3 Triggers Fatals
PHP 8.x turns legacy warnings into fatal `TypeError` / `ValueError` exceptions (e.g., passing `null` to `strlen()`, `explode()`, or `preg_match()`, or dynamic properties deprecated in PHP 8.2+). Outdated themes/plugins also crash when `count()` receives a non-Countable value.

## Binary-Search Isolation via WP-CLI (Staging First)
Snapshot first, then isolate the offending plugin without touching the database:
```bash
wp plugin list --status=active
wp plugin deactivate <plugin-slug>
# Or test without all plugins except critical ones:
wp plugin deactivate --all --exclude=wp-seopress
```
Check `wp-content/debug.log` and `wp-content/mu-plugins/` for hidden fatal traces:
```bash
tail -n 80 wp-content/debug.log
```

## Safe PHP 8.3 Fix Pattern
Guard nullable inputs explicitly before string/array helpers:
```php
$raw_slug = isset( $input['slug'] ) && is_scalar( $input['slug'] ) ? (string) $input['slug'] : '';
```
Never suppress fatals by downgrading PHP permanently to EOL 7.4/8.0; patch or replace abandoned plugins and re-verify on PHP 8.3 staging.
