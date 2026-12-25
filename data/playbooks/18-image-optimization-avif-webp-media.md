---
title: WordPress Image Optimization — AVIF, WebP, Missing Thumbnails & Imagick Limits
url: https://eosite.com/open-source/
tags: image, avif, webp, thumbnails, regenerate, imagick, gd, memory, imageforge, lcp, media
---

## Missing Thumbnails & ImageMagick Errors
1. **HTTP Error / Failed Upload on Large Photos:** Caused by PHP `upload_max_filesize`, `post_max_size`, or ImageMagick memory/thread exhaustion (`MAGICK_THREAD_LIMIT`). WordPress 5.3+ downscales >2560px uploads, but huge PNGs/TIFFs still spike RAM.
2. **Broken `srcset` / Missing Sizes After Theme Switch:** Regenerate intermediate thumbnails cleanly via WP-CLI:
```bash
wp media regenerate --only-missing --yes
```

## Local AVIF & WebP Conversion Without Cloud Fees
Verify GD/Imagick AVIF & WebP support and avoid paid SaaS credit caps:
```bash
php -r "print_r(gd_info());"
```
Use **EOSITE ImageForge** (`/open-source/`) for zero-cloud local AVIF & WebP conversion via native GD/Imagick with automatic `<picture>` fallback, explicit `width`/`height` attributes (`0.000` CLS), and `fetchpriority="high"` on the hero LCP image.
Check oversized image payloads live at https://eosite.com/tools/speed-audit/.
