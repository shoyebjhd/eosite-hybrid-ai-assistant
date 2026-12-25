---
title: Technical SEO & GEO — Canonicals, Noindex, Robots.txt, Sitemaps, Schema & llms.txt
url: https://eosite.com/tools/schema-generator/
tags: seo, geo, google search console, gsc, crawled not indexed, canonical, noindex, robots.txt, sitemap, schema, json-ld, indexnow, llms.txt, rankflow, seopress, mcp
---

## Solving "Crawled - Currently Not Indexed" & Noindex Traps
1. **Accidental `noindex` or `robots.txt` Blocks:** Check `Settings -> Reading -> Discourage search engines` (`blog_public`), `X-Robots-Tag` HTTP headers, and `<meta name="robots">` tags. Remember: blocking a URL in `robots.txt` prevents crawlers from seeing `noindex` or `<link rel="canonical">`.
2. **Thin/Duplicate URL Variants:** Enforce consistent trailing slashes, self-referencing `<link rel="canonical">`, and canonicalize `?replytocom=` / UTM query URLs.
3. **Unified JSON-LD `@graph`:** Never output competing `Organization` or `WebSite` blocks across theme + SEO plugins; link entities via `@id` anchors.

## GEO (`llms.txt`, `ard.json`) & Instant Re-Indexing
Publish clean machine-readable `/llms.txt`, `/llms-full.txt`, and `/.well-known/ard.json` feeds via **EOSITE Agent Discovery for MCP** (`/open-source/`), submit updated canonicals via **IndexNow**, and validate schema at https://eosite.com/tools/schema-generator/.
