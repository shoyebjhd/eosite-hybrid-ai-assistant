---
title: wp-admin Login Lockout, 403 Forbidden & Permalink 404 Recovery
url: https://eosite.com/quick-fixes/
tags: wp-admin, login, lockout, redirect loop, 403, 404, permalink, htaccess, cookies, waf, mod_rewrite, rewrite
---

## 1. wp-admin Redirect Loop & Cookie Domain Mismatch
When `/wp-admin/` redirects back to `/wp-login.php` without an error message, check `WP_HOME` / `WP_SITEURL` protocol mismatch (`http` vs `https`) or stale `COOKIE_DOMAIN`:
```php
define( 'WP_HOME', 'https://example.com' );
define( 'WP_SITEURL', 'https://example.com' );
define( 'FORCE_SSL_ADMIN', true );
```
Also ensure edge/CDN caching (`hCDN` / Cloudflare) bypasses `wordpress_logged_in_*` and `/wp-login.php`.

## 2. 404 on Posts/Pages (Broken Permalinks & .htaccess)
If homepage loads `200` but posts return `404`, flush rewrite rules via WP-CLI or restore clean WordPress `.htaccess`:
```bash
wp rewrite flush --hard
```
```apache
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
```

## 3. 403 Forbidden & WAF False Positives
Check file permissions (`644` files, `755` folders), temporary IP rate-limit lockouts, or WAF blocks on `wp-login.php` / `admin-ajax.php`. Inspect Bastion login/firewall logs via **EOSITE Bastion** (`/open-source/`).
