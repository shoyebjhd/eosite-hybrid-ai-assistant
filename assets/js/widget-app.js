(() => {
  'use strict';

  const SYNONYMS = {
    speed: ['ttfb', 'cwv', 'lcp', 'cls', 'inp', 'tbt', 'pagespeed', 'audit', 'performance', 'fast'],
    ttfb: ['speed', 'latency', 'server', 'audit', 'cache', 'litespeed', 'redis', 'hcdn'],
    cwv: ['core', 'web', 'vitals', 'lcp', 'cls', 'inp', 'pagespeed'],
    lcp: ['cwv', 'speed', 'hero', 'preload', 'avif', 'webp', 'pagespeed'],
    cls: ['cwv', 'layout', 'shift', 'fonts', 'dimensions'],
    inp: ['cwv', 'tbt', 'javascript', 'defer', 'hydration'],
    image: ['avif', 'webp', 'imageforge', 'compression', 'optimize', 'thumbnails', 'imagick'],
    script: ['assettrim', 'js', 'css', 'dequeue', 'bloat', 'unused', 'defer'],
    database: ['autoload', 'wp_options', 'profiler', 'sqlite', 'mysql', 'mariadb', 'wp-config'],
    autoload: ['wp_options', 'database', 'bloat', 'ttfb', 'transients', 'profiler'],
    woocommerce: ['wc', 'checkout', 'cart', 'storeprobe', 'hookwatch', 'webhook', 'hpos', 'action scheduler'],
    hpos: ['woocommerce', 'checkout', 'orders', 'action scheduler', 'storeprobe'],
    security: ['bastion', 'malware', 'firewall', '2fa', 'totp', 'ssl', 'tls', 'csp', '403'],
    ssl: ['tls', 'https', 'mixed content', 'redirect loop', 'err_too_many_redirects', 'hsts', 'cloudflare'],
    redirect: ['err_too_many_redirects', 'redirect loop', '301', 'ssl', 'cloudflare', 'htaccess', 'canonical'],
    seo: ['rankflow', 'schema', 'indexnow', 'redirect', 'noindex', 'robots.txt', 'canonical', 'sitemap', 'llms.txt', 'geo'],
    geo: ['llms.txt', 'llms-full.txt', 'ard.json', 'mcp', 'ai', 'schema', 'markdown'],
    mcp: ['llms', 'llms.txt', 'ard', 'markdown', 'agent', 'discovery', 'geo'],
    email: ['smtp', 'wp_mail', 'spf', 'dkim', 'dmarc', 'deliverability'],
    smtp: ['wp_mail', 'email', 'spf', 'dkim', 'dmarc', 'deliverability'],
    cron: ['wp-cron', 'missed schedule', 'action scheduler', 'admin-ajax', 'cpu'],
    elementor: ['gutenberg', 'editor', 'memory', '403', 'rest', '500'],
    gutenberg: ['block', 'editor', 'rest', 'json', '403', 'elementor'],
    permalink: ['404', 'htaccess', 'rewrite', 'flush'],
    rest: ['api', 'cors', '401', '403', 'nonce', 'json'],
    cors: ['rest', 'headers', 'preflight', 'options', 'origin'],
    php: ['php 8.3', 'fatal', 'typeerror', 'deprecated', 'memory', '500', 'wsod'],
    cache: ['litespeed', 'hcdn', 'redis', 'cloudflare', 'ttfb', 'edgepurge'],
    litespeed: ['hcdn', 'cache', 'redis', 'ttfb', 'cloudflare'],
    pricing: ['cost', 'price', 'sprint', 'retainer', 'hire', 'agency', 'contact'],
    agency: ['partner', 'white-label', 'ireland', 'uk', 'usa', 'australia'],
    '500': ['error', 'fatal', 'wsod', 'white screen', 'critical error', 'php', 'memory', 'debug'],
    '502': ['gateway', 'php-fpm', 'timeout', '504', 'ttfb', 'litespeed'],
    '403': ['forbidden', 'lockout', 'waf', 'rest', 'nonce', 'htaccess'],
    '404': ['permalink', 'htaccess', 'redirect', 'rewrite']
  };

  const COMPLEX_TRIGGERS = [
    'compare', ' vs ', 'versus', 'difference', 'between', 'explain',
    'how to', 'how do', 'how does', 'why ', 'what ', 'who ', 'where ',
    'which ', 'can ', 'could ', 'should ', 'help', 'need ', 'want ',
    'my site', 'my wordpress', 'slow', 'fix', 'broken', 'error', 'tell me',
    'troubleshoot', 'debug', 'diagnose', 'audit', 'step by step', 'recommend',
    'which one', 'best way', '500', '502', '504', '403', '404', 'wsod',
    'white screen', 'critical error', 'timeout', 'smtp', 'wp_mail', 'spf',
    'dkim', 'dmarc', 'cron', 'missed schedule', 'elementor', 'gutenberg',
    'permalink', 'cors', 'mixed content', 'redirect loop',
    'err_too_many_redirects', 'database connection', 'wp-config', 'htaccess',
    'php 8.3', 'litespeed', 'redis', 'hpos', 'cart fragments',
    'action scheduler', 'noindex', 'robots.txt', 'canonical', 'sitemap',
    'schema', 'llms.txt', 'geo', 'lcp', 'cls', 'inp', 'ttfb', 'autoload',
    'ssl', 'malware', '?'
  ];

  const STOPWORDS = new Set([
    'a', 'an', 'the', 'is', 'are', 'was', 'in', 'on', 'at', 'of', 'for', 'to',
    'do', 'you', 'i', 'me', 'my', 'we', 'it', 'what', 'where', 'can', 'does',
    'with', 'about', 'please', 'show', 'find', 'get'
  ]);

  function tokenize(text) {
    const raw = text.toLowerCase().split(/[^a-z0-9._-]+/);
    return [...new Set(raw.filter((t) => t.length >= 2 && !STOPWORDS.has(t)))];
  }

  function expandTokens(tokens) {
    const set = new Set(tokens);
    for (const t of tokens) {
      if (SYNONYMS[t]) SYNONYMS[t].forEach((s) => set.add(s));
      for (const [root, list] of Object.entries(SYNONYMS)) {
        if (list.includes(t)) {
          set.add(root);
          list.forEach((s) => set.add(s));
        }
      }
    }
    return [...set];
  }

  function scoreItem(item, qClean, tokens, expanded) {
    const title = (item.title || '').toLowerCase();
    const summary = (item.summary || '').toLowerCase();
    const url = (item.url || '').toLowerCase();
    const keywords = (Array.isArray(item.keywords) ? item.keywords.join(' ') : '').toLowerCase();
    const chunks = (Array.isArray(item.chunks) ? item.chunks.join(' ') : '').toLowerCase();

    let score = 0;
    if (qClean && title.includes(qClean)) score += 0.55;
    if (qClean && url.includes(qClean.replace(/\s+/g, '-'))) score += 0.35;

    const count = Math.max(1, tokens.length);
    let matchedPrimary = 0;
    for (const tok of tokens) {
      let hit = false;
      if (title.includes(tok)) { score += 0.30 / count; hit = true; }
      if (keywords.includes(tok)) { score += 0.24 / count; hit = true; }
      if (url.includes(tok)) { score += 0.16 / count; hit = true; }
      if (summary.includes(tok)) { score += 0.14 / count; hit = true; }
      if (chunks.includes(tok)) { score += 0.12 / count; hit = true; }
      if (hit) matchedPrimary++;
    }
    if (matchedPrimary === tokens.length && tokens.length > 0) score += 0.22;

    let synHits = 0;
    for (const syn of expanded) {
      if (!tokens.includes(syn) && (title + ' ' + keywords + ' ' + summary).includes(syn)) {
        synHits++;
      }
    }
    score += Math.min(0.18, synHits * 0.045);
    return Math.min(1, score);
  }

  function searchLocalIndex(indexData, query) {
    const items = Array.isArray(indexData && indexData.items) ? indexData.items : [];
    const qClean = query.trim().toLowerCase();
    if (!qClean || items.length === 0) {
      return { topScore: 0, shouldEscalate: true, cards: [] };
    }
    const tokens = tokenize(qClean);
    const expanded = expandTokens(tokens);
    const ranked = items
      .map((item) => ({ item, score: scoreItem(item, qClean, tokens, expanded) }))
      .filter((r) => r.score > 0.08)
      .sort((a, b) => b.score - a.score);

    const topScore = ranked.length ? ranked[0].score : 0;
    const secondScore = ranked.length > 1 ? ranked[1].score : 0;
    const padded = ' ' + qClean + ' ';
    const isComplex = COMPLEX_TRIGGERS.some((trg) => padded.includes(trg));
    const clearHit = topScore >= 0.78 && (topScore - secondScore) >= 0.12 && !isComplex;

    return {
      topScore,
      shouldEscalate: !clearHit,
      cards: ranked.slice(0, 4).map((r) => ({
        id: r.item.id || '',
        kind: r.item.kind || 'page',
        badge: r.item.badge || 'EOSITE',
        title: r.item.title || '',
        url: r.item.url || '',
        summary: r.item.summary || '',
        score: Number(r.score.toFixed(3))
      }))
    };
  }

  function isSafeSameOriginOrHttpsUrl(rawUrl, siteOrigin) {
    try {
      const parsed = new URL(rawUrl, siteOrigin || window.location.origin);
      return parsed.protocol === 'https:' || parsed.protocol === 'http:';
    } catch {
      return false;
    }
  }

  function formatShortUrlLabel(rawUrl, siteOrigin) {
    try {
      const parsed = new URL(rawUrl, siteOrigin || window.location.origin);
      const label = (parsed.hostname.replace(/^www\./, '') + parsed.pathname).replace(/\/$/, '');
      return label.length > 48 ? label.slice(0, 45) + '...' : label;
    } catch {
      return rawUrl.length > 48 ? rawUrl.slice(0, 45) + '...' : rawUrl;
    }
  }

  function appendSafeFormattedLine(parent, lineText, siteOrigin) {
    const tokenRegex = /(\*\*[^*]+\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\)|https?:\/\/[^\s<>()]+|\beosite\.com\/[^\s<>()]+)/g;
    let lastIdx = 0;
    let match;
    while ((match = tokenRegex.exec(lineText)) !== null) {
      if (match.index > lastIdx) {
        parent.appendChild(document.createTextNode(lineText.slice(lastIdx, match.index)));
      }
      const tok = match[0];
      if (tok.startsWith('**') && tok.endsWith('**')) {
        const strong = document.createElement('strong');
        strong.textContent = tok.slice(2, -2);
        parent.appendChild(strong);
      } else if (tok.startsWith('`') && tok.endsWith('`')) {
        const code = document.createElement('code');
        code.textContent = tok.slice(1, -1);
        parent.appendChild(code);
      } else if (tok.startsWith('[')) {
        const m = tok.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
        if (m && isSafeSameOriginOrHttpsUrl(m[2], siteOrigin)) {
          const a = document.createElement('a');
          a.href = m[2];
          a.textContent = m[1];
          a.target = '_self';
          a.rel = 'noopener';
          parent.appendChild(a);
        } else {
          parent.appendChild(document.createTextNode(tok));
        }
      } else {
        const trailingMatch = tok.match(/([.,;:!?]+)$/);
        const trailing = trailingMatch ? trailingMatch[1] : '';
        const rawUrl = trailing ? tok.slice(0, -trailing.length) : tok;
        const href = rawUrl.startsWith('http') ? rawUrl : `https://${rawUrl}`;
        if (isSafeSameOriginOrHttpsUrl(href, siteOrigin)) {
          const a = document.createElement('a');
          a.href = href;
          a.textContent = formatShortUrlLabel(href, siteOrigin);
          a.target = '_self';
          a.rel = 'noopener';
          parent.appendChild(a);
          if (trailing) parent.appendChild(document.createTextNode(trailing));
        } else {
          parent.appendChild(document.createTextNode(tok));
        }
      }
      lastIdx = match.index + tok.length;
    }
    if (lastIdx < lineText.length) {
      parent.appendChild(document.createTextNode(lineText.slice(lastIdx)));
    }
  }

  function appendCodeBlock(container, lines) {
    const wrap = document.createElement('div');
    wrap.className = 'haia-code-wrap';

    const copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'haia-copy-btn';
    copyBtn.setAttribute('aria-label', 'Copy code snippet');
    copyBtn.appendChild(document.createTextNode('Copy'));

    const pre = document.createElement('pre');
    pre.className = 'haia-codeblock';
    const code = document.createElement('code');
    const codeText = lines.join('\n');
    code.appendChild(document.createTextNode(codeText));
    pre.appendChild(code);

    copyBtn.addEventListener('click', async () => {
      try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
          await navigator.clipboard.writeText(codeText);
        } else {
          const ta = document.createElement('textarea');
          ta.value = codeText;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.opacity = '0';
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
        }
        copyBtn.textContent = 'Copied';
        setTimeout(() => { copyBtn.textContent = 'Copy'; }, 1600);
      } catch {
        copyBtn.textContent = 'Failed';
        setTimeout(() => { copyBtn.textContent = 'Copy'; }, 1600);
      }
    });

    wrap.append(copyBtn, pre);
    container.appendChild(wrap);
  }

  function renderSafeRichText(container, text, siteOrigin) {
    const lines = String(text || '').split(/\r?\n/);
    let listEl = null;
    let codeBuf = null;
    for (const rawLine of lines) {
      const trimmed = rawLine.trim();
      if (trimmed.startsWith('```')) {
        listEl = null;
        if (codeBuf === null) {
          codeBuf = [];
        } else {
          appendCodeBlock(container, codeBuf);
          codeBuf = null;
        }
        continue;
      }
      if (codeBuf !== null) {
        codeBuf.push(rawLine);
        continue;
      }
      if (!trimmed) {
        listEl = null;
        continue;
      }
      if (trimmed.startsWith('#### ') || trimmed.startsWith('### ') || trimmed.startsWith('## ')) {
        listEl = null;
        const h = document.createElement('h4');
        h.className = 'haia-subheading';
        appendSafeFormattedLine(h, trimmed.replace(/^#{2,4}\s+/, ''), siteOrigin);
        container.appendChild(h);
      } else if (/^(\-|\*|\d+\.)\s+/.test(trimmed)) {
        const isOrdered = /^\d+\./.test(trimmed);
        const tagName = isOrdered ? 'ol' : 'ul';
        if (!listEl || listEl.tagName.toLowerCase() !== tagName) {
          listEl = document.createElement(tagName);
          listEl.className = 'haia-list';
          container.appendChild(listEl);
        }
        const li = document.createElement('li');
        appendSafeFormattedLine(li, trimmed.replace(/^(\-|\*|\d+\.)\s+/, ''), siteOrigin);
        listEl.appendChild(li);
      } else {
        listEl = null;
        const p = document.createElement('p');
        appendSafeFormattedLine(p, trimmed, siteOrigin);
        container.appendChild(p);
      }
    }
    if (codeBuf !== null && codeBuf.length) {
      appendCodeBlock(container, codeBuf);
    }
  }

  const QUOTE_INTENT_RX = /\b(price|pricing|cost|quote|hire|retainer|sprint|care\s+plan|book|estimate|how\s+much)\b/i;

  function buildFollowUpPrompts(text, cards, lastQuery, apiFollowUps) {
    const normLast = String(lastQuery || '').trim().toLowerCase();
    const out = [];
    const pushUnique = (q) => {
      const clean = String(q || '').trim();
      if (!clean) return;
      const lower = clean.toLowerCase();
      if (lower === normLast) return;
      if (!out.some((x) => x.toLowerCase() === lower)) out.push(clean);
    };

    if (Array.isArray(apiFollowUps) && apiFollowUps.length) {
      for (const q of apiFollowUps) pushUnique(q);
      if (out.length >= 2) return out.slice(0, 2);
    }

    const combined = `${String(lastQuery || '')} ${String(text || '')}`.toLowerCase();
    if (QUOTE_INTENT_RX.test(combined)) {
      pushUnique('What does a sprint include?');
      pushUnique('Get an exact quote');
      pushUnique('How fast is a 24–48h quick fix?');
      return out.slice(0, 2);
    }

    // Derive from returned cards if available.
    if (Array.isArray(cards)) {
      for (const c of cards.slice(0, 2)) {
        if (c && c.title && c.title.length <= 44) {
          pushUnique(`Tell me more about ${c.title}`);
        }
      }
    }

    // Topic-rotated fallback pool.
    const pool = [];
    if (combined.includes('500') || combined.includes('fatal') || combined.includes('php')) {
      pool.push('How do I isolate a crashing plugin with WP-CLI?', 'How do I check PHP fatal logs safely?');
    } else if (combined.includes('woocommerce') || combined.includes('checkout') || combined.includes('hpos')) {
      pool.push('How do I fix wc-ajax cart fragments & HPOS?', 'How do I exclude WooCommerce checkout from cache?');
    } else if (combined.includes('autoload') || combined.includes('wp_options')) {
      pool.push('How do I safely clean expired transients in wp_options?', 'What autoload size slows down TTFB?');
    } else if (combined.includes('smtp') || combined.includes('wp_mail')) {
      pool.push('What SPF, DKIM & DMARC records fix WordPress email?', 'How do I test wp_mail delivery?');
    } else if (combined.includes('ssl') || combined.includes('redirect') || combined.includes('cache')) {
      pool.push('How do I fix ERR_TOO_MANY_REDIRECTS on Cloudflare?', 'How do I verify LiteSpeed edge cache headers?');
    } else {
      pool.push('How do I check origin TTFB, redirects & noindex?', 'How do I improve Core Web Vitals (LCP, CLS, INP)?');
    }

    for (const item of pool) pushUnique(item);
    return out.slice(0, 2);
  }

  window.EositeHaiaApp = {
    mounted: false,
    mount({ host, shadow, launcher, cfg, openAfter }) {
      if (this.mounted) {
        if (openAfter) this.setOpen(true);
        return;
      }
      this.mounted = true;

      const pos = 'right';
      const panelStyle = document.createElement('style');
      panelStyle.textContent = `
        .haia-panel {
          position: fixed; ${pos}: 1.5rem; bottom: calc(4.75rem + var(--cookie-banner-h, 0px));
          width: min(460px, calc(100vw - 2rem));
          max-height: min(650px, calc(100vh - 6.5rem - var(--cookie-banner-h, 0px)));
          display: none; flex-direction: column;
          pointer-events: auto;
          border-radius: var(--radius-lg, 18px);
          border: 1px solid var(--haia-border);
          background: var(--haia-bg);
          color: var(--haia-text);
          box-shadow: var(--haia-shadow);
          backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
          overflow: hidden;
        }
        @media (max-width: 768px) {
          .haia-panel {
            left: auto !important;
            right: calc(0.7rem + env(safe-area-inset-right, 0px)) !important;
            bottom: calc(3.55rem + env(safe-area-inset-bottom, 0px) + var(--cookie-banner-h, 0px)) !important;
            max-height: calc(100vh - 5rem - var(--cookie-banner-h, 0px));
          }
          :host(.haia-above-bar) .haia-panel {
            bottom: calc(6.65rem + env(safe-area-inset-bottom, 0px) + var(--cookie-banner-h, 0px)) !important;
            max-height: calc(100vh - 7.8rem - var(--cookie-banner-h, 0px));
          }
        }
        .haia-panel.open { display: flex; }
        .haia-head {
          display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
          padding: 0.9rem 1rem;
          border-bottom: 1px solid var(--haia-border);
          background: var(--haia-card);
        }
        .haia-title-wrap { display: flex; align-items: center; gap: 0.65rem; min-width: 0; }
        .haia-title { font: 700 0.95rem/1.2 var(--haia-font); margin: 0; }
        .haia-sub { font: 500 0.72rem/1.2 var(--haia-font); color: var(--haia-muted); margin-top: 2px; }
        .haia-head-btns { display: flex; align-items: center; gap: 0.35rem; }
        .haia-icon-btn {
          min-width: 34px; min-height: 34px; padding: 0 0.5rem;
          border-radius: var(--radius-sm, 8px);
          border: 1px solid var(--haia-border);
          background: transparent; color: var(--haia-muted);
          font: 600 0.75rem/1 var(--haia-font); cursor: pointer;
        }
        .haia-icon-btn:hover { color: var(--haia-text); border-color: var(--haia-focus); }
        .haia-body {
          flex: 1; overflow-y: auto; padding: 0.9rem; display: flex; flex-direction: column; gap: 0.75rem;
        }
        .haia-msg { display: flex; flex-direction: column; gap: 0.45rem; max-width: 94%; }
        .haia-msg.user { align-self: flex-end; align-items: flex-end; }
        .haia-msg.bot { align-self: flex-start; }
        .haia-bubble {
          padding: 0.7rem 0.85rem; border-radius: 14px;
          font: 400 0.85rem/1.5 var(--haia-font);
          border: 1px solid var(--haia-border);
          background: var(--haia-card);
        }
        .haia-msg.user .haia-bubble {
          background: linear-gradient(135deg, rgba(129, 140, 248, 0.25), rgba(192, 132, 252, 0.22));
          border-color: var(--haia-focus);
        }
        .haia-bubble p { margin: 0 0 0.45rem; }
        .haia-bubble p:last-child { margin-bottom: 0; }
        .haia-bubble code {
          font-family: var(--haia-mono); font-size: 0.78rem;
          padding: 0.1rem 0.3rem; border-radius: 4px;
          background: rgba(148, 163, 184, 0.16);
        }
        .haia-code-wrap {
          position: relative; margin: 0.45rem 0;
        }
        .haia-copy-btn {
          position: absolute; top: 0.35rem; right: 0.35rem; z-index: 2;
          padding: 0.2rem 0.48rem; border-radius: 6px;
          border: 1px solid var(--haia-border);
          background: rgba(15, 23, 42, 0.88); color: #e2e8f0;
          font: 600 0.66rem/1.1 var(--haia-mono); cursor: pointer;
        }
        .haia-copy-btn:hover { border-color: var(--haia-focus); color: #ffffff; }
        .haia-codeblock {
          margin: 0; padding: 1.75rem 0.72rem 0.62rem;
          border-radius: 10px; border: 1px solid var(--haia-border);
          background: rgba(5, 8, 22, 0.85); color: #e2e8f0;
          overflow-x: auto; font: 400 0.74rem/1.45 var(--haia-mono);
        }
        .haia-codeblock code {
          background: transparent; padding: 0; font-size: inherit;
        }
        .haia-bubble a { color: var(--haia-indigo); text-decoration: underline; }
        .haia-subheading {
          font: 700 0.85rem/1.3 var(--haia-font); color: var(--haia-purple);
          margin: 0.6rem 0 0.28rem;
        }
        .haia-subheading:first-child { margin-top: 0; }
        .haia-list { margin: 0.25rem 0 0.45rem; padding-left: 1.2rem; }
        .haia-list li { margin-bottom: 0.25rem; }
        .haia-meta {
          font: 500 0.68rem/1.2 var(--haia-mono); color: var(--haia-muted);
          display: flex; align-items: center; gap: 0.45rem;
        }
        .haia-tier-tag {
          padding: 0.14rem 0.42rem; border-radius: 999px;
          background: rgba(16, 185, 129, 0.14); color: var(--haia-emerald);
          border: 1px solid rgba(16, 185, 129, 0.28);
        }
        .haia-tier-tag.ai {
          background: rgba(167, 139, 250, 0.15); color: var(--haia-purple);
          border-color: rgba(167, 139, 250, 0.32);
        }
        .haia-cards { display: flex; flex-direction: column; gap: 0.4rem; width: 100%; }
        .haia-card-link {
          display: flex; align-items: center; justify-content: space-between; gap: 0.6rem;
          text-decoration: none; color: inherit;
          padding: 0.52rem 0.72rem; border-radius: var(--radius-md, 12px);
          border: 1px solid var(--haia-border); background: var(--haia-card-el);
          transition: border-color 0.16s ease, transform 0.16s ease;
        }
        .haia-card-link:hover { border-color: var(--haia-focus); transform: translateY(-1px); }
        .haia-card-main { display: flex; flex-direction: column; gap: 0.18rem; min-width: 0; }
        .haia-card-badge {
          display: inline-block; font: 600 0.62rem/1 var(--haia-mono);
          color: var(--haia-indigo); letter-spacing: 0.04em;
        }
        .haia-card-title { font: 600 0.8rem/1.3 var(--haia-font); display: block; }
        .haia-card-arrow { color: var(--haia-muted); font: 600 0.85rem/1 var(--haia-font); flex-shrink: 0; }
        .haia-starters { display: flex; flex-wrap: wrap; gap: 0.4rem; }
        .haia-chip {
          text-align: left; padding: 0.42rem 0.65rem; border-radius: 999px;
          border: 1px solid var(--haia-border); background: var(--haia-card);
          color: var(--haia-text); font: 500 0.74rem/1.25 var(--haia-font); cursor: pointer;
        }
        .haia-chip:hover { border-color: var(--haia-focus); }
        .haia-ask-ai, .haia-retry-btn {
          align-self: flex-start; margin-top: 0.2rem;
          padding: 0.34rem 0.65rem; border-radius: 999px;
          border: 1px solid var(--haia-focus); background: rgba(139, 92, 246, 0.14);
          color: var(--haia-text); font: 600 0.72rem/1.2 var(--haia-font); cursor: pointer;
        }
        .haia-followups {
          display: flex; flex-wrap: wrap; gap: 0.35rem; margin-top: 0.15rem;
        }
        .haia-cta-card {
          display: flex; flex-wrap: wrap; align-items: center; gap: 0.45rem;
          padding: 0.6rem 0.72rem; border-radius: var(--radius-md, 12px);
          border: 1px solid var(--haia-focus);
          background: linear-gradient(135deg, rgba(129, 140, 248, 0.14), rgba(192, 132, 252, 0.12));
          width: 100%; box-sizing: border-box;
        }
        .haia-cta-primary {
          display: inline-flex; align-items: center; justify-content: center;
          padding: 0.42rem 0.75rem; border-radius: 999px;
          background: var(--haia-grad); color: #050816; text-decoration: none;
          font: 700 0.76rem/1.2 var(--haia-font);
        }
        .haia-cta-secondary {
          display: inline-flex; align-items: center; justify-content: center;
          padding: 0.4rem 0.7rem; border-radius: 999px;
          border: 1px solid var(--haia-border); background: var(--haia-card-el);
          color: var(--haia-text); text-decoration: none;
          font: 600 0.74rem/1.2 var(--haia-font);
        }
        .haia-cta-secondary:hover { border-color: var(--haia-focus); }
        .haia-followup-chip {
          text-align: left; padding: 0.32rem 0.58rem; border-radius: 999px;
          border: 1px solid var(--haia-border); background: var(--haia-card);
          color: var(--haia-muted); font: 500 0.7rem/1.2 var(--haia-font); cursor: pointer;
        }
        .haia-followup-chip:hover { color: var(--haia-text); border-color: var(--haia-focus); }
        .haia-foot {
          display: flex; align-items: center; gap: 0.45rem;
          padding: 0.7rem 0.85rem; border-top: 1px solid var(--haia-border);
          background: var(--haia-card);
        }
        .haia-hp { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; }
        .haia-input {
          flex: 1; min-width: 0; min-height: 40px; max-height: 118px;
          padding: 0.52rem 0.75rem; resize: none; overflow-y: auto;
          border-radius: var(--radius-md, 12px);
          border: 1px solid var(--haia-border); background: var(--haia-bg);
          color: var(--haia-text); font: 400 0.84rem/1.38 var(--haia-font);
        }
        .haia-input:focus { outline: none; border-color: var(--haia-focus); }
        .haia-send {
          min-height: 40px; padding: 0 0.9rem; border: none;
          border-radius: var(--radius-md, 12px);
          background: var(--haia-grad); color: #050816;
          font: 700 0.82rem/1 var(--haia-font); cursor: pointer;
        }
        .haia-send:disabled { opacity: 0.55; cursor: not-allowed; }
        .haia-attach-btn {
          min-width: 38px; min-height: 40px; padding: 0;
          display: inline-flex; align-items: center; justify-content: center;
          border-radius: var(--radius-md, 12px);
          border: 1px solid var(--haia-border); background: var(--haia-bg);
          color: var(--haia-muted); font: 600 0.9rem/1 var(--haia-font); cursor: pointer;
          flex-shrink: 0;
        }
        .haia-attach-btn:hover { color: var(--haia-text); border-color: var(--haia-focus); }
        .haia-file-input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
        .haia-preview {
          display: flex; align-items: center; gap: 0.5rem;
          padding: 0.45rem 0.85rem; border-top: 1px solid var(--haia-border);
          background: var(--haia-card); font: 500 0.72rem/1.2 var(--haia-mono); color: var(--haia-muted);
        }
        .haia-preview[hidden] { display: none; }
        .haia-preview img {
          width: 40px; height: 40px; object-fit: cover; border-radius: 6px;
          border: 1px solid var(--haia-border); flex-shrink: 0;
        }
        .haia-preview-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .haia-preview-rm {
          border: 1px solid var(--haia-border); background: transparent; color: var(--haia-muted);
          border-radius: 6px; padding: 0.18rem 0.45rem; cursor: pointer; font: 600 0.7rem/1 var(--haia-font);
        }
        .haia-preview-rm:hover { color: var(--haia-text); border-color: var(--haia-focus); }
        .haia-msg-img {
          display: block; max-width: 220px; max-height: 150px; object-fit: cover;
          border-radius: 8px; margin-bottom: 0.35rem; border: 1px solid var(--haia-border);
        }
      `;

      const panel = document.createElement('section');
      panel.className = 'haia-panel';
      panel.setAttribute('role', 'dialog');
      panel.setAttribute('aria-label', cfg.botName || 'EO-Pilot');

      const head = document.createElement('header');
      head.className = 'haia-head';
      const titleWrap = document.createElement('div');
      titleWrap.className = 'haia-title-wrap';
      const hDot = document.createElement('span');
      hDot.className = 'haia-dot';
      hDot.setAttribute('aria-hidden', 'true');
      const titles = document.createElement('div');
      const hTitle = document.createElement('h2');
      hTitle.className = 'haia-title';
      hTitle.textContent = cfg.botName || 'EO-Pilot';
      const hSub = document.createElement('div');
      hSub.className = 'haia-sub';
      hSub.textContent = cfg.botSubtitle || 'Instant Docs & Tool Assistant';
      titles.append(hTitle, hSub);
      titleWrap.append(hDot, titles);

      const headBtns = document.createElement('div');
      headBtns.className = 'haia-head-btns';
      const resetBtn = document.createElement('button');
      resetBtn.type = 'button';
      resetBtn.className = 'haia-icon-btn';
      resetBtn.textContent = 'New';
      resetBtn.title = 'Start new chat';
      const closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'haia-icon-btn';
      closeBtn.textContent = '×';
      closeBtn.setAttribute('aria-label', 'Close assistant');
      headBtns.append(resetBtn, closeBtn);
      head.append(titleWrap, headBtns);

      const body = document.createElement('div');
      body.className = 'haia-body';
      body.setAttribute('aria-live', 'polite');

      const previewBar = document.createElement('div');
      previewBar.className = 'haia-preview';
      previewBar.hidden = true;
      const previewThumb = document.createElement('img');
      previewThumb.alt = 'Attached screenshot preview';
      const previewName = document.createElement('span');
      previewName.className = 'haia-preview-name';
      const previewRm = document.createElement('button');
      previewRm.type = 'button';
      previewRm.className = 'haia-preview-rm';
      previewRm.textContent = 'Remove';
      previewBar.append(previewThumb, previewName, previewRm);

      const form = document.createElement('form');
      form.className = 'haia-foot';
      const hp = document.createElement('input');
      hp.type = 'text';
      hp.tabIndex = -1;
      hp.autocomplete = 'off';
      hp.className = 'haia-hp';
      const fileInput = document.createElement('input');
      fileInput.type = 'file';
      fileInput.accept = 'image/jpeg,image/png,image/webp';
      fileInput.className = 'haia-file-input';
      const attachBtn = document.createElement('button');
      attachBtn.type = 'button';
      attachBtn.className = 'haia-attach-btn';
      attachBtn.title = 'Attach error or DevTools screenshot (or Ctrl+V paste)';
      attachBtn.setAttribute('aria-label', 'Attach screenshot image');
      attachBtn.textContent = '📎';
      attachBtn.addEventListener('click', () => fileInput.click());

      const input = document.createElement('textarea');
      input.rows = 1;
      input.className = 'haia-input';
      input.maxLength = 3000;
      input.placeholder = `Ask ${cfg.botName || 'EO-Pilot'} or paste a screenshot...`;
      const autoResizeInput = () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(118, Math.max(40, input.scrollHeight))}px`;
      };
      input.addEventListener('input', autoResizeInput);
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
          e.preventDefault();
          form.requestSubmit();
        }
      });
      const sendBtn = document.createElement('button');
      sendBtn.type = 'submit';
      sendBtn.className = 'haia-send';
      sendBtn.textContent = 'Ask';
      form.append(hp, fileInput, attachBtn, input, sendBtn);

      panel.append(head, body, previewBar, form);
      shadow.append(panelStyle, panel);

      const INDEX_KEY = `eosite_haia_idx_${cfg.indexEtag || '1'}`;
      const CHAT_KEY = 'eosite_haia_chat_v1';
      const MAX_IMG_EDGE = 1200;
      const MAX_IMG_BYTES = 750000;
      const REQUEST_TIMEOUT_MS = 25000;
      let indexCache = null;
      let history = [];
      let busy = false;
      let stagedImage = null;

      const clearStagedImage = () => {
        stagedImage = null;
        fileInput.value = '';
        previewBar.hidden = true;
        previewThumb.removeAttribute('src');
        previewName.textContent = '';
      };
      previewRm.addEventListener('click', clearStagedImage);

      const compressAndStageImage = (file) => {
        if (!file || !/^image\/(jpeg|png|webp)$/i.test(file.type || '')) {
          appendMessage({ role: 'assistant', text: 'Please attach a JPEG, PNG, or WebP screenshot.', tierTag: 'Image Validation' }, true);
          return;
        }
        if (file.size > 15 * 1024 * 1024) {
          appendMessage({ role: 'assistant', text: 'Screenshot is too large (>15 MB). Please choose a smaller image.', tierTag: 'Image Validation' }, true);
          return;
        }
        const reader = new FileReader();
        reader.onload = () => {
          const img = new Image();
          img.onload = () => {
            const w = img.naturalWidth || img.width;
            const h = img.naturalHeight || img.height;
            if (!w || !h) return;
            const scale = Math.min(1, MAX_IMG_EDGE / Math.max(w, h));
            const tw = Math.max(1, Math.round(w * scale));
            const th = Math.max(1, Math.round(h * scale));
            const canvas = document.createElement('canvas');
            canvas.width = tw;
            canvas.height = th;
            const ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.drawImage(img, 0, 0, tw, th);
            let chosen = null;
            for (const q of [0.82, 0.65, 0.5]) {
              const dataUrl = canvas.toDataURL('image/jpeg', q);
              const comma = dataUrl.indexOf(',');
              const b64 = comma >= 0 ? dataUrl.slice(comma + 1) : '';
              if (Math.floor(b64.length * 0.75) <= MAX_IMG_BYTES) {
                chosen = { mimeType: 'image/jpeg', data: b64, dataUrl, name: file.name || 'screenshot.jpg', w: tw, h: th };
                break;
              }
            }
            if (!chosen) {
              appendMessage({ role: 'assistant', text: 'Screenshot remained too large after compression. Try cropping to the error message.', tierTag: 'Image Validation' }, true);
              return;
            }
            stagedImage = chosen;
            previewThumb.src = chosen.dataUrl;
            previewName.textContent = `${chosen.name} (${chosen.w}x${chosen.h})`;
            previewBar.hidden = false;
          };
          img.src = String(reader.result || '');
        };
        reader.readAsDataURL(file);
      };

      fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files[0]) compressAndStageImage(fileInput.files[0]);
      });
      input.addEventListener('paste', (e) => {
        const items = e.clipboardData && e.clipboardData.items;
        if (!items) return;
        for (const it of items) {
          if (it.kind === 'file' && /^image\/(jpeg|png|webp)$/i.test(it.type)) {
            const f = it.getAsFile();
            if (f) {
              compressAndStageImage(f);
              break;
            }
          }
        }
      });

      const loadIndex = async () => {
        if (indexCache) return indexCache;
        try {
          const cached = sessionStorage.getItem(INDEX_KEY);
          if (cached) {
            indexCache = JSON.parse(cached);
            return indexCache;
          }
        } catch {}
        try {
          const res = await fetch(cfg.indexUrl, { credentials: 'same-origin' });
          if (res.ok) {
            indexCache = await res.json();
            try { sessionStorage.setItem(INDEX_KEY, JSON.stringify(indexCache)); } catch {}
          }
        } catch {}
        return indexCache;
      };

      const saveHistory = () => {
        try { sessionStorage.setItem(CHAT_KEY, JSON.stringify(history.slice(-10))); } catch {}
      };

      const appendMessage = (entry, skipSave) => {
        const msg = document.createElement('div');
        msg.className = `haia-msg ${entry.role === 'user' ? 'user' : 'bot'}`;

        const bubble = document.createElement('div');
        bubble.className = 'haia-bubble';
        if (entry.role === 'user') {
          if (entry.imageDataUrl) {
            const imgEl = document.createElement('img');
            imgEl.className = 'haia-msg-img';
            imgEl.src = entry.imageDataUrl;
            imgEl.alt = 'Attached screenshot';
            bubble.appendChild(imgEl);
          }
          const txtEl = document.createElement('div');
          txtEl.textContent = entry.text;
          bubble.appendChild(txtEl);
        } else {
          renderSafeRichText(bubble, entry.text, cfg.siteOrigin);
        }
        msg.appendChild(bubble);

        if (entry.role !== 'user' && entry.tierTag) {
          const meta = document.createElement('div');
          meta.className = 'haia-meta';
          const tag = document.createElement('span');
          tag.className = `haia-tier-tag${entry.isAi ? ' ai' : ''}`;
          tag.appendChild(document.createTextNode(String(entry.tierTag)));
          meta.appendChild(tag);
          msg.appendChild(meta);
        }

        if (entry.role !== 'user' && Array.isArray(entry.cards) && entry.cards.length) {
          const validCards = entry.cards.filter((c) => typeof c.score !== 'number' || c.score >= 0.34);
          const maxCards = entry.isAi ? 2 : 3;
          if (validCards.length) {
            const cardsWrap = document.createElement('div');
            cardsWrap.className = 'haia-cards';
            for (const card of validCards.slice(0, maxCards)) {
            if (!isSafeSameOriginOrHttpsUrl(card.url, cfg.siteOrigin)) continue;
            const link = document.createElement('a');
            link.className = 'haia-card-link';
            link.href = card.url;
            const main = document.createElement('span');
            main.className = 'haia-card-main';
            const cBadge = document.createElement('span');
            cBadge.className = 'haia-card-badge';
            cBadge.textContent = card.badge || 'EOSITE';
            const cTitle = document.createElement('span');
            cTitle.className = 'haia-card-title';
            cTitle.textContent = card.title || '';
            main.append(cBadge, cTitle);
            const arrow = document.createElement('span');
            arrow.className = 'haia-card-arrow';
            arrow.setAttribute('aria-hidden', 'true');
            arrow.textContent = '→';
            link.append(main, arrow);
            cardsWrap.appendChild(link);
            }
            msg.appendChild(cardsWrap);
          }
        }

        if (entry.role !== 'user' && entry.canEscalate && cfg.enableTier2 && entry.origQuery) {
          const escBtn = document.createElement('button');
          escBtn.type = 'button';
          escBtn.className = 'haia-ask-ai';
          escBtn.textContent = 'Synthesize detailed answer with AI';
          escBtn.addEventListener('click', () => {
            escBtn.remove();
            runQuery(entry.origQuery, 'rag', true);
          });
          msg.appendChild(escBtn);
        }

        if (entry.role !== 'user' && entry.retryQuery) {
          const retryBtn = document.createElement('button');
          retryBtn.type = 'button';
          retryBtn.className = 'haia-retry-btn';
          retryBtn.appendChild(document.createTextNode('Retry request'));
          retryBtn.addEventListener('click', () => {
            retryBtn.remove();
            runQuery(entry.retryQuery, entry.retryMode || 'rag', true);
          });
          msg.appendChild(retryBtn);
        }

        if (entry.role !== 'user' && !entry.noCta && QUOTE_INTENT_RX.test(String(entry.origQuery || ''))) {
          const ctaCard = document.createElement('div');
          ctaCard.className = 'haia-cta-card';
          const primaryCta = document.createElement('a');
          primaryCta.className = 'haia-cta-primary';
          primaryCta.href = 'https://eosite.com/contact/?scope=quick-fix';
          primaryCta.textContent = 'Get an exact quote →';
          primaryCta.rel = 'noopener';
          const secondaryCta = document.createElement('a');
          secondaryCta.className = 'haia-cta-secondary';
          secondaryCta.href = 'https://eosite.com/services/';
          secondaryCta.textContent = 'See pricing';
          secondaryCta.rel = 'noopener';
          ctaCard.append(primaryCta, secondaryCta);
          msg.appendChild(ctaCard);
        }

        if (entry.role !== 'user' && !skipSave && !entry.retryQuery && (entry.isAi || entry.showFollowUps)) {
          const followUps = buildFollowUpPrompts(entry.text, entry.cards, entry.origQuery, entry.followUpQuestions);
          if (followUps.length) {
            const fuWrap = document.createElement('div');
            fuWrap.className = 'haia-followups';
            for (const fuText of followUps) {
              const fuBtn = document.createElement('button');
              fuBtn.type = 'button';
              fuBtn.className = 'haia-followup-chip';
              fuBtn.appendChild(document.createTextNode(fuText));
              fuBtn.addEventListener('click', () => runQuery(fuText, 'rag', false));
              fuWrap.appendChild(fuBtn);
            }
            msg.appendChild(fuWrap);
          }
        }

        body.appendChild(msg);
        body.scrollTop = body.scrollHeight;

        if (!skipSave) {
          history.push({
            role: entry.role,
            text: entry.text,
            cards: entry.cards || [],
            tierTag: entry.tierTag || '',
            isAi: Boolean(entry.isAi)
          });
          saveHistory();
        }
        return msg;
      };

      const renderWelcome = () => {
        body.replaceChildren();
        appendMessage({
          role: 'assistant',
          text: cfg.welcomeMessage || 'Ask about our free developer tools, open-source WordPress plugins, or engineering guides.'
        }, true);

        const starters = Array.isArray(cfg.starterPrompts) ? cfg.starterPrompts : [];
        if (starters.length) {
          const wrap = document.createElement('div');
          wrap.className = 'haia-starters';
          for (const prompt of starters) {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'haia-chip';
            chip.textContent = prompt;
            chip.addEventListener('click', () => runQuery(prompt, 'auto', false));
            wrap.appendChild(chip);
          }
          body.appendChild(wrap);
        }
      };

      const fetchChatWithRetry = async (payload) => {
        const doFetch = async () => {
          const ctrl = typeof AbortController === 'function' ? new AbortController() : null;
          const tId = ctrl ? setTimeout(() => ctrl.abort(), REQUEST_TIMEOUT_MS) : 0;
          try {
            return await fetch(`${cfg.restUrl}/chat`, {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify(payload),
              signal: ctrl ? ctrl.signal : undefined
            });
          } finally {
            if (tId) clearTimeout(tId);
          }
        };

        let res;
        try {
          res = await doFetch();
          if (!res.ok && [500, 502, 503, 504].includes(res.status)) {
            await new Promise((r) => setTimeout(r, 600));
            res = await doFetch();
          }
          return res;
        } catch (err) {
          await new Promise((r) => setTimeout(r, 600));
          return await doFetch();
        }
      };

      const runQuery = async (rawQuery, forcedMode, skipUserEcho) => {
        const img = stagedImage;
        const q = String(rawQuery || '').trim() || (img ? 'Analyze this WordPress or DevTools screenshot and list the root cause and fix steps.' : '');
        if (q.length < 2 || busy) return;

        if (!skipUserEcho) {
          appendMessage({ role: 'user', text: q, imageDataUrl: img ? img.dataUrl : '' }, false);
        }
        input.value = '';
        autoResizeInput();
        clearStagedImage();
        busy = true;
        sendBtn.disabled = true;

        try {
          const idx = await loadIndex();
          const local = idx ? searchLocalIndex(idx, q) : { topScore: 0, shouldEscalate: true, cards: [] };

          if (!img && forcedMode !== 'rag' && idx && !local.shouldEscalate && local.cards.length) {
            const top = local.cards[0];
            appendMessage({
              role: 'assistant',
              text: `**${top.title}** — ${top.summary}`,
              cards: local.cards,
              tierTag: 'Instant answer',
              isAi: false,
              canEscalate: true,
              origQuery: q
            }, false);
            return;
          }

          const loadingNode = appendMessage({
            role: 'assistant',
            text: img ? 'Analyzing screenshot...' : 'Thinking...',
            cards: [],
            isAi: true
          }, true);

          const payload = {
            query: q,
            mode: img ? 'rag' : (forcedMode || 'auto'),
            token: cfg.publicToken || '',
            hp: hp.value || '',
            history: history.slice(-4).map((h) => ({ role: h.role, content: h.text }))
          };
          if (img) {
            payload.image = { mimeType: img.mimeType, data: img.data };
          }

          const res = await fetchChatWithRetry(payload);

          loadingNode.remove();
          if (!res.ok && res.status >= 500) {
            throw new Error(`HTTP ${res.status}`);
          }
          const data = await res.json();
          const isAi = Boolean(data.is_ai || data.status === 'tier2_ai');
          const tag = isAi ? (cfg.botName || 'EO-Pilot') : 'Instant answer';

          appendMessage({
            role: 'assistant',
            text: data.answer || data.message || 'Here are the closest EOSITE resources:',
            cards: Array.isArray(data.cards) && data.cards.length ? data.cards : [],
            tierTag: tag,
            isAi,
            noCta: Boolean(data.no_cta),
            showFollowUps: isAi && !data.no_cta,
            followUpQuestions: Array.isArray(data.followUpQuestions) ? data.followUpQuestions : [],
            origQuery: q,
            retryQuery: data.rate_limited ? q : '',
            retryMode: forcedMode || 'rag'
          }, false);
        } catch {
          const staleLoader = body.querySelector('.haia-msg.bot:last-child');
          if (staleLoader && (staleLoader.textContent === 'Thinking...' || staleLoader.textContent === 'Analyzing screenshot...')) staleLoader.remove();
          appendMessage({
            role: 'assistant',
            text: 'Unable to reach the AI synthesis endpoint right now. You can retry or try a keyword query for instant local results.',
            tierTag: 'Transient Error',
            isAi: false,
            retryQuery: q,
            retryMode: forcedMode || 'rag'
          }, false);
        } finally {
          busy = false;
          sendBtn.disabled = false;
          input.focus();
        }
      };

      this.setOpen = (open) => {
        panel.classList.toggle('open', open);
        launcher.setAttribute('aria-expanded', open ? 'true' : 'false');
        try { sessionStorage.setItem('eosite_haia_open', open ? '1' : '0'); } catch {}
        if (open) {
          loadIndex();
          setTimeout(() => input.focus(), 40);
        }
      };

      launcher.addEventListener('click', () => this.setOpen(!panel.classList.contains('open')));
      closeBtn.addEventListener('click', () => this.setOpen(false));
      resetBtn.addEventListener('click', () => {
        history = [];
        try { sessionStorage.removeItem(CHAT_KEY); } catch {}
        renderWelcome();
      });
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        runQuery(input.value, 'auto', false);
      });
      shadow.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && panel.classList.contains('open')) {
          this.setOpen(false);
          launcher.focus();
        }
      });

      try {
        const saved = JSON.parse(sessionStorage.getItem(CHAT_KEY) || '[]');
        if (Array.isArray(saved) && saved.length) {
          history = saved;
          saved.forEach((m) => appendMessage(m, true));
        } else {
          renderWelcome();
        }
      } catch {
        renderWelcome();
      }

      if (openAfter) this.setOpen(true);
    }
  };
})();