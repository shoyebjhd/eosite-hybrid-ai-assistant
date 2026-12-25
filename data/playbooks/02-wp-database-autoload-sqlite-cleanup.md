---
title: WordPress Database Surgery — wp_options Autoload, Transients & SQLite WAL
url: https://eosite.com/open-source/
tags: autoload, wp_options, database, sql, mysql, sqlite, wal, transients, postmeta, slow admin, ttfb, bloat
---

## Why Autoload Bloat Kills TTFB
Every single WordPress request loads all `autoload IN ('yes','on','auto')` rows from `wp_options`. Keeping autoloaded data under **300–500 KB** keeps PHP memory low and origin TTFB fast.

## Exact Diagnostic & Cleanup SQL
Inspect total autoload payload and top offenders (read-only):
```sql
SELECT ROUND(SUM(LENGTH(option_value))/1024/1024, 2) AS autoload_mb
FROM wp_options WHERE autoload IN ('yes', 'on', 'auto');

SELECT option_name, ROUND(LENGTH(option_value)/1024, 1) AS kb
FROM wp_options WHERE autoload IN ('yes', 'on', 'auto')
ORDER BY LENGTH(option_value) DESC LIMIT 15;
```

Safely delete expired transients (and run via backup first):
```sql
DELETE a, b FROM wp_options a
JOIN wp_options b ON b.option_name = REPLACE(a.option_name, '_transient_timeout_', '_transient_')
WHERE a.option_name LIKE '_transient_timeout_%' AND a.option_value < UNIX_TIMESTAMP();
```

For SQLite object caches experiencing lock contention (`database is locked`), ensure WAL mode + busy timeout:
```sql
PRAGMA journal_mode = WAL;
PRAGMA synchronous = NORMAL;
PRAGMA busy_timeout = 2500;
```

## Verification
Audit autoload bloat automatically with **EOSITE Autoload Profiler** (`/open-source/`) and confirm origin TTFB < 150ms.