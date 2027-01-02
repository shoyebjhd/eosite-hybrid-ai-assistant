=== EOSITE Hybrid AI Assistant ===
Contributors: abdullahalshoyeb
Tags: ai chatbot, rag search, cloudflare workers ai, mcp, knowledge base
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat hybrid AI assistant ("EOSITE Core") combining instant local JSON & MCP retrieval with free-tier Cloudflare Workers AI / Gemini fallback.

== Description ==

**EOSITE Hybrid AI Assistant** powers **EOSITE Core** (*Instant Docs & Tool Assistant*), a two-tier hybrid RAG chatbot designed to answer live visitor questions without mandatory paid API costs or frontend bloat.

* **Tier 1 — Instant Local & MCP Retrieval (0ms AI Latency, $0 Cost):** Builds a compact `eosite-knowledge-index.json` catalog across WordPress posts, pages, case studies, custom FAQs, registered engineering tools, and MCP discovery data. Direct matches immediately display clickable resource cards and summaries with zero LLM calls.
* **Tier 2 — Free Serverless AI RAG Fallback:** When comparisons, troubleshooting, or synthesis are needed, WordPress hydrates only the Top 3 canonical context chunks server-side and forwards an HMAC-SHA256 signed request to your Cloudflare Workers AI proxy (`@cf/meta/llama-3.2-3b-instruct` / `@cf/google/gemma-7b-it`) or optional Google AI Studio (`gemini-2.5-flash-lite`).
* **Shadow DOM & Theme Token Sync:** Encapsulates widget styles inside an open `ShadowRoot` while inheriting active theme CSS custom properties cleanly with `0.000` CLS and `< 2.5 KB` deferred boot overhead.

== External services ==

* **Tier 1 (Default Local Mode):** Executes 100% locally in the visitor's browser and on your WordPress origin with zero external HTTP requests and zero personal data collection.
* **Cloudflare Workers AI Proxy (Optional Tier 2):** When configured by the site administrator, WordPress sends only sanitized visitor questions, up to 2 short prior turns, and the Top 3 public knowledge chunks via HMAC-signed HTTPS POST to the site owner's Cloudflare Worker (`*.workers.dev`). Cloudflare Privacy Policy: https://www.cloudflare.com/privacypolicy/
* **Google AI Studio Gemini API (Optional Tier 2 Fallback):** When enabled as a fallback key, anonymized RAG prompts are sent via HTTPS POST to `generativelanguage.googleapis.com`. Google Privacy Policy: https://policies.google.com/privacy

== Installation ==

1. Upload the `eosite-hybrid-ai-assistant` folder to `/wp-content/plugins/` and activate it.
2. Open **Settings -> EOSITE Core AI** and click **Rebuild Knowledge Index**.
3. Optionally configure your Cloudflare Worker URL and HMAC proxy secret (or define `EOSITE_HAIA_WORKER_URL` and `EOSITE_HAIA_PROXY_SECRET` in `wp-config.php`).

== Changelog ==

= 1.2.2 =
* Hardened EOSITE pricing consistency across playbook 10, Gemini fallback prompt, Worker prompt, and `detect_answer_defect()` so sprints are strictly `$149–$499` and any invented dollar range (such as `$299–$499`) is rejected and regenerated.

= 1.2.1 =
* Added published EOSITE pricing ranges to playbook 10 and Gemini/Worker prompts with deterministic pricing, unverified-claim, and timeframe defect guards (A1, A3, A6).
* Added lead-capture CTA card for pricing/quote/hire queries, clickable bare-URL linkification, context-aware follow-up chips, visitor-friendly labels (stripping internal provider/model/tier jargon), and cookie-banner height offset (A2, A4, A5, A6, A7).

= 1.1.0 =
* Expanded server-only troubleshooting vault to 20 WordPress, WooCommerce, Hostinger hCDN/LiteSpeed, DNS, SMTP, REST/CORS, and WCAG 2.2 runbooks.
* Added tag-preserving query/output sanitization, Gemini 2.5+ thought-part filtering, CF Worker truncation/stack-contradiction fallback, and 5-hop SSRF-safe live URL diagnostic probing.
* Added version-gated auto-upgrade cache/index rebuild hook and enhanced widget UX (tier badge, 1-click code Copy, Retry button, and diagnostic follow-up chips).

= 1.0.0 =
* Initial release of EOSITE Hybrid AI Assistant ("EOSITE Core") with two-tier hybrid RAG retrieval, Shadow DOM widget, Cloudflare Workers AI proxy, WP-CLI tools, and security rate limits.