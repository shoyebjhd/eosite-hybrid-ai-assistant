---
title: WordPress REST API 401/403, Nonce Expiry Under Cache & CORS Preflight
url: https://eosite.com/tools/speed-audit/
tags: rest api, wp-json, cors, 401, 403, nonce, cache, application passwords, preflight, options, json
---

## 1. REST API 403 "Cookie check failed" Under Page Cache
WordPress REST nonces (`X-WP-Nonce`) expire every 12–24 hours. If full-page HTML caching (`hCDN` / LiteSpeed) caches a page longer than the nonce lifetime, frontend `fetch()` calls fail with `403 rest_cookie_invalid_nonce`.
- Keep HTML page cache TTL `<= 10 hours` OR use rotating cache-safe HMAC tokens / public stateless endpoints for unauthenticated widgets.
- For server-to-server integrations, authenticate via **Application Passwords** over HTTPS (`Authorization: Basic ...`).

## 2. CORS Preflight (`OPTIONS`) & Credentialed Fetch
Never combine `Access-Control-Allow-Origin: *` with `Access-Control-Allow-Credentials: true` (browsers reject it). Whitelist the exact trusted origin on `rest_pre_serve_request`:
```php
add_filter( 'rest_pre_serve_request', static function ( bool $served ): bool {
	$origin = get_http_origin();
	if ( 'https://app.example.com' === $origin ) {
		header( 'Access-Control-Allow-Origin: https://app.example.com' );
		header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
		header( 'Access-Control-Allow-Headers: Content-Type, Authorization, X-WP-Nonce' );
		header( 'Vary: Origin' );
	}
	return $served;
} );
```
Verify live CORS and HTTP headers at https://eosite.com/tools/speed-audit/.
