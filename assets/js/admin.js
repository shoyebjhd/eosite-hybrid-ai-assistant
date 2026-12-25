(() => {
  'use strict';
  const cfg = window.eositeHaiaAdmin || {};
  const rebuildBtn = document.getElementById('haia-rebuild-btn');
  const purgeBtn = document.getElementById('haia-purge-btn');
  const statusEl = document.getElementById('haia-action-status');
  const countEl = document.getElementById('haia-stat-count');
  const etagEl = document.getElementById('haia-stat-etag');
  const testBtn = document.getElementById('haia-test-btn');
  const testQuery = document.getElementById('haia-test-query');
  const testMode = document.getElementById('haia-test-mode');
  const testOut = document.getElementById('haia-test-output');

  const postAdmin = async (path, body) => {
    const res = await fetch(`${cfg.restUrl}${path}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-WP-Nonce': cfg.nonce || ''
      },
      body: JSON.stringify(body || {})
    });
    return res.json();
  };

  if (rebuildBtn) {
    rebuildBtn.addEventListener('click', async () => {
      rebuildBtn.disabled = true;
      if (statusEl) statusEl.textContent = 'Rebuilding knowledge index...';
      try {
        const data = await postAdmin('/admin/rebuild');
        if (countEl && typeof data.count !== 'undefined') countEl.textContent = String(data.count);
        if (etagEl && data.etag) etagEl.textContent = String(data.etag);
        if (statusEl) statusEl.textContent = `Rebuilt ${data.count || 0} items in ${data.duration_ms || 0}ms.`;
      } catch {
        if (statusEl) statusEl.textContent = 'Rebuild request failed.';
      } finally {
        rebuildBtn.disabled = false;
      }
    });
  }

  if (purgeBtn) {
    purgeBtn.addEventListener('click', async () => {
      purgeBtn.disabled = true;
      if (statusEl) statusEl.textContent = 'Purging cached responses...';
      try {
        await postAdmin('/admin/purge');
        if (statusEl) statusEl.textContent = 'Purged response & index caches.';
      } catch {
        if (statusEl) statusEl.textContent = 'Cache purge failed.';
      } finally {
        purgeBtn.disabled = false;
      }
    });
  }

  if (testBtn && testQuery && testOut) {
    testBtn.addEventListener('click', async () => {
      const query = testQuery.value.trim();
      if (query.length < 2) {
        testOut.textContent = 'Enter at least 2 characters to test.';
        return;
      }
      testBtn.disabled = true;
      testOut.textContent = 'Running EOSITE Core hybrid test...';
      try {
        const data = await postAdmin('/admin/test', {
          query,
          mode: testMode ? testMode.value : 'auto'
        });
        testOut.textContent = JSON.stringify(data, null, 2);
      } catch {
        testOut.textContent = 'Sandbox request failed.';
      } finally {
        testBtn.disabled = false;
      }
    });
  }
})();