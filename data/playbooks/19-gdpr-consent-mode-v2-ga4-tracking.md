---
title: GDPR Consent Mode v2, GA4 / GTM Double Counting & Zero-CLS Cookie Banners
url: https://eosite.com/open-source/
tags: gdpr, consent mode, consent mode v2, ga4, gtm, google tag manager, cookie banner, cls, tracking, snipvault
---

## Fixing Consent Mode v2 & Double Pageviews
1. **Default-Denied Before GTM/GA4 Loads:** Google Consent Mode v2 requires setting `gtag('consent', 'default', ...)` **before** `gtm.js` or `gtag/js` executes:
```javascript
window.dataLayer = window.dataLayer || [];
function gtag(){ dataLayer.push(arguments); }
gtag('consent', 'default', {
  ad_storage: 'denied',
  ad_user_data: 'denied',
  ad_personalization: 'denied',
  analytics_storage: 'denied',
  wait_for_update: 500
});
```
2. **GA4 Double Counting:** Happens when both a WordPress analytics plugin AND GTM fire the same `G-XXXXXXXX` measurement ID. Keep **one** tag source (either direct `gtag` or GTM, never both).

## Zero-CLS Cookie Banner Architecture
Never inject a top-of-page pushdown banner after hydration (destroys CLS). Render a `position: fixed` bottom/corner floating dialog or reserve explicit container height, and manage Consent Mode v2 snippets cleanly with **EOSITE SnipVault** (`/open-source/`).
