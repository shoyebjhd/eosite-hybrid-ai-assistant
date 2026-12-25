---
title: Next.js, React Hydration & Shopify Speed / Bug Troubleshooting
url: https://eosite.com/tools/speed-audit/
tags: nextjs, next.js, react, hydration, mismatch, shopify, liquid, javascript, cors, ssr, isr, api, bundle
---

## Exact Non-WordPress Stack Fixes
1. **React Hydration Mismatch (#418 / #425):** Caused by server-rendered HTML differing from first client pass (`Date.now()`, `window`, browser-only extensions). Guard client-only values inside `useEffect` state instead of conditional initial JSX.
2. **Next.js High TTFB / Stale Data:** Avoid `cookies()` or `headers()` in root layouts unless required (forces dynamic SSR per request instead of static/ISR). Set explicit `revalidate` intervals or route segment caching.
3. **CORS Error on Frontend `fetch()`:** Never add `Access-Control-Allow-Origin: *` alongside `Access-Control-Allow-Credentials: true`. Whitelist the exact HTTPS frontend origin and respond to `OPTIONS` preflight with `204`.
4. **Shopify Slow LCP:** Remove app-injected sync `<script>` tags from `theme.liquid` `<head>`, preload the hero product `<img>` (`image_tag` with `fetchpriority: 'high'`), and defer below-the-fold review widgets.

## Verification
Inspect live CORS headers, TTFB, TLS, and Core Web Vitals via https://eosite.com/tools/speed-audit/.