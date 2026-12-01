/**
 * Multan Tech Accessories — Master Admin Operations Controller JS
 * MultanTech.store
 */

(function () {
  'use strict';

  // ---------------------------------------------------------------------------
  // 1. Theme Management (Day / Night Mode with LocalStorage Persistence)
  // ---------------------------------------------------------------------------
  const STORAGE_KEY = 'mta_admin_theme';

  function initTheme() {
    const savedTheme = localStorage.getItem(STORAGE_KEY);
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const theme = savedTheme || (prefersDark ? 'dark' : 'light');
    applyTheme(theme);
  }

  function applyTheme(theme) {
    if (theme === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
      updateThemeIcons(true);
    } else {
      document.documentElement.removeAttribute('data-theme');
      updateThemeIcons(false);
    }
    try {
      localStorage.setItem(STORAGE_KEY, theme);
    } catch (e) {}
  }

  function toggleTheme() {
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    applyTheme(isDark ? 'light' : 'dark');
  }

  function updateThemeIcons(isDark) {
    const btns = document.querySelectorAll('#theme-toggle-btn, #sidebar-theme-toggle');
    btns.forEach(function (btn) {
      btn.setAttribute('aria-label', isDark ? 'Switch to Light Mode' : 'Switch to Dark Mode');
      const label = btn.querySelector('.theme-toggle-label');
      if (label) {
        label.textContent = isDark ? 'Light Mode' : 'Dark Mode';
      }
      const moonIcon = btn.querySelector('.icon-moon');
      const sunIcon = btn.querySelector('.icon-sun');
      if (moonIcon && sunIcon) {
        moonIcon.style.display = isDark ? 'none' : 'inline-block';
        sunIcon.style.display = isDark ? 'inline-block' : 'none';
      } else {
        btn.innerHTML = isDark
          ? '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>' + (label ? '<span class="theme-toggle-label">Light Mode</span>' : '')
          : '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>' + (label ? '<span class="theme-toggle-label">Dark Mode</span>' : '');
      }
    });
  }

  // ---------------------------------------------------------------------------
  // 2. Mobile Sidebar Off-Canvas Navigation Drawer
  // ---------------------------------------------------------------------------
  function initMobileSidebar() {
    const toggleBtn = document.getElementById('sidebar-toggle-btn');
    const closeBtn = document.getElementById('sidebar-close-btn');
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('sidebar-backdrop');

    if (!sidebar) return;

    function openSidebar() {
      sidebar.classList.add('open');
      if (backdrop) backdrop.classList.add('open');
      document.body.style.overflow = 'hidden';
    }

    function closeSidebar() {
      sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
      document.body.style.overflow = '';
    }

    if (toggleBtn) toggleBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (backdrop) backdrop.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && sidebar.classList.contains('open')) {
        closeSidebar();
      }
    });

    // Handle resize to close drawer if expanded to desktop
    window.addEventListener('resize', function () {
      if (window.innerWidth >= 1024 && sidebar.classList.contains('open')) {
        closeSidebar();
      }
    });
  }

  // ---------------------------------------------------------------------------
  // 3. Modals & Dialogs (Export & Glossary)
  // ---------------------------------------------------------------------------
  function initModals() {
    const exportBtn = document.getElementById('quick-export-btn');
    const exportModal = document.getElementById('exportModal');
    const glossaryBtn = document.getElementById('btn-catalog-glossary');
    const glossaryModal = document.getElementById('glossaryModal');

    function openModal(modal) {
      if (!modal) return;
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      const focusable = modal.querySelector('input, select, button');
      if (focusable) focusable.focus();
    }

    function closeModal(modal) {
      if (!modal) return;
      modal.classList.remove('active');
      modal.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }

    if (exportBtn && exportModal) {
      exportBtn.addEventListener('click', function (e) {
        e.preventDefault();
        openModal(exportModal);
      });
    }

    if (glossaryBtn && glossaryModal) {
      glossaryBtn.addEventListener('click', function (e) {
        e.preventDefault();
        openModal(glossaryModal);
      });
    }

    document.querySelectorAll('.modal-close, .modal-backdrop').forEach(function (el) {
      el.addEventListener('click', function () {
        const modal = el.closest('.admin-modal-overlay');
        if (modal) closeModal(modal);
      });
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        document.querySelectorAll('.admin-modal-overlay.active').forEach(closeModal);
      }
    });

    // Confirmation dialogs on destructive actions
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
      el.addEventListener('click', function (e) {
        const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
        if (!confirm(msg)) {
          e.preventDefault();
        }
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 4. Gross Sales KPI Range Filter
  // ---------------------------------------------------------------------------
  function initKpiRangeFilter() {
    const rangeButtons = document.querySelectorAll('.kpi-range-btn');
    if (!rangeButtons.length) return;

    rangeButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        const range = btn.getAttribute('data-range') || 'all';
        const url = new URL(window.location.href);
        url.searchParams.set('range', range);
        window.location.href = url.toString();
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 5. Toast Notifications
  // ---------------------------------------------------------------------------
  window.showAdminToast = function (message, type = 'info') {
    let container = document.getElementById('admin-toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'admin-toast-container';
      container.className = 'admin-toast-container';
      document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `admin-toast admin-toast-${type}`;
    toast.setAttribute('role', 'alert');
    const copy = document.createElement('span');
    copy.style.fontWeight = '600';
    copy.style.fontSize = '0.875rem';
    copy.textContent = String(message);
    toast.appendChild(copy);

    container.appendChild(toast);
    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(8px)';
      setTimeout(() => toast.remove(), 300);
    }, 3500);
  };

  // ---------------------------------------------------------------------------
  // 6. Double Confirmation Dialog ("Ask Twice")
  // ---------------------------------------------------------------------------
  window.mtaConfirmTwice = function (message1, message2) {
    var msg1 = message1 || 'Are you sure you want to delete this item? This action cannot be undone.';
    var msg2 = message2 || '⚠️ FINAL CONFIRMATION: Are you ABSOLUTELY sure? Please confirm a second time.';
    if (window.confirm(msg1)) {
      return window.confirm(msg2);
    }
    return false;
  };

  // ---------------------------------------------------------------------------
  // 3. Desktop Collapsible Sidebar (Toggle between Full & Icon-Only Mode)
  // ---------------------------------------------------------------------------
  const COLLAPSE_KEY = 'mta_admin_sidebar_collapsed';

  function initSidebarCollapse() {
    const toggleBtn = document.getElementById('sidebar-collapse-toggle');
    const shell = document.querySelector('.admin-shell');
    if (!shell) return;

    // Apply saved collapse state on desktop
    const saved = localStorage.getItem(COLLAPSE_KEY);
    if (saved === '1' && window.innerWidth >= 1024) {
      shell.classList.add('sidebar-collapsed');
    }

    if (toggleBtn) {
      toggleBtn.addEventListener('click', function () {
        const isCollapsed = shell.classList.toggle('sidebar-collapsed');
        try {
          localStorage.setItem(COLLAPSE_KEY, isCollapsed ? '1' : '0');
        } catch (e) {}
      });
    }
  }

  // ---------------------------------------------------------------------------
  // Boot Controller
  // ---------------------------------------------------------------------------
  document.addEventListener('DOMContentLoaded', function () {
    initTheme();
    initMobileSidebar();
    initSidebarCollapse();
    initModals();
    initKpiRangeFilter();

    document.querySelectorAll('#theme-toggle-btn, #sidebar-theme-toggle').forEach(function (btn) {
      btn.addEventListener('click', toggleTheme);
    });
  });

  window.toggleAdminTheme = toggleTheme;
})();
