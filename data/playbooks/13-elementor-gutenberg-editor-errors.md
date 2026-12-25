---
title: Elementor & Gutenberg Editor Errors — Infinite Spinner, 500 Save & JSON 403
url: https://eosite.com/quick-fixes/
tags: elementor, gutenberg, block editor, infinite loader, 500 on save, publishing failed, invalid json, rest 403, regenerate css, memory_limit
---

## Root Causes of Editor Failures
1. **Elementor Infinite Loading Spinner / 500 on Update:** PHP `memory_limit` exhausted (< 256M), outdated `PHP` worker timeout, or `Switch Editor Loader Method` needed due to server zlib/output-buffer conflict.
2. **Gutenberg "Publishing failed. The response is not a valid JSON response":** Blocked REST API (`/wp-json/wp/v2/`), WAF `403` false positive on post HTML/script content, or stale permalinks.

## Exact Verification & Fix Steps
Raise PHP memory safely in `wp-config.php` and flush Elementor CSS via WP-CLI:
```php
define( 'WP_MEMORY_LIMIT', '256M' );
define( 'WP_MAX_MEMORY_LIMIT', '512M' );
```
```bash
wp elementor flush-css
wp rewrite flush --hard
```
For Gutenberg JSON errors: open DevTools -> Network, inspect the `POST /wp-json/wp/v2/posts/...` status (`403` indicates WAF/security rule or nonce expiry; `500` indicates PHP fatal in `wp-content/debug.log`; `404` requires flushing permalinks).
Always keep **EOSITE AssetTrim** (`/open-source/`) disabled inside `/wp-admin/` and Elementor preview (`?elementor-preview=`) so editor scripts are never dequeued.
