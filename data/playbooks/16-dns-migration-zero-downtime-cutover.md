---
title: Zero-Downtime WordPress Migration, Serialized Search-Replace & DNS Cutover
url: https://eosite.com/services/
tags: migration, dns, ttl, mx, search-replace, serialized, cutover, staging, launch, ssl, downtime
---

## Pre-Cutover DNS & TTL Preparation
48 hours before migration, lower `A` / `AAAA` / `CNAME` DNS record TTLs to `300` seconds (5 minutes) in Cloudflare/DNS. **Never overwrite `MX`, `SPF`, `DKIM`, or `DMARC` TXT records** when pointing web traffic to the new host.

## Serialized-Safe Database Search & Replace
Never run raw SQL `REPLACE()` on `wp_options` or `wp_postmeta` — it corrupts PHP serialized string lengths (`s:18:"..."`), wiping widgets and theme options. Always use WP-CLI `search-replace`:
```bash
wp db export pre-migration-backup.sql
wp search-replace 'https://staging.example.com' 'https://example.com' --all-tables --precise --dry-run
wp search-replace 'https://staging.example.com' 'https://example.com' --all-tables --precise
wp cache flush
wp rewrite flush --hard
```

## Post-Cutover Verification Checklist
1. Confirm HTTPS certificate matches `example.com` and `www.example.com`.
2. Verify `robots.txt` and `wp_options.blog_public = 1` (remove staging `noindex`!).
3. Test contact forms (`wp_mail`), checkout, and purge edge cache. Monitor launch QA with **EOSITE CareLedger** (`/open-source/`).
