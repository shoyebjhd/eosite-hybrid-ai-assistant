---
title: Hostinger hCDN, LiteSpeed Edge Caching, Redirect Loops & TLS/SSL Diagnostics
url: https://eosite.com/tools/speed-audit/
tags: cloudflare, litespeed, hcdn, cache, ttfb, redirect loop, err_too_many_redirects, ssl, tls, mixed content, cdn, hsts, redis
---

## Hostinger hCDN & LiteSpeed Stack Architecture
On Hostinger Cloud/Web hosting (like EOSITE), page and edge caching is handled at the **Hostinger hCDN / LiteSpeed web server layer** (`server: hcdn`). The `LiteSpeed Cache` WordPress plugin is **optional and inactive** by default; **never install W3 Total Cache or WP Super Cache** on a Hostinger LiteSpeed stack (they conflict with server-level LiteSpeed/hCDN rules and cause duplicate gzip/cache-header failures).
If Redis object cache is enabled in hPanel, pair it with WordPress's persistent object cache drop-in rather than disk-based plugin caches.

## Redirect Loops & Mixed Content Fixes
1. **ERR_TOO_MANY_REDIRECTS:** Usually caused by Cloudflare SSL/TLS set to **Flexible** while origin/`.htaccess` forces HTTPS. Always set Cloudflare SSL mode to **Full (Strict)** with a valid origin certificate.
2. **Mixed Content:** Update serialized URLs with `wp search-replace 'http://example.com' 'https://example.com' --dry-run` and avoid heavy runtime output-buffering plugins.

## Cache Bypass & Header Verification
Always bypass edge/page cache on `wordpress_logged_in_*`, `woocommerce_cart_hash`, `wp-admin`, and `POST /wp-json/*`:
```text
Public HTML / Cached Index: Cache-Control: public, max-age=3600
Private / Logged-in / POST: Cache-Control: no-store, private
Versioned JS/CSS (?ver=x.y.z): Cache-Control: public, max-age=31536000, immutable
```
Inspect X.509 certificate expiry, redirect hops, HSTS, compression, and origin TTFB at https://eosite.com/tools/speed-audit/.
