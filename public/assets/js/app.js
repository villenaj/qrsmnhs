// Site-wide behaviour: the phone sidebar drawer, table defaults, and installing the site as an app.
(function () {
  'use strict';

  // ---------- Sidebar drawer (phones) ----------
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.querySelector('.sidebar-backdrop');

  function setSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('open', open);
    backdrop?.classList.toggle('show', open);
    document.body.classList.toggle('sidebar-is-open', open);
    document.querySelectorAll('[data-sidebar-open]').forEach(function (button) {
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    if (open) sidebar.querySelector('a, button')?.focus();
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-sidebar-open]')) setSidebar(true);
    else if (e.target.closest('[data-sidebar-close]') || e.target === backdrop) setSidebar(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && sidebar?.classList.contains('open')) setSidebar(false);
  });
  // Opening the logout dialog from the drawer: close the drawer first.
  document.addEventListener('show.bs.modal', function () { setSidebar(false); });

  // ---------- Tables ----------
  if (window.jQuery && jQuery.fn.dataTable) {
    jQuery.extend(true, jQuery.fn.dataTable.defaults, {
      responsive: true,
      autoWidth: false,
      pageLength: 25,
      lengthMenu: [10, 25, 50, 100],
      language: {
        search: '',
        searchPlaceholder: 'Search…',
        lengthMenu: 'Show _MENU_',
        info: '_START_–_END_ of _TOTAL_',
        infoEmpty: 'Nothing to show',
        infoFiltered: '(filtered from _MAX_)',
        zeroRecords: 'No matches',
        emptyTable: 'Nothing here yet',
        paginate: { previous: '‹', next: '›' },
      },
    });
  }

  // ---------- Installable app (PWA) ----------
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('/sw.js').catch(function () { /* the site still works without it */ });
    });
  }

  // Chrome and Edge offer installing; show our own button for it.
  let installPrompt = null;
  function showInstall(show) {
    document.querySelectorAll('[data-install-app]').forEach(function (el) { el.hidden = !show; });
  }
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    installPrompt = e;
    showInstall(true);
  });
  window.addEventListener('appinstalled', function () {
    installPrompt = null;
    showInstall(false);
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-install-app]') || !installPrompt) return;
    installPrompt.prompt();
    installPrompt.userChoice.finally(function () {
      installPrompt = null;
      showInstall(false);
    });
  });
})();
