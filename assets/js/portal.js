/**
 * Leula Events Management Portal — Main JavaScript Architecture
 * Direct adaptation of Neilos Portal JS Engine
 */

document.addEventListener('DOMContentLoaded', () => {

  // 1. Sidebar Management (Desktop Collapse, Tablet Rail Expand & Mobile Drawer)
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const mobileToggleBtn = document.getElementById('sidebarToggle');
  const collapseBtn = document.getElementById('sidebarCollapseBtn');

  function isMobileViewport() {
    return window.innerWidth < 768;
  }

  function isTabletViewport() {
    return window.innerWidth >= 768 && window.innerWidth < 1024;
  }

  function syncSidebarAria() {
    if (!sidebar) return;
    if (collapseBtn) {
      const expanded = isTabletViewport()
        ? sidebar.classList.contains('open')
        : !sidebar.classList.contains('collapsed');
      collapseBtn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      collapseBtn.setAttribute('title', expanded ? 'Collapse sidebar' : 'Expand sidebar');
      collapseBtn.setAttribute('aria-label', expanded ? 'Collapse sidebar' : 'Expand sidebar');
    }
    if (mobileToggleBtn) {
      mobileToggleBtn.setAttribute('aria-expanded', sidebar.classList.contains('open') ? 'true' : 'false');
    }
  }

  function openSidebarDrawer() {
    if (!sidebar) return;
    sidebar.classList.add('open');
    if (overlay) overlay.classList.add('open');
    document.body.style.overflow = 'hidden';
    syncSidebarAria();
    const firstNav = sidebar.querySelector('.nav-link, .sidebar-logo-link');
    if (firstNav) setTimeout(() => firstNav.focus(), 40);
  }

  function closeSidebarDrawer(restoreFocus = false) {
    if (!sidebar) return;
    const wasOpen = sidebar.classList.contains('open');
    sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('open');
    if (!document.querySelector('.modal-backdrop.open, .modal-backdrop.active')) {
      document.body.style.overflow = '';
    }
    syncSidebarAria();
    if (restoreFocus && wasOpen && isMobileViewport() && mobileToggleBtn) {
      setTimeout(() => mobileToggleBtn.focus(), 20);
    }
  }

  function toggleSidebar() {
    if (!sidebar) return;
    if (isMobileViewport() || isTabletViewport()) {
      sidebar.classList.contains('open') ? closeSidebarDrawer() : openSidebarDrawer();
    } else {
      const isCollapsed = sidebar.classList.toggle('collapsed');
      try {
        localStorage.setItem('leula_sidebar_collapsed', isCollapsed ? '1' : '0');
      } catch (e) {}
      syncSidebarAria();
    }
  }

  if (mobileToggleBtn) {
    mobileToggleBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      toggleSidebar();
    });
  }

  if (collapseBtn) {
    collapseBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      toggleSidebar();
    });
  }

  if (overlay) {
    overlay.addEventListener('click', () => closeSidebarDrawer(true));
  }

  // Close mobile drawer when a navigation link is clicked
  if (sidebar) {
    sidebar.querySelectorAll('.nav-link').forEach((link) => {
      link.addEventListener('click', () => {
        if (isMobileViewport() && sidebar.classList.contains('open')) {
          closeSidebarDrawer(false);
        }
      });
    });
  }

  // Restore collapsed sidebar on desktop
  try {
    if (localStorage.getItem('leula_sidebar_collapsed') === '1' && window.innerWidth >= 1024) {
      sidebar?.classList.add('collapsed');
    }
  } catch (e) {}
  syncSidebarAria();

  // 2. Modals System (Focus management, focus trap, Escape close, restore trigger focus)
  let activeModalBackdrop = null;
  let lastModalTrigger = null;

  function getFocusableElements(container) {
    if (!container) return [];
    return Array.from(container.querySelectorAll(
      'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )).filter((el) => el.offsetParent !== null && !el.closest('[style*="display: none"]'));
  }

  // Hoist all modals to document.body so they always sit above sidebar and floating controls
  document.querySelectorAll('.modal-backdrop').forEach((bd) => {
    if (bd.parentElement !== document.body) {
      document.body.appendChild(bd);
    }
  });

  function openModal(backdrop, triggerEl) {
    if (!backdrop) return;
    if (backdrop.parentElement !== document.body) {
      document.body.appendChild(backdrop);
    }
    lastModalTrigger = triggerEl || document.activeElement;
    activeModalBackdrop = backdrop;
    backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';

    const modalCard = backdrop.querySelector('.modal') || backdrop;
    const focusables = getFocusableElements(modalCard);
    const firstField = modalCard.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
    const targetFocus = firstField || focusables[0];
    if (targetFocus) {
      setTimeout(() => targetFocus.focus(), 40);
    }
  }

  function closeModal(backdrop) {
    if (!backdrop) return;
    backdrop.classList.remove('open', 'active');
    if (activeModalBackdrop === backdrop) activeModalBackdrop = null;
    if (!document.querySelector('.modal-backdrop.open, .modal-backdrop.active')) {
      document.body.style.overflow = '';
    }
    if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
      const trig = lastModalTrigger;
      lastModalTrigger = null;
      setTimeout(() => trig.focus(), 20);
    }
  }

  window.openPortalModal = openModal;
  window.closePortalModal = closeModal;

  document.querySelectorAll('[data-modal-open]').forEach(btn => {
    btn.addEventListener('click', () => {
      const modalId = btn.dataset.modalOpen;
      const targetModal = document.getElementById(modalId);
      if (targetModal) openModal(targetModal, btn);
    });
  });

  document.querySelectorAll('[data-modal-close], .modal-backdrop').forEach(el => {
    el.addEventListener('click', (e) => {
      if (e.target === el || el.hasAttribute('data-modal-close')) {
        closeModal(el.closest('.modal-backdrop') || el);
      }
    });
  });

  document.querySelectorAll('.modal').forEach(m => {
    m.addEventListener('click', e => e.stopPropagation());
  });

  document.addEventListener('keydown', (e) => {
    const openBackdrop = document.querySelector('.modal-backdrop.open, .modal-backdrop.active');
    if (e.key === 'Escape') {
      if (openBackdrop) {
        e.preventDefault();
        closeModal(openBackdrop);
        return;
      }
      if (sidebar?.classList.contains('open')) {
        e.preventDefault();
        closeSidebarDrawer(true);
      }
      return;
    }

    // Focus trap inside open modal or mobile drawer
    if (e.key === 'Tab') {
      const trapRoot = openBackdrop
        ? (openBackdrop.querySelector('.modal') || openBackdrop)
        : (isMobileViewport() && sidebar?.classList.contains('open') ? sidebar : null);
      if (!trapRoot) return;
      const focusables = getFocusableElements(trapRoot);
      if (!focusables.length) return;
      const first = focusables[0];
      const last = focusables[focusables.length - 1];
      if (e.shiftKey) {
        if (document.activeElement === first || !trapRoot.contains(document.activeElement)) {
          e.preventDefault();
          last.focus();
        }
      } else {
        if (document.activeElement === last || !trapRoot.contains(document.activeElement)) {
          e.preventDefault();
          first.focus();
        }
      }
    }
  });

  // 3. Tab Navigation Engine
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const group = btn.dataset.tabGroup || btn.closest('.tabs')?.dataset.group || 'default';
      const target = btn.dataset.tab;

      // Deactivate siblings
      btn.closest('.tabs').querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');

      // Toggle tab panels
      document.querySelectorAll(`[data-tab-panel][data-tab-group="${group}"]`).forEach(p => {
        p.classList.remove('active');
      });
      const activePanel = document.querySelector(`[data-tab-panel="${target}"][data-tab-group="${group}"]`);
      if (activePanel) {
        activePanel.classList.add('active');
      }
    });
  });

  // 4. Alert Countdown & Progress Bar (Neilos Feature)
  document.querySelectorAll('.alert').forEach(alert => {
    let seconds = 15;
    const progressBar = document.createElement('div');
    progressBar.style.cssText = 'position:absolute;bottom:0;left:0;height:3.5px;width:100%;background:currentColor;opacity:0.35;transition:width 1s linear;';
    alert.appendChild(progressBar);

    const timer = setInterval(() => {
      seconds--;
      if (seconds >= 0) {
        progressBar.style.width = `${(seconds / 15) * 100}%`;
      }
      if (seconds <= 0) {
        clearInterval(timer);
        alert.style.transition = 'opacity 0.4s ease, transform 0.4s ease, max-height 0.4s ease, padding 0.4s ease, margin 0.4s ease';
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-6px)';
        setTimeout(() => {
          alert.style.maxHeight = '0';
          alert.style.padding = '0';
          alert.style.margin = '0';
          alert.style.overflow = 'hidden';
          setTimeout(() => alert.remove(), 400);
        }, 400);
      }
    }, 1000);
  });

  // 5. Table Live Filter Search
  document.querySelectorAll('input[data-table-search]').forEach(input => {
    input.addEventListener('input', () => {
      const targetTableSelector = input.dataset.tableSearch;
      const term = input.value.toLowerCase().trim();
      const rows = document.querySelectorAll(`${targetTableSelector} tbody tr:not(.empty-row)`);

      rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(term) ? '' : 'none';
      });
    });
  });

});

// 6. Global Web Audio Sound Chime Synthesizer (for QR verification)
window.playChime = function(type) {
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.connect(gain);
    gain.connect(ctx.destination);

    if (type === 'success') {
      osc.type = 'sine';
      osc.frequency.setValueAtTime(587.33, ctx.currentTime); // D5
      osc.frequency.setValueAtTime(880, ctx.currentTime + 0.1); // A5
      gain.gain.setValueAtTime(0.2, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.35);
      osc.start(ctx.currentTime);
      osc.stop(ctx.currentTime + 0.35);
    } else {
      osc.type = 'sawtooth';
      osc.frequency.setValueAtTime(220, ctx.currentTime);
      osc.frequency.setValueAtTime(164.81, ctx.currentTime + 0.12);
      gain.gain.setValueAtTime(0.3, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.45);
      osc.start(ctx.currentTime);
      osc.stop(ctx.currentTime + 0.45);
    }
  } catch (e) {
    console.warn('AudioContext not allowed or supported', e);
  }
};

// 7. Clipboard Copy Helper with Toast
window.copyToClipboard = function(text, label = 'Copied!') {
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text);
  } else {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    document.execCommand('copy');
    textarea.remove();
  }
  showToast(label, 'success');
};

// 8. Unified Toast Notification Helper (delegates to window.Toast to prevent duplicates)
window.showToast = function(message, type = 'success') {
  if (!message) return;
  if (window.Toast && typeof window.Toast.show === 'function') {
    const normalized = (type === 'danger' || type === 'error') ? 'error' : (type === 'warning' ? 'warning' : (type === 'info' ? 'info' : 'success'));
    window.Toast.show(message, normalized);
  }
};

