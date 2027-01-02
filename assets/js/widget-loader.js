(() => {
  'use strict';
  const cfg = window.eositeHaiaConfig || {};
  const host = document.getElementById('eosite-haia-root');
  if (!host || host.shadowRoot) return;

  const shadow = host.attachShadow({ mode: 'open' });
  const pos = 'right';

  const detectSurface = () => {
    if (cfg.themeMode === 'light' || cfg.themeMode === 'dark') return cfg.themeMode;
    const de = document.documentElement;
    const attr = (de.getAttribute('data-theme') || document.body.getAttribute('data-theme') || '').toLowerCase();
    if (attr === 'light' || de.classList.contains('light-theme') || document.body.classList.contains('light-theme')) {
      return 'light';
    }
    const bg = getComputedStyle(document.body).backgroundColor || '';
    const m = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/i);
    if (m) {
      const lum = (0.299 * +m[1] + 0.587 * +m[2] + 0.114 * +m[3]) / 255;
      if (lum > 0.62) return 'light';
    }
    return 'dark';
  };

  const syncHostState = () => {
    host.setAttribute('data-surface', detectSurface());
    const b = document.body;
    const isMob = window.innerWidth <= 768;
    const sticky = document.getElementById('eosite-mobile-sticky-bar');
    const barOpen = isMob && Boolean((b && b.classList.contains('eosite-mob-bar-open')) || (sticky && sticky.classList.contains('is-visible') && !sticky.hasAttribute('hidden')));
    host.classList.toggle('haia-above-bar', barOpen);
    host.classList.remove('haia-above-scroll');
    if (isMob && btn) {
      const bw = Math.ceil(btn.getBoundingClientRect().width || 0);
      if (bw > 40) document.documentElement.style.setProperty('--haia-mob-w', `${bw}px`);
    }

    const drawer = document.querySelector('.offcanvas-drawer.open');
    const modal = document.getElementById('eosite-consent-modal');
    const hide = Boolean(
      drawer ||
      (b && (b.classList.contains('offcanvas-active') || b.classList.contains('sprint-drawer-active'))) ||
      (modal && !modal.hasAttribute('hidden'))
    );
    host.style.display = hide ? 'none' : '';

    // A7: measure visible cookie consent banner height without hiding it.
    const banner = document.getElementById('eosite-consent-banner') || document.querySelector('.eosite-consent-banner, [class*="cookie-banner"], [id*="cookie-banner"]');
    let bannerOffset = 0;
    if (banner && !banner.hasAttribute('hidden')) {
      const cs = getComputedStyle(banner);
      if (cs.display !== 'none' && cs.visibility !== 'hidden') {
        const rect = banner.getBoundingClientRect();
        if (rect.height > 10 && rect.bottom > window.innerHeight - 360) {
          bannerOffset = Math.ceil(window.innerHeight - rect.top + 12);
        }
      }
    }
    host.style.setProperty('--cookie-banner-h', `${Math.max(0, bannerOffset)}px`);
  };

  const style = document.createElement('style');
  style.textContent = `
    :host {
      --haia-bg: var(--bg-surface, #0a1026);
      --haia-card: var(--bg-card, rgba(15, 23, 52, 0.86));
      --haia-card-el: rgba(12, 18, 42, 0.92);
      --haia-border: rgba(167, 139, 250, 0.36);
      --haia-focus: var(--border-focus, rgba(139, 92, 246, 0.68));
      --haia-text: var(--text-primary, #f8fafc);
      --haia-muted: var(--text-muted, #a6b4cc);
      --haia-indigo: var(--accent-indigo, #818cf8);
      --haia-purple: var(--accent-purple, #a78bfa);
      --haia-emerald: var(--accent-emerald, #10b981);
      --haia-grad: var(--grad-vibrant, linear-gradient(135deg, #f472b6 0%, #c084fc 50%, #a5b4fc 100%));
      --haia-font: var(--font-sans, 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);
      --haia-mono: var(--font-mono, 'JetBrains Mono', monospace);
      --haia-shadow: 0 10px 26px rgba(2, 6, 23, 0.65), inset 0 1px 0 rgba(255, 255, 255, 0.12);
      position: fixed;
      ${pos}: calc(1.5rem + env(safe-area-inset-right, 0px));
      bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px) + var(--cookie-banner-h, 0px));
      z-index: 9995;
      font-family: var(--haia-font);
      color: var(--haia-text);
      pointer-events: none;
      transition: bottom 0.25s cubic-bezier(0.16, 1, 0.3, 1);
    }
    :host([data-surface="light"]) {
      --haia-bg: rgba(255, 255, 255, 0.96);
      --haia-card: rgba(248, 250, 252, 0.96);
      --haia-card-el: rgba(255, 255, 255, 0.95);
      --haia-border: rgba(99, 102, 241, 0.28);
      --haia-text: #0f172a;
      --haia-muted: #475569;
      --haia-shadow: 0 14px 32px -8px rgba(15, 23, 42, 0.2);
    }
    .haia-launcher {
      display: inline-flex; align-items: center; gap: 0.48rem;
      height: 40px; min-height: 40px; padding: 0 0.85rem 0 0.68rem;
      box-sizing: border-box;
      border-radius: var(--radius-pill, 9999px);
      border: 1px solid var(--haia-border);
      background: var(--haia-card-el);
      color: var(--haia-text);
      font: 700 0.82rem/1 var(--haia-font);
      letter-spacing: -0.01em;
      cursor: pointer;
      pointer-events: auto;
      touch-action: manipulation;
      user-select: none;
      -webkit-tap-highlight-color: transparent;
      box-shadow: var(--haia-shadow);
      backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
      transition: transform 0.18s ease, border-color 0.18s ease;
    }
    .haia-launcher * { pointer-events: none; }
    .haia-launcher:hover, .haia-launcher:focus-visible {
      transform: translateY(-2px); border-color: var(--haia-focus); outline: none;
    }
    .haia-dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: var(--haia-grad); box-shadow: 0 0 10px var(--haia-purple);
      flex-shrink: 0;
    }
    .haia-label { white-space: nowrap; }
    .haia-badge {
      font: 700 0.66rem/1 var(--haia-mono); color: #e9d5ff;
      padding: 0.22rem 0.42rem; border-radius: 999px;
      background: linear-gradient(135deg, rgba(168, 85, 247, 0.28), rgba(99, 102, 241, 0.28));
      border: 1px solid rgba(192, 132, 252, 0.42);
      letter-spacing: 0.02em;
    }
    :host([data-surface="light"]) .haia-badge {
      color: #6d28d9;
      background: rgba(139, 92, 246, 0.12);
    }
    @media (max-width: 768px) {
      :host {
        left: auto !important;
        right: calc(0.7rem + env(safe-area-inset-right, 0px)) !important;
        bottom: calc(0.95rem + env(safe-area-inset-bottom, 0px) + var(--cookie-banner-h, 0px)) !important;
      }
      :host(.haia-above-bar) {
        bottom: calc(4.05rem + env(safe-area-inset-bottom, 0px) + var(--cookie-banner-h, 0px)) !important;
      }
      .haia-launcher {
        height: 32px; min-height: 32px; padding: 0 0.62rem 0 0.5rem;
        gap: 0.34rem; font-size: 0.73rem;
      }
      .haia-dot { width: 6px; height: 6px; }
      .haia-badge { font-size: 0.58rem; padding: 0.16rem 0.34rem; }
    }
  `;

  const btn = document.createElement('button');
  btn.type = 'button';
  btn.className = 'haia-launcher';
  btn.setAttribute('aria-label', `${cfg.botName || 'EO-Pilot'} AI — ${cfg.botSubtitle || 'Instant Docs & Tool Assistant'}`);
  btn.setAttribute('aria-expanded', 'false');

  const dot = document.createElement('span');
  dot.className = 'haia-dot';
  dot.setAttribute('aria-hidden', 'true');

  const label = document.createElement('span');
  label.className = 'haia-label';
  label.textContent = cfg.botName || 'EO-Pilot';

  const badge = document.createElement('span');
  badge.className = 'haia-badge';
  badge.textContent = '✦AI';

  btn.append(dot, label, badge);
  shadow.append(style, btn);

  let appPromise = null;
  let wantOpen = false;
  const bootApp = (openAfter) => {
    if (openAfter) wantOpen = true;
    if (!appPromise) {
      appPromise = new Promise((resolve, reject) => {
        if (!cfg.appScriptUrl) return reject(new Error('Missing appScriptUrl'));
        const s = document.createElement('script');
        s.src = cfg.appScriptUrl;
        s.async = true;
        s.onload = () => resolve(window.EositeHaiaApp);
        s.onerror = reject;
        document.head.appendChild(s);
      });
    }
    appPromise.then((app) => {
      if (app && typeof app.mount === 'function') {
        app.mount({ host, shadow, launcher: btn, cfg, openAfter: wantOpen });
      }
    }).catch(() => {});
  };

  btn.addEventListener('click', () => {
    if (window.EositeHaiaApp && window.EositeHaiaApp.mounted) return;
    bootApp(true);
  });
  btn.addEventListener('pointerenter', () => bootApp(false), { once: true });
  btn.addEventListener('focus', () => bootApp(false), { once: true });

  syncHostState();
  new MutationObserver(syncHostState).observe(document.documentElement, {
    attributes: true, attributeFilter: ['data-theme', 'class']
  });
  if (document.body) {
    new MutationObserver(syncHostState).observe(document.body, {
      attributes: true, attributeFilter: ['data-theme', 'class']
    });
  }
  const scrollTarget = document.getElementById('scroll-to-top') || document.querySelector('.scroll-to-top');
  if (scrollTarget) {
    new MutationObserver(syncHostState).observe(scrollTarget, {
      attributes: true, attributeFilter: ['class']
    });
  }
  const stickyTarget = document.getElementById('eosite-mobile-sticky-bar');
  if (stickyTarget) {
    new MutationObserver(syncHostState).observe(stickyTarget, {
      attributes: true, attributeFilter: ['class', 'hidden']
    });
  }
  const consentBanner = document.getElementById('eosite-consent-banner');
  if (consentBanner) {
    new MutationObserver(syncHostState).observe(consentBanner, {
      attributes: true, attributeFilter: ['class', 'hidden', 'style']
    });
  }
  setTimeout(syncHostState, 600);
  setTimeout(syncHostState, 1800);
  window.addEventListener('resize', syncHostState, { passive: true });
  window.addEventListener('scroll', syncHostState, { passive: true });
  if (sessionStorage.getItem('eosite_haia_open') === '1') {
    if ('requestIdleCallback' in window) requestIdleCallback(() => bootApp(true), { timeout: 1800 });
    else setTimeout(() => bootApp(true), 400);
  }
})();