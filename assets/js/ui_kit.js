/**
 * Leula Events — Shared UI Kit JS Engine
 * - Light/Dark ThemeToggle (defaults to device setting, persisted in localStorage)
 * - IntersectionObserver Scroll Reveal (staggered 70ms in groups of 4, respects reduced motion)
 * - Popover Dropdowns with Viewport Collision Flip/Shift
 * - Unified FilterBar (debounced search, URL query param sync, chips, result count)
 * - Sortable & Paginated DataTable
 */
(function () {
  'use strict';

  // ------------------------------------------------------------------
  // 0. Theme Engine (Light / Dark, defaults to prefers-color-scheme)
  // ------------------------------------------------------------------
  const THEME_KEY = 'leula_theme';
  function resolveInitialTheme() {
    try {
      const saved = localStorage.getItem(THEME_KEY);
      if (saved === 'dark' || saved === 'light') return saved;
    } catch (e) {}
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      return 'dark';
    }
    return 'light';
  }

  function applyTheme(theme, persist) {
    const t = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', t);
    if (persist) {
      try { localStorage.setItem(THEME_KEY, t); } catch (e) {}
    }
    document.querySelectorAll('[data-ds-theme-toggle]').forEach((btn) => {
      const nextLabel = t === 'dark' ? 'Switch to light mode' : 'Switch to dark mode';
      const lbl = btn.querySelector('[data-ds-theme-label]');
      if (lbl) lbl.textContent = t === 'dark' ? 'Light' : 'Dark';
      btn.setAttribute('title', nextLabel);
      btn.setAttribute('aria-label', nextLabel);
      btn.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
    });
    window.dispatchEvent(new CustomEvent('leula:themechange', { detail: { theme: t } }));
  }

  // Apply immediately before paint
  applyTheme(resolveInitialTheme(), false);

  window.LeulaTheme = {
    get: () => document.documentElement.getAttribute('data-theme') || 'light',
    set: (t) => applyTheme(t, true),
    toggle: () => applyTheme((document.documentElement.getAttribute('data-theme') === 'dark') ? 'light' : 'dark', true)
  };

  // ------------------------------------------------------------------
  // 1. Popover Dropdowns & Body-Portaled Row/Action Menus (Desktop + Mobile Sheet)
  // ------------------------------------------------------------------
  let activePortal = null; // { pop, trigger, menu, placeholder, backdrop }

  function closePortal(restoreFocus) {
    if (!activePortal) return;
    const { pop, trigger, menu, backdrop } = activePortal;
    activePortal = null;

    menu.classList.remove('is-portal-open', 'is-sheet', 'is-flipped-up');
    menu.style.position = '';
    menu.style.top = '';
    menu.style.left = '';
    menu.style.right = '';
    menu.style.bottom = '';
    menu.style.minWidth = '';
    const cancelBtn = menu.querySelector('.ds-sheet-cancel');
    if (cancelBtn) cancelBtn.remove();

    // Return menu node to its owner popover container
    if (pop && menu.parentElement !== pop) {
      pop.appendChild(menu);
    }
    if (backdrop && backdrop.parentElement) {
      backdrop.remove();
    }
    if (pop) pop.classList.remove('is-open');
    if (trigger) {
      trigger.setAttribute('aria-expanded', 'false');
      if (restoreFocus) trigger.focus();
    }
  }

  function positionPortalMenu() {
    if (!activePortal) return;
    const { trigger, menu } = activePortal;
    if (window.innerWidth < 768) return; // mobile uses bottom sheet

    const tr = trigger.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const margin = 8;

    // If the trigger row scrolled completely out of view, close the menu
    if (tr.bottom < 0 || tr.top > vh || tr.right < 0 || tr.left > vw) {
      closePortal(false);
      return;
    }

    const mr = menu.getBoundingClientRect();
    const mw = mr.width || 200;
    const mh = mr.height || 180;

    // Default: open below, right-aligned to the trigger's right edge
    let top = tr.bottom + 6;
    let flipped = false;
    if (top + mh > vh - margin && tr.top - mh - 6 >= margin) {
      top = tr.top - mh - 6;
      flipped = true;
    } else if (top + mh > vh - margin) {
      top = Math.max(margin, vh - mh - margin);
    }

    let left = tr.right - mw;
    if (left < margin) left = margin;
    if (left + mw > vw - margin) left = Math.max(margin, vw - mw - margin);

    menu.classList.toggle('is-flipped-up', flipped);
    menu.style.position = 'fixed';
    menu.style.top = Math.round(top) + 'px';
    menu.style.left = Math.round(left) + 'px';
    menu.style.right = 'auto';
    menu.style.bottom = 'auto';
  }

  function openPortal(pop, trigger) {
    const menu = pop._dsMenu || pop.querySelector('[data-ds-popover-menu]');
    if (!menu) return;
    pop._dsMenu = menu;

    closeAllPopovers(null, false);

    const isMobile = window.innerWidth < 768;
    let backdrop = null;

    if (isMobile) {
      backdrop = document.createElement('div');
      backdrop.className = 'ds-sheet-backdrop';
      backdrop.addEventListener('click', () => closePortal(true));
      document.body.appendChild(backdrop);

      const cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'ds-sheet-cancel';
      cancelBtn.textContent = 'Cancel';
      cancelBtn.addEventListener('click', () => closePortal(true));
      menu.appendChild(cancelBtn);
      menu.classList.add('is-sheet');
    }

    document.body.appendChild(menu);
    pop.classList.add('is-open');
    trigger.setAttribute('aria-expanded', 'true');
    menu.classList.add('is-portal-open');

    activePortal = { pop, trigger, menu, backdrop };

    if (!isMobile) {
      positionPortalMenu();
    }
  }

  function closeAllPopovers(except, restoreFocus = false) {
    if (activePortal && (!except || activePortal.pop !== except)) {
      closePortal(restoreFocus);
    }
    document.querySelectorAll('[data-ds-popover].is-open').forEach((el) => {
      if (el !== except) {
        el.classList.remove('is-open');
        const tr = el.querySelector('[data-ds-popover-trigger]');
        if (tr) tr.setAttribute('aria-expanded', 'false');
      }
    });
  }

  function positionPopoverMenu(pop) {
    const menu = pop.querySelector('[data-ds-popover-menu]');
    if (!menu) return;
    menu.classList.remove('is-flip-up');
    menu.style.left = '';
    menu.style.right = '';

    const rect = menu.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    if (rect.bottom > vh - 12 && rect.top > rect.height + 16) {
      menu.classList.add('is-flip-up');
    }
    const rect2 = menu.getBoundingClientRect();
    if (rect2.right > vw - 12) {
      menu.style.left = 'auto';
      menu.style.right = '0';
    }
    const rect3 = menu.getBoundingClientRect();
    if (rect3.left < 12) {
      menu.style.left = '0';
      menu.style.right = 'auto';
    }
  }

  document.addEventListener('click', (e) => {
    const themeBtn = e.target.closest('[data-ds-theme-toggle]');
    if (themeBtn) {
      e.preventDefault();
      window.LeulaTheme.toggle();
      return;
    }

    const trigger = e.target.closest('[data-ds-popover-trigger]');
    if (trigger) {
      e.preventDefault();
      e.stopPropagation();
      const pop = trigger.closest('[data-ds-popover]');
      const isPortal = pop && pop.getAttribute('data-ds-portal') === 'true';
      const wasOpen = pop.classList.contains('is-open');

      if (isPortal) {
        if (wasOpen) closePortal(false);
        else openPortal(pop, trigger);
        return;
      }

      const willOpen = !wasOpen;
      closeAllPopovers(pop, false);
      pop.classList.toggle('is-open', willOpen);
      trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      if (willOpen) positionPopoverMenu(pop);
      return;
    }

    const portalItem = e.target.closest('.ds-portal-menu .ds-pop-item');
    if (portalItem) {
      // Allow onclick / href / data-modal-open to fire, then close portal cleanly
      const modalId = portalItem.getAttribute('data-modal-open');
      setTimeout(() => {
        closePortal(false);
        if (modalId) {
          const bd = document.getElementById(modalId);
          if (bd && typeof window.openPortalModal === 'function') window.openPortalModal(bd);
          else if (bd) bd.classList.add('open');
        }
      }, 0);
      return;
    }

    if (!e.target.closest('[data-ds-popover-menu]')) {
      closeAllPopovers(null, false);
    }
  });

  // Follow trigger or close on scroll / resize
  window.addEventListener('scroll', () => {
    if (activePortal && window.innerWidth >= 768) {
      positionPortalMenu();
    }
  }, true);
  window.addEventListener('resize', () => {
    if (activePortal) closePortal(false);
  });

  // Keyboard navigation (Escape, ArrowDown/Up, Home/End, Enter)
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (activePortal) {
        e.preventDefault();
        closePortal(true);
      } else {
        closeAllPopovers(null, false);
      }
      return;
    }

    if (!activePortal) return;
    const items = Array.from(activePortal.menu.querySelectorAll('.ds-pop-item:not([disabled])'));
    if (!items.length) return;
    const idx = items.indexOf(document.activeElement);

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      items[(idx + 1) % items.length].focus();
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      items[(idx - 1 + items.length) % items.length].focus();
    } else if (e.key === 'Home') {
      e.preventDefault();
      items[0].focus();
    } else if (e.key === 'End') {
      e.preventDefault();
      items[items.length - 1].focus();
    }
  });

  // ------------------------------------------------------------------
  // 2. Scroll Reveal (IntersectionObserver, staggered 70ms in groups of 4)
  // ------------------------------------------------------------------
  function initScrollReveal() {
    const items = Array.from(document.querySelectorAll('.ds-kpi, .ds-card, .ds-table-card'));
    if (!items.length) return;
    const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduced || typeof IntersectionObserver === 'undefined') {
      items.forEach((el) => el.classList.add('is-visible'));
      return;
    }
    items.forEach((el, idx) => {
      el.classList.add('ds-reveal');
      el.style.setProperty('--ds-stagger', `${(idx % 4) * 70}ms`);
    });
    const obs = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.05 });
    items.forEach((el) => obs.observe(el));
  }

  // ------------------------------------------------------------------
  // 3. Unified FilterBar + Sortable & Paginated DataTable Controller
  // ------------------------------------------------------------------
  function initFilterBar(bar) {
    const tableSel = bar.getAttribute('data-ds-filterbar');
    const table = document.querySelector(tableSel);
    if (!table) return;
    const tbody = table.querySelector('tbody');
    if (!tbody) return;

    const unitSingular = bar.getAttribute('data-unit-singular') || 'item';
    const unitPlural = bar.getAttribute('data-unit-plural') || 'items';
    const searchInput = bar.querySelector('[data-ds-search]');
    const clearBtn = bar.querySelector('[data-ds-clear]');
    const countEl = bar.querySelector('[data-ds-count]');
    const chipsEl = bar.querySelector('[data-ds-chips]');
    const filterPops = Array.from(bar.querySelectorAll('[data-ds-filter]'));

    const pageSize = parseInt(table.getAttribute('data-page-size') || '15', 10);
    let currentPage = 1;
    let sortColIdx = -1;
    let sortDir = 'asc';
    const state = { q: '', filters: {} };

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('q')) {
      state.q = urlParams.get('q') || '';
      if (searchInput) searchInput.value = state.q;
    }
    filterPops.forEach((pop) => {
      const key = pop.getAttribute('data-ds-filter');
      const val = urlParams.get(key) || '';
      state.filters[key] = val;
      syncDropdownVisual(pop, val);
    });

    function syncDropdownVisual(pop, val) {
      const title = pop.getAttribute('data-ds-filter-title') || '';
      const display = pop.querySelector('[data-ds-filter-display]');
      const trigger = pop.querySelector('[data-ds-popover-trigger]');
      let chosenLabel = title;
      pop.querySelectorAll('[data-ds-filter-opt]').forEach((btn) => {
        const optVal = btn.getAttribute('data-ds-filter-opt') || '';
        const isMatch = optVal === val;
        btn.classList.toggle('is-active', isMatch);
        if (isMatch && optVal !== '') {
          chosenLabel = `${title}: ${btn.getAttribute('data-ds-filter-label') || optVal}`;
        }
      });
      if (display) display.textContent = chosenLabel;
      if (trigger) trigger.classList.toggle('is-filtered', val !== '');
    }

    function syncUrl() {
      try {
        const params = new URLSearchParams(window.location.search);
        if (state.q.trim()) params.set('q', state.q.trim());
        else params.delete('q');
        Object.keys(state.filters).forEach((k) => {
          if (state.filters[k]) params.set(k, state.filters[k]);
          else params.delete(k);
        });
        const qs = params.toString();
        window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
      } catch (e) {}
    }

    function getDataRows() {
      return Array.from(tbody.querySelectorAll('tr:not(.empty-row):not(.ds-empty-filter-row)'));
    }

    function renderChips() {
      if (!chipsEl) return;
      const chips = [];
      if (state.q.trim()) chips.push({ key: '__q', label: `Search: "${state.q.trim()}"` });
      filterPops.forEach((pop) => {
        const key = pop.getAttribute('data-ds-filter');
        const val = state.filters[key];
        if (!val) return;
        const title = pop.getAttribute('data-ds-filter-title') || key;
        const optBtn = pop.querySelector(`[data-ds-filter-opt="${CSS.escape(val)}"]`);
        const optLabel = optBtn ? optBtn.getAttribute('data-ds-filter-label') : val;
        chips.push({ key, label: `${title}: ${optLabel}` });
      });

      if (clearBtn) clearBtn.style.display = chips.length ? 'inline-flex' : 'none';
      if (!chips.length) {
        chipsEl.style.display = 'none';
        chipsEl.innerHTML = '';
        return;
      }
      chipsEl.style.display = 'flex';
      chipsEl.innerHTML = chips.map((c) => (
        `<span class="ds-chip"><span>${escapeHtml(c.label)}</span><button type="button" data-ds-remove-chip="${escapeHtml(c.key)}" aria-label="Remove filter">&times;</button></span>`
      )).join('');
    }

    let pagEl = table.closest('.ds-table-card, .card')?.querySelector('[data-ds-pagination]');
    if (!pagEl) {
      const card = table.closest('.ds-table-card, .card');
      if (card) {
        pagEl = document.createElement('div');
        pagEl.className = 'ds-pagination';
        pagEl.setAttribute('data-ds-pagination', '');
        pagEl.style.display = 'none';
        card.appendChild(pagEl);
      }
    }

    function applyAll(resetPage) {
      if (resetPage) currentPage = 1;
      const rows = getDataRows();
      const qLower = state.q.trim().toLowerCase();

      if (sortColIdx >= 0) {
        rows.sort((a, b) => {
          const aCell = a.children[sortColIdx];
          const bCell = b.children[sortColIdx];
          const aVal = (aCell?.getAttribute('data-sort-val') || aCell?.textContent || '').trim().toLowerCase();
          const bVal = (bCell?.getAttribute('data-sort-val') || bCell?.textContent || '').trim().toLowerCase();
          const aNum = parseFloat(aVal), bNum = parseFloat(bVal);
          const cmp = (!isNaN(aNum) && !isNaN(bNum) && String(aNum) === aVal && String(bNum) === bVal)
            ? aNum - bNum
            : aVal.localeCompare(bVal);
          return sortDir === 'asc' ? cmp : -cmp;
        });
        rows.forEach((r) => tbody.appendChild(r));
      }

      const matched = [];
      rows.forEach((row) => {
        let ok = true;
        if (qLower) {
          const hay = (row.getAttribute('data-search') || row.textContent || '').toLowerCase();
          if (!hay.includes(qLower)) ok = false;
        }
        if (ok) {
          for (const key of Object.keys(state.filters)) {
            const want = state.filters[key];
            if (!want) continue;
            const got = (row.getAttribute('data-' + key) || '').toLowerCase();
            if (got !== want.toLowerCase()) { ok = false; break; }
          }
        }
        if (ok) matched.push(row);
        else row.style.display = 'none';
      });

      const totalMatched = matched.length;
      const totalPages = Math.max(1, Math.ceil(totalMatched / pageSize));
      if (currentPage > totalPages) currentPage = totalPages;
      const start = (currentPage - 1) * pageSize;
      const end = start + pageSize;

      matched.forEach((row, idx) => {
        row.style.display = (idx >= start && idx < end) ? '' : 'none';
      });

      let emptyFilterRow = tbody.querySelector('.ds-empty-filter-row');
      if (rows.length > 0 && totalMatched === 0) {
        if (!emptyFilterRow) {
          const cols = table.querySelectorAll('thead th').length || 6;
          emptyFilterRow = document.createElement('tr');
          emptyFilterRow.className = 'ds-empty-filter-row';
          emptyFilterRow.innerHTML = `<td colspan="${cols}"><div class="ds-empty"><p class="ds-empty-text">No matching ${escapeHtml(unitPlural)} found.</p><button type="button" class="ds-btn ds-btn-sm" data-ds-inline-clear>Clear filters</button></div></td>`;
          tbody.appendChild(emptyFilterRow);
        }
        emptyFilterRow.style.display = '';
      } else if (emptyFilterRow) {
        emptyFilterRow.style.display = 'none';
      }

      if (countEl) countEl.textContent = `${totalMatched} ${totalMatched === 1 ? unitSingular : unitPlural}`;

      if (pagEl) {
        if (totalMatched > pageSize) {
          pagEl.style.display = 'flex';
          const shownEnd = Math.min(end, totalMatched);
          pagEl.innerHTML = `<span>Showing ${start + 1}–${shownEnd} of ${totalMatched}</span>
            <div class="ds-pagination-btns">
              <button type="button" class="ds-btn ds-btn-sm" data-ds-page="prev" ${currentPage <= 1 ? 'disabled' : ''}>Previous</button>
              <button type="button" class="ds-btn ds-btn-sm" data-ds-page="next" ${currentPage >= totalPages ? 'disabled' : ''}>Next</button>
            </div>`;
        } else {
          pagEl.style.display = 'none';
        }
      }

      renderChips();
      syncUrl();
    }

    let debounceTimer = null;
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => { state.q = searchInput.value; applyAll(true); }, 180);
      });
    }

    filterPops.forEach((pop) => {
      const key = pop.getAttribute('data-ds-filter');
      pop.addEventListener('click', (e) => {
        const opt = e.target.closest('[data-ds-filter-opt]');
        if (!opt) return;
        const val = opt.getAttribute('data-ds-filter-opt') || '';
        state.filters[key] = val;
        syncDropdownVisual(pop, val);
        closeAllPopovers(null);
        applyAll(true);
      });
    });

    function clearAll() {
      state.q = '';
      if (searchInput) searchInput.value = '';
      filterPops.forEach((pop) => {
        const key = pop.getAttribute('data-ds-filter');
        state.filters[key] = '';
        syncDropdownVisual(pop, '');
      });
      applyAll(true);
    }

    if (clearBtn) clearBtn.addEventListener('click', clearAll);
    if (chipsEl) {
      chipsEl.addEventListener('click', (e) => {
        const rm = e.target.closest('[data-ds-remove-chip]');
        if (!rm) return;
        const key = rm.getAttribute('data-ds-remove-chip');
        if (key === '__q') { state.q = ''; if (searchInput) searchInput.value = ''; }
        else {
          state.filters[key] = '';
          const pop = bar.querySelector(`[data-ds-filter="${CSS.escape(key)}"]`);
          if (pop) syncDropdownVisual(pop, '');
        }
        applyAll(true);
      });
    }
    tbody.addEventListener('click', (e) => { if (e.target.closest('[data-ds-inline-clear]')) clearAll(); });
    if (pagEl) {
      pagEl.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-ds-page]');
        if (!btn || btn.disabled) return;
        currentPage += (btn.getAttribute('data-ds-page') === 'next' ? 1 : -1);
        applyAll(false);
      });
    }

    const headers = Array.from(table.querySelectorAll('thead th'));
    headers.forEach((th, idx) => {
      if (!th.hasAttribute('data-sort')) return;
      const ind = document.createElement('span');
      ind.className = 'ds-sort-ind';
      ind.textContent = '↕';
      th.appendChild(ind);
      th.addEventListener('click', () => {
        if (sortColIdx === idx) sortDir = sortDir === 'asc' ? 'desc' : 'asc';
        else { sortColIdx = idx; sortDir = 'asc'; }
        headers.forEach((h) => {
          h.classList.remove('is-sorted');
          const s = h.querySelector('.ds-sort-ind');
          if (s) s.textContent = '↕';
        });
        th.classList.add('is-sorted');
        ind.textContent = sortDir === 'asc' ? '↑' : '↓';
        applyAll(false);
      });
    });

    table._dsRefresh = () => applyAll(false);
    applyAll(false);
  }

  function escapeHtml(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  // ------------------------------------------------------------------
  // 2b. Collapsed Sidebar Rail Tooltip (hover + keyboard focus)
  // ------------------------------------------------------------------
  function initRailTooltips() {
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) return;
    const tip = document.createElement('div');
    tip.className = 'ds-rail-tooltip';
    tip.setAttribute('role', 'tooltip');
    document.body.appendChild(tip);

    function isRailMode() {
      const w = window.innerWidth;
      if (w >= 1024) return sidebar.classList.contains('collapsed');
      if (w >= 768) return !sidebar.classList.contains('open');
      return false;
    }

    function showTip(el) {
      if (!isRailMode()) return;
      const text = el.getAttribute('data-rail-tip');
      if (!text) return;
      const rect = el.getBoundingClientRect();
      tip.textContent = text;
      tip.style.top = (rect.top + rect.height / 2) + 'px';
      tip.style.left = (rect.right + 12) + 'px';
      tip.classList.add('is-visible');
    }

    function hideTip() {
      tip.classList.remove('is-visible');
    }

    sidebar.querySelectorAll('[data-rail-tip]').forEach((el) => {
      el.addEventListener('mouseenter', () => showTip(el));
      el.addEventListener('mouseleave', hideTip);
      el.addEventListener('focus', () => showTip(el));
      el.addEventListener('blur', hideTip);
    });
    window.addEventListener('scroll', hideTip, true);
  }

  document.addEventListener('DOMContentLoaded', () => {
    applyTheme(window.LeulaTheme.get(), false);
    initScrollReveal();
    initRailTooltips();
    document.querySelectorAll('[data-ds-filterbar]').forEach(initFilterBar);

    document.addEventListener('click', (e) => {
      const link = e.target.closest('a[data-ds-export-link]');
      if (!link) return;
      try {
        const targetUrl = new URL(link.getAttribute('href'), window.location.href);
        const cur = new URLSearchParams(window.location.search);
        ['q', 'category', 'status', 'gate', 'role'].forEach((k) => {
          const v = cur.get(k);
          if (v) targetUrl.searchParams.set(k, v);
          else targetUrl.searchParams.delete(k);
        });
        link.setAttribute('href', targetUrl.pathname + targetUrl.search);
      } catch (err) {}
    });
  });
})();
