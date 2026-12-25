---
title: WooCommerce HPOS, Slow Checkout, Cart Fragments & Webhook Troubleshooting
url: https://eosite.com/tools/wc-webhook-inspector/
tags: woocommerce, checkout, cart, cart fragments, hpos, webhook, hmac, action scheduler, slow, order, payment, ajax, ttfb, redis, litespeed, hcdn
---

## Common WooCommerce Checkout & TTFB Bottlenecks
1. **Slow Checkout / Cart Fragments:** `wc-ajax=get_refreshed_fragments` fires uncached `admin-ajax`/WC AJAX on every page load, while slow third-party payment/shipping/SMTP hooks on `woocommerce_checkout_order_processed` block checkout TTFB.
2. **Action Scheduler Backlog & Legacy Postmeta:** Millions of `complete`/`failed` `actionscheduler_actions` rows or legacy `wp_postmeta` order queries slow checkout DB writes; enable **HPOS** (High-Performance Order Storage) and Redis object caching.
3. **Hostinger hCDN/LiteSpeed Edge Exclusions:** Always bypass edge/page cache on `/cart/`, `/checkout/`, `/my-account/`, `woocommerce_cart_hash`, and `wp_woocommerce_session_*` (never install W3 Total Cache or WP Super Cache on Hostinger LiteSpeed stacks).

## Exact Engineering Fixes
Check WooCommerce Webhook HMAC-SHA256 signatures and clean Action Scheduler via WP-CLI:
```php
$payload   = file_get_contents( 'php://input' );
$signature = $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? '';
$expected  = base64_encode( hash_hmac( 'sha256', $payload, $webhook_secret, true ) );
$valid     = hash_equals( $expected, $signature );
```
```bash
wp action-scheduler clean --batch-size=500
```

## Verification
Verify webhook signatures at https://eosite.com/tools/wc-webhook-inspector/ and monitor live checkout/webhook health with **EOSITE StoreProbe** and **EOSITE HookWatch** (`/open-source/`).
