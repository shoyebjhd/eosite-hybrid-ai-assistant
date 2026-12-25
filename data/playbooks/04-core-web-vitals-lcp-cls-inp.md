---
title: Core Web Vitals Architecture — Fixing LCP, CLS & INP Without Bloat
url: https://eosite.com/tools/speed-audit/
tags: cwv, core web vitals, lcp, cls, inp, tbt, pagespeed, fonts, preload, fetchpriority, render blocking, dequeue
---

## Exact Core Web Vitals Remediation
1. **Slow LCP (> 2.5s):** Never lazy-load the above-the-fold hero image! Add `fetchpriority="high"` and `loading="eager"`, preload local `.woff2` fonts, and eliminate render-blocking theme CSS.
2. **CLS (> 0.1):** Always declare explicit `width` and `height` HTML attributes on every image/SVG, reserve containers for cookie banners/widgets (`0.000` CLS), and match fallback font metrics (`size-adjust`, `ascent-override`).
3. **High INP (> 200ms) / TBT:** Defer non-critical scripts (`strategy => 'defer'`), break long synchronous JS tasks, and dequeue unused plugin scripts on pages that do not use them.

## Production WordPress Hero Preload & Defer Pattern
```php
add_filter( 'wp_get_attachment_image_attributes', static function ( array $attr, $attachment, $size ): array {
	if ( is_front_page() && ( $attr['class'] ?? '' ) && str_contains( $attr['class'], 'hero-img' ) ) {
		$attr['fetchpriority'] = 'high';
		$attr['loading']       = 'eager';
		$attr['decoding']      = 'sync';
	}
	return $attr;
}, 10, 3 );
```

## Verification
Run live 40-point origin TTFB & CWV checks at https://eosite.com/tools/speed-audit/ and use **EOSITE AssetTrim** + **ImageForge** (`/open-source/`).