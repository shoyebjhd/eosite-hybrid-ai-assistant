---
title: Senior WordPress Performance Diagnostic & Optimization Methodology
url: https://eosite.com/tools/speed-audit/
tags: ttfb, diagnose, bottleneck, slow, elementor, woocommerce, wp_options, autoload, dequeue, wp_dequeue_script, 502, staging, rollback, methodology, litespeed, hcdn, redis
---

## 1. Measure Before Changing Anything (Facts vs Hypotheses)
Always isolate network, origin PHP execution, MySQL queries, and external HTTP before touching settings:
```bash
curl -o /dev/null -s -w "dns=%{time_namelookup}s tls=%{time_connect}s ttfb=%{time_starttransfer}s total=%{time_total}s\n" https://example.com/
wp profile stage --url=https://example.com/
wp profile hook wp_head --url=https://example.com/
```
Check Slow Query Log (`SHOW FULL PROCESSLIST;`), PHP-FPM slowlog, and external HTTP calls (`pre_http_request`).

## 2. Hostinger hCDN/LiteSpeed & Selective Dequeueing
On Hostinger LiteSpeed/hCDN stacks, rely on native server edge caching + optional Redis object caching rather than installing W3 Total Cache or WP Super Cache. Dequeue WooCommerce/plugin bloat conditionally with template guards:
```php
add_action( 'wp_enqueue_scripts', static function (): void {
	if ( ! is_woocommerce() && ! is_cart() && ! is_checkout() ) {
		wp_dequeue_style( 'woocommerce-general' );
		wp_dequeue_script( 'wc-cart-fragments' );
	}
}, 99 );
```

## 3. Autoload Hygiene, Staging & Measurable Targets
Audit `wp_options` autoload size first (`ORDER BY LENGTH(option_value) DESC`), snapshot DB (`wp db export`), and test on staging before production deploy. Target: cached TTFB < 100ms, uncached origin TTFB < 300ms, autoload < 300 KB, LCP < 2.5s, INP < 200ms, CLS < 0.05.
