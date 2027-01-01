window.ERP = (() => {
  const csrf = () =>
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  const currency = () =>
    document.querySelector('meta[name="erp-currency"]')?.getAttribute('content') || '৳';

  const esc = (val) =>
    String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');

  const money = (amount, sym = currency()) => {
    const n = Number(amount || 0);
    return `${sym} ${n.toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })}`;
  };

  const todayIso = () => new Date().toISOString().slice(0, 10);

  const computeDiscount = (gross, type, val) => {
    const g = Math.max(0, Number(gross || 0));
    const v = Math.max(0, Number(val || 0));
    if (type === 'percent') {
      return Number(Math.min(g, (g * v) / 100).toFixed(2));
    }
    return Number(Math.min(g, v).toFixed(2));
  };

  const toast = (message, tone = 'success') => {
    const root = document.getElementById('erp-toast-root');
    if (!root) return;
    const el = document.createElement('div');
    el.className = `erp-toast erp-toast-${tone}`;
    el.setAttribute('role', 'status');
    el.textContent = message;
    root.appendChild(el);
    setTimeout(() => el.remove(), 3600);
  };

  const firstError = (err, fallback = 'Request failed.') => {
    if (err?.errors) {
      const vals = Object.values(err.errors).flat();
      if (vals.length) return String(vals[0]);
    }
    return err?.message || fallback;
  };

  const flattenErrors = (err) => {
    const out = {};
    if (err?.errors) {
      for (const [k, v] of Object.entries(err.errors)) {
        if (Array.isArray(v) && v.length) out[k] = String(v[0]);
      }
    }
    return out;
  };

  const CLIENT_CACHE_PREFIX = 'erp_gc_';
  const CLIENT_CACHEABLE = /^\/api\/v1\/(catalog\/lookups|accounting\/accounts|parties\?type=(customer|supplier)$)/;
  const pageCache = new Map();
  let pageAbort = new AbortController();
  let navSeq = 0;
  let isNavigating = false;

  const pageSignal = () => pageAbort.signal;

  const clearClientCache = () => {
    pageCache.clear();
    try {
      for (let i = sessionStorage.length - 1; i >= 0; i -= 1) {
        const k = sessionStorage.key(i);
        if (k && k.startsWith(CLIENT_CACHE_PREFIX)) sessionStorage.removeItem(k);
      }
    } catch {}
  };

  const api = async (path, options = {}) => {
    const method = (options.method || 'GET').toUpperCase();
    const useCache = method === 'GET' && !options.noCache && CLIENT_CACHEABLE.test(path);
    if (useCache) {
      try {
        const raw = sessionStorage.getItem(CLIENT_CACHE_PREFIX + path);
        if (raw) {
          const parsed = JSON.parse(raw);
          if (parsed && parsed.exp > Date.now()) return parsed.data;
        }
      } catch {}
    }

    const headers = {
      Accept: 'application/json',
      ...(method !== 'GET' ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() } : {}),
      ...(options.headers || {}),
    };
    const res = await fetch(path, {
      method,
      credentials: 'same-origin',
      headers,
      body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    });
    const payload = await res.json().catch(() => ({ success: false, message: 'Server error' }));
    if (res.status === 401 && !path.startsWith('/session/')) {
      clearClientCache();
      window.location.reload();
      throw payload;
    }
    if (!res.ok) {
      throw { status: res.status, ...payload };
    }
    if (method !== 'GET') {
      clearClientCache();
    } else if (useCache) {
      try {
        sessionStorage.setItem(
          CLIENT_CACHE_PREFIX + path,
          JSON.stringify({ exp: Date.now() + 45_000, data: payload }),
        );
      } catch {}
    }
    return payload;
  };

  const emptyStateHtml = (title, description, actionHtml = '') => `
    <div class="erp-empty">
      <div class="erp-empty-icon">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
      </div>
      <p style="margin:0;font-weight:600;color:var(--text-main);font-size:0.85rem;">${esc(title)}</p>
      <p class="font-small" style="margin:0;color:var(--text-muted);font-size:0.75rem;max-width:26rem;">${esc(description)}</p>
      ${actionHtml ? `<div style="margin-top:0.5rem;">${actionHtml}</div>` : ''}
    </div>`;

  const errorStateHtml = (title, description, retryId = '') => `
    <div class="erp-error" role="alert">
      <p style="margin:0;font-weight:600;color:#be123c;font-size:0.85rem;">${esc(title || 'Failed to load data')}</p>
      <p class="font-small" style="margin:0;color:#e11d48;font-size:0.75rem;max-width:26rem;">${esc(description || 'The server did not respond as expected. Try again.')}</p>
      ${retryId ? `<button type="button" id="${esc(retryId)}" class="erp-btn erp-btn-secondary erp-btn-sm" style="margin-top:0.45rem;">Retry</button>` : ''}
    </div>`;

  const openModal = (id) => {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
  };

  const closeModal = (id) => {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
  };

  const startNavProgress = (clickedLink = null) => {
    document.getElementById('erp-nav-progress')?.classList.add('active');
    const content = document.getElementById('erp-page-content');
    const skel = document.getElementById('erp-nav-skeleton');
    if (content && skel) {
      content.classList.add('hidden');
      skel.classList.remove('hidden');
      skel.setAttribute('aria-hidden', 'false');
    } else {
      document.querySelector('.erp-main')?.classList.add('erp-page-fading');
    }
    if (clickedLink) {
      if (clickedLink.classList.contains('erp-nav-link')) {
        document.querySelectorAll('.erp-nav-link.active').forEach((el) => el.classList.remove('active'));
        clickedLink.classList.add('active');
      } else if (clickedLink.classList.contains('erp-quick-pill')) {
        document.querySelectorAll('.erp-quick-pill.active').forEach((el) => el.classList.remove('active'));
        clickedLink.classList.add('active');
      }
    }
  };

  const stopNavProgress = () => {
    document.getElementById('erp-nav-progress')?.classList.remove('active');
    const skel = document.getElementById('erp-nav-skeleton');
    if (skel) {
      skel.classList.add('hidden');
      skel.setAttribute('aria-hidden', 'true');
    }
    document.getElementById('erp-page-content')?.classList.remove('hidden');
    document.querySelector('.erp-main')?.classList.remove('erp-page-fading');
  };

  const skeletonTable = (rows = 5, cols = 5) => `
    <div class="erp-table-wrap" aria-busy="true" aria-label="Loading records">
      <table class="erp-table">
        <thead><tr>${Array.from({ length: cols }, () => '<th><div class="erp-skel" style="height:0.65rem;width:4.5rem;"></div></th>').join('')}</tr></thead>
        <tbody>${Array.from({ length: rows }, () => `<tr>${Array.from({ length: cols }, (_, idx) => `<td><div class="erp-skel" style="height:0.75rem;width:${idx === 0 ? '85%' : '60%'};"></div></td>`).join('')}</tr>`).join('')}</tbody>
      </table>
    </div>`;

  const skeletonCards = (count = 8) => `
    <div class="pos-product-grid" aria-busy="true" aria-label="Loading catalog">
      ${Array.from({ length: count }, () => `
        <div class="erp-skel-card">
          <div class="erp-skel" style="height:0.6rem;width:40%;"></div>
          <div class="erp-skel" style="height:0.85rem;width:88%;"></div>
          <div class="erp-skel" style="height:0.65rem;width:65%;"></div>
          <div style="display:flex;justify-content:space-between;margin-top:0.35rem;">
            <div class="erp-skel" style="height:0.85rem;width:38%;"></div>
            <div class="erp-skel" style="height:0.85rem;width:28%;"></div>
          </div>
        </div>`).join('')}
    </div>`;

  const withLoading = async (btn, fn, loadingLabel = null) => {
    if (!btn) return fn();
    const prevHtml = btn.innerHTML;
    const prevDisabled = btn.disabled;
    btn.disabled = true;
    btn.innerHTML = `<span class="erp-spinner" aria-hidden="true"></span>${loadingLabel ? ` <span>${esc(loadingLabel)}</span>` : ` <span>${prevHtml}</span>`}`;
    try {
      return await fn();
    } finally {
      btn.disabled = prevDisabled;
      btn.innerHTML = prevHtml;
    }
  };

  const initShell = () => {
    // Theme toggle
    const applyThemeLabel = () => {
      const dark = document.documentElement.classList.contains('dark');
      const label = document.getElementById('erp-theme-label');
      if (label) label.textContent = dark ? 'Light' : 'Dark';
    };
    applyThemeLabel();

    document.getElementById('erp-theme-btn')?.addEventListener('click', () => {
      const isDark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('erp-theme', isDark ? 'dark' : 'light');
      applyThemeLabel();
    });

    // Sidebar collapse
    const sidebar = document.getElementById('erp-desktop-sidebar');
    if (sidebar && localStorage.getItem('erp-sidebar') === 'collapsed') {
      sidebar.classList.add('collapsed');
    }
    document.getElementById('erp-sidebar-toggle')?.addEventListener('click', () => {
      if (!sidebar) return;
      const collapsed = sidebar.classList.toggle('collapsed');
      localStorage.setItem('erp-sidebar', collapsed ? 'collapsed' : 'expanded');
    });

    // Mobile drawer (with aria-expanded, body scroll lock & Escape close)
    const drawer = document.getElementById('erp-mobile-drawer');
    const mobileOpenBtn = document.getElementById('erp-mobile-open');
    const setDrawerOpen = (open) => {
      if (!drawer) return;
      drawer.classList.toggle('open', open);
      mobileOpenBtn?.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.style.overflow = open ? 'hidden' : '';
    };
    mobileOpenBtn?.addEventListener('click', () => setDrawerOpen(true));
    document.getElementById('erp-mobile-close')?.addEventListener('click', () => setDrawerOpen(false));
    drawer?.querySelector('.erp-mobile-backdrop')?.addEventListener('click', () => setDrawerOpen(false));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && drawer?.classList.contains('open')) setDrawerOpen(false);
    });

    // Sign out
    document.querySelectorAll('[data-erp-logout]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        setDrawerOpen(false);
        clearClientCache();
        try {
          sessionStorage.setItem('erp_logged_out', '1');
          localStorage.setItem('erp_logout_ts', String(Date.now()));
        } catch {}
        startNavProgress();
        try {
          await api('/session/logout', { method: 'POST' });
        } catch {}
        window.location.replace('/');
      });
    });

    // Guard against mobile/desktop Back button restoring an authenticated page from BFCache after logout
    const verifySessionOrRedirect = async () => {
      if (!document.getElementById('erp-page-content')) return;
      document.documentElement.style.visibility = 'hidden';
      try {
        const res = await fetch('/session/check', {
          credentials: 'same-origin',
          cache: 'no-store',
          headers: { Accept: 'application/json' },
        });
        const payload = await res.json().catch(() => null);
        if (!res.ok || !payload?.data?.authenticated) {
          clearClientCache();
          window.location.replace('/');
          return;
        }
        try { sessionStorage.removeItem('erp_logged_out'); } catch {}
        document.documentElement.style.visibility = '';
      } catch {
        window.location.replace('/');
      }
    };

    if (document.getElementById('erp-page-content')) {
      let flaggedOut = false;
      try { flaggedOut = sessionStorage.getItem('erp_logged_out') === '1'; } catch {}
      const navEntry = performance.getEntriesByType?.('navigation')?.[0];
      if (flaggedOut || navEntry?.type === 'back_forward') {
        verifySessionOrRedirect();
      }
      window.addEventListener('storage', (e) => {
        if (e.key === 'erp_logout_ts') verifySessionOrRedirect();
      });
    }

    // Modal close buttons / backdrop (delegated so PJAX-swapped modals work automatically)
    document.addEventListener('click', (e) => {
      const target = e.target;
      if (!(target instanceof Element)) return;
      const closeBtn = target.closest('[data-modal-close]');
      if (closeBtn) {
        closeModal(closeBtn.getAttribute('data-modal-close'));
        return;
      }
      if (target.classList.contains('erp-modal-backdrop')) {
        target.classList.remove('open');
      }
    });

    const normalizeHref = (raw) => {
      try {
        const u = new URL(raw, window.location.origin);
        if (u.origin !== window.location.origin) return null;
        return u.pathname + u.search;
      } catch {
        return null;
      }
    };

    const syncNavState = (href) => {
      const targetPath = new URL(href, window.location.origin).pathname;
      document.querySelectorAll('.erp-nav-link').forEach((el) => {
        const elPath = new URL(el.getAttribute('href') || '/', window.location.origin).pathname;
        const active = elPath === targetPath;
        el.classList.toggle('active', active);
        el.setAttribute('aria-current', active ? 'page' : 'false');
      });
      document.querySelectorAll('a.erp-quick-pill[href]').forEach((el) => {
        const elPath = new URL(el.getAttribute('href') || '/', window.location.origin).pathname;
        const active = elPath === targetPath;
        el.classList.toggle('active', active);
        if (active) el.setAttribute('aria-current', 'page');
        else el.removeAttribute('aria-current');
      });
    };

    const fetchPageHtml = (href) => {
      const now = Date.now();
      const cached = pageCache.get(href);
      if (cached && cached.exp > now) return cached;

      const entry = { exp: now + 60_000, html: null, promise: null };
      entry.promise = fetch(href, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'X-ERP-PJAX': '1', Accept: 'text/html' },
      })
        .then(async (res) => {
          const ct = res.headers.get('content-type') || '';
          if (!res.ok || res.redirected || !ct.includes('text/html')) {
            pageCache.delete(href);
            return null;
          }
          const text = await res.text();
          entry.html = text;
          return text;
        })
        .catch(() => {
          pageCache.delete(href);
          return null;
        });

      pageCache.set(href, entry);
      return entry;
    };

    const navigateTo = async (href, push = true, clickedLink = null) => {
      const seq = ++navSeq;
      isNavigating = true;
      const entry = fetchPageHtml(href);
      if (entry.html === null) {
        startNavProgress(clickedLink);
      }
      syncNavState(href);

      const html = entry.html !== null ? entry.html : await entry.promise;
      if (seq !== navSeq) return;
      isNavigating = false;
      if (!html) {
        window.location.href = href;
        return;
      }

      const doc = new DOMParser().parseFromString(html, 'text/html');
      const nextContent = doc.getElementById('erp-page-content');
      const curContent = document.getElementById('erp-page-content');
      if (!nextContent || !curContent) {
        window.location.replace(href);
        return;
      }

      pageAbort.abort();
      pageAbort = new AbortController();

      const nextCsrf = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
      if (nextCsrf) {
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', nextCsrf);
      }

      if (push && window.location.pathname + window.location.search !== href) {
        window.history.pushState({ pjax: true, href }, '', href);
      }

      document.title = doc.title || document.title;
      curContent.innerHTML = nextContent.innerHTML;
      syncNavState(href);
      stopNavProgress();
      window.scrollTo({ top: 0, behavior: 'instant' });

      const scriptRoot = document.getElementById('erp-page-scripts');
      const nextScripts = doc.getElementById('erp-page-scripts');
      if (scriptRoot) {
        scriptRoot.innerHTML = '';
        if (nextScripts) {
          nextScripts.querySelectorAll('script').forEach((oldScript) => {
            const s = document.createElement('script');
            s.textContent = oldScript.textContent || '';
            scriptRoot.appendChild(s);
          });
        }
      }
    };

    // Hover-intent prefetch (65ms debounce so brushing across links doesn't flood requests)
    let hoverTimer = null;
    document.addEventListener('pointerenter', (e) => {
      const link = e.target instanceof Element ? e.target.closest('.erp-shell a[href^="/"]') : null;
      if (!link) return;
      const href = normalizeHref(link.getAttribute('href') || '');
      if (!href || href === window.location.pathname + window.location.search || pageCache.has(href)) return;
      clearTimeout(hoverTimer);
      hoverTimer = setTimeout(() => {
        if (!isNavigating) fetchPageHtml(href);
      }, 65);
    }, true);
    document.addEventListener('pointerleave', (e) => {
      if (e.target instanceof Element && e.target.closest('.erp-shell a[href^="/"]')) {
        clearTimeout(hoverTimer);
      }
    }, true);

    // Gently pre-warm top visible ERP routes during idle time (never competes with active clicks)
    const scheduleWarmup = () => {
      if (navigator.connection?.saveData || !document.getElementById('erp-page-content')) return;
      const candidates = ['/pos', '/sales', '/products', '/inventory'];
      const visible = candidates.filter((path) => {
        if (path === window.location.pathname) return false;
        return !!document.querySelector(`#erp-desktop-sidebar a.erp-nav-link[href="${path}"]`);
      });
      let i = 0;
      const next = () => {
        if (i >= visible.length || document.visibilityState === 'hidden') return;
        if (isNavigating) {
          setTimeout(next, 600);
          return;
        }
        const href = visible[i++];
        if (pageCache.has(href)) {
          next();
          return;
        }
        const entry = fetchPageHtml(href);
        Promise.resolve(entry?.promise).finally(() => {
          setTimeout(next, 400);
        });
      };
      if (typeof window.requestIdleCallback === 'function') {
        window.requestIdleCallback(() => next(), { timeout: 2500 });
      } else {
        setTimeout(next, 1500);
      }
    };
    setTimeout(scheduleWarmup, 1200);

    // SPA-style soft navigation for internal ERP links
    document.addEventListener('click', (e) => {
      const link = e.target instanceof Element ? e.target.closest('a[href]') : null;
      if (!link) return;
      const rawHref = link.getAttribute('href') || '';
      if (
        e.metaKey ||
        e.ctrlKey ||
        e.shiftKey ||
        e.altKey ||
        e.button !== 0 ||
        link.target === '_blank' ||
        link.hasAttribute('download') ||
        rawHref.startsWith('#') ||
        rawHref.startsWith('javascript:')
      ) {
        return;
      }
      const href = normalizeHref(rawHref);
      if (!href || !document.getElementById('erp-page-content')) {
        startNavProgress(link);
        return;
      }
      e.preventDefault();
      clearTimeout(hoverTimer);
      setDrawerOpen(false);
      navigateTo(href, true, link);
    });

    window.addEventListener('popstate', () => {
      let flaggedOut = false;
      try { flaggedOut = sessionStorage.getItem('erp_logged_out') === '1'; } catch {}
      if (flaggedOut) {
        clearClientCache();
        window.location.replace('/');
        return;
      }
      const href = window.location.pathname + window.location.search;
      if (document.getElementById('erp-page-content')) {
        navigateTo(href, false, null);
      } else {
        window.location.reload();
      }
    });
    window.addEventListener('pageshow', (e) => {
      stopNavProgress();
      let flaggedOut = false;
      try { flaggedOut = sessionStorage.getItem('erp_logged_out') === '1'; } catch {}
      const navEntry = performance.getEntriesByType?.('navigation')?.[0];
      if (document.getElementById('erp-page-content') && (e.persisted || flaggedOut || navEntry?.type === 'back_forward')) {
        verifySessionOrRedirect();
      } else if (!document.getElementById('erp-page-content') && e.persisted) {
        window.location.reload();
      }
    });
  };

  const initTabs = (rootSelector, onChange) => {
    const root = document.querySelector(rootSelector);
    if (!root) return { setTab: () => {} };
    const buttons = [...root.querySelectorAll('[role="tab"]')];
    const panels = [...document.querySelectorAll('[data-tab-panel]')];

    const setTab = (key) => {
      buttons.forEach((btn) => {
        const active = btn.getAttribute('data-tab') === key;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
        if (active && typeof btn.scrollIntoView === 'function') {
          btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
      });
      panels.forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-tab-panel') !== key);
      });
      if (typeof onChange === 'function') onChange(key);
    };

    buttons.forEach((btn) => {
      btn.addEventListener('click', () => setTab(btn.getAttribute('data-tab')));
    });

    const params = new URLSearchParams(window.location.search);
    const reqTab = params.get('tab');
    const validKeys = buttons.map((b) => b.getAttribute('data-tab'));
    const initial = reqTab && validKeys.includes(reqTab) ? reqTab : validKeys[0];
    if (initial) setTab(initial);

    return { setTab };
  };

  const debounce = (fn, ms = 220) => {
    let t;
    return (...args) => {
      clearTimeout(t);
      t = setTimeout(() => fn(...args), ms);
    };
  };

  document.addEventListener('DOMContentLoaded', initShell);

  return {
    api,
    esc,
    money,
    todayIso,
    computeDiscount,
    toast,
    firstError,
    flattenErrors,
    emptyStateHtml,
    errorStateHtml,
    openModal,
    closeModal,
    startNavProgress,
    stopNavProgress,
    skeletonTable,
    skeletonCards,
    withLoading,
    initTabs,
    debounce,
    pageSignal,
    clearClientCache,
  };
})();
