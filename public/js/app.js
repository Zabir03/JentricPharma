(function () {
  var root = document.documentElement;

  // ---- Theme: saved preference (scoped per panel) > device preference ----
  // Admin and customer panels never share a theme preference — each reads/
  // writes its own localStorage key, decided by the data-panel attribute
  // the server stamps on <html> (see views/layouts/header.php). The actual
  // *initial* theme was already applied synchronously by an inline script
  // in <head>, before first paint (avoids a flash of the wrong theme); this
  // just keeps the icon in sync and handles the toggle click.
  var themeScope = root.getAttribute('data-panel') || 'customer';
  var THEME_KEY = 'pharma-theme-' + themeScope;

  function applyTheme(theme) {
    root.setAttribute('data-bs-theme', theme);
    var icon = document.querySelector('.theme-toggle i');
    if (icon) icon.className = theme === 'dark' ? 'bi bi-sun' : 'bi bi-moon-stars';
  }
  applyTheme(root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light');

  // ---- Mobile sidebar backdrop ----
  function getBackdrop() {
    var bd = document.querySelector('.sidebar-backdrop');
    if (!bd) {
      bd = document.createElement('div');
      bd.className = 'sidebar-backdrop';
      document.body.appendChild(bd);
    }
    return bd;
  }
  // Locking the background page while the mobile drawer is open needs more
  // than `overflow: hidden` on <body> — on iOS Safari that alone still lets
  // a touch-drag rubber-band/scroll the page behind a fixed element, which
  // is exactly the "sidebar doesn't scroll, page behind it does" bug. The
  // reliable cross-browser fix is to pin <body> to its current scroll
  // position with `position: fixed`, which removes it from the scroll
  // chain entirely, then restore the exact scroll offset on close.
  var lockedScrollY = 0;
  function lockBodyScroll() {
    lockedScrollY = window.scrollY || document.documentElement.scrollTop || 0;
    document.body.style.top = (-lockedScrollY) + 'px';
    document.body.classList.add('sidebar-locked');
  }
  function unlockBodyScroll() {
    document.body.classList.remove('sidebar-locked');
    document.body.style.top = '';
    window.scrollTo(0, lockedScrollY);
  }
  function openSidebar(sb) {
    sb.classList.add('open');
    getBackdrop().classList.add('show');
    // Stop the page behind the menu from also scrolling on a touch-drag —
    // all scroll input should go to the sidebar's own overflow area.
    lockBodyScroll();
  }
  function closeSidebar() {
    var sb = document.querySelector('.app-sidebar');
    if (!sb || !sb.classList.contains('open')) return; // avoid double-unlock (e.g. resize + click)
    sb.classList.remove('open');
    var bd = document.querySelector('.sidebar-backdrop');
    if (bd) bd.classList.remove('show');
    unlockBodyScroll();
  }

  document.addEventListener('click', function (e) {
    // theme toggle
    var t = e.target.closest('.theme-toggle');
    if (t) {
      var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(next);
      try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
      return;
    }
    // mobile sidebar open/close
    var toggle = e.target.closest('.sidebar-toggle');
    if (toggle) {
      var sb = document.querySelector('.app-sidebar');
      if (sb) { sb.classList.contains('open') ? closeSidebar() : openSidebar(sb); }
      return;
    }
    // tap backdrop to close
    if (e.target.closest('.sidebar-backdrop')) { closeSidebar(); return; }
    // tapping a sidebar link closes the menu (mobile)
    if (e.target.closest('.app-sidebar .nav-link') && window.innerWidth < 992) {
      closeSidebar();
    }
  });

  // Close menu / backdrop on resize up to desktop
  window.addEventListener('resize', function () {
    if (window.innerWidth >= 992) closeSidebar();
  });

  // ---- Keyboard shortcuts: press "g" then a letter to jump to a tab ----
  // Admin-configured via window.__dashboardShortcuts ({'g m': '/medicines', ...}).
  // Deliberately modifier-free (no Ctrl/Alt/Cmd) so this can never fight a
  // browser or OS shortcut — those always require a modifier key, this
  // scheme never uses one. Ignored entirely while typing in a field, while
  // a modifier is held, or while a Bootstrap modal is open.
  var pendingChord = false;
  var chordTimer = null;
  function isTypingTarget(el) {
    if (!el) return false;
    var tag = (el.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
  }

  // Single keydown listener for both Escape-closes-menu and the chord
  // shortcuts, so there's no implicit dependency on two separate listeners
  // happening to run in registration order.
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      closeSidebar();
      pendingChord = false;
      clearTimeout(chordTimer);
      return;
    }

    var map = window.__dashboardShortcuts;
    if (!map) return;
    if (e.ctrlKey || e.altKey || e.metaKey) return; // never intercept modified combos
    if (isTypingTarget(e.target)) return;
    if (document.querySelector('.modal.show')) return; // don't hijack keys inside an open dialog

    var key = (e.key || '').toLowerCase();
    if (!pendingChord) {
      if (key === 'g') {
        pendingChord = true;
        clearTimeout(chordTimer);
        chordTimer = setTimeout(function () { pendingChord = false; }, 1500);
      }
      return;
    }
    // second key of the chord
    pendingChord = false;
    clearTimeout(chordTimer);
    if (!/^[a-z0-9]$/.test(key)) return;
    var dest = map['g ' + key];
    if (dest) {
      e.preventDefault();
      window.location.href = dest;
    }
  });

  // ---- Highlight the active sidebar link by current path ----
  (function highlightActive() {
    var path = window.location.pathname;
    var links = document.querySelectorAll('.app-sidebar .nav-link');
    var best = null, bestLen = -1;
    links.forEach(function (a) {
      var href = a.getAttribute('href') || '';
      if (href === '/' ) return;
      if (path === href || path.indexOf(href + '/') === 0 || path === href) {
        if (href.length > bestLen) { best = a; bestLen = href.length; }
      }
    });
    if (best) best.classList.add('active');
  })();

  // ---- Button loading state on form submit (visual feedback) ----
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form) return;
    var btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn && !btn.classList.contains('is-loading')) {
      var method = (form.getAttribute('method') || 'get').toLowerCase();
      if (method === 'post') {
        btn.classList.add('is-loading');
        setTimeout(function () { btn.classList.remove('is-loading'); }, 8000);
      }
    }
  }, true);

  // ---- Subscription countdown ----
  // Elements carry the absolute expiry instant as a server-computed Unix
  // epoch (seconds) in data-countdown-end — timezone-safe (epoch is
  // absolute; the server's DATE + "23:59:59" assumption matches
  // AccessControl::subscriptionState()). Ticks once a minute (day/hour
  // granularity never needs finer than that), pauses while the tab is
  // hidden, and never re-fetches from the server — the value it started
  // with is all it ever needs.
  (function subscriptionCountdown() {
    var els = document.querySelectorAll('[data-countdown-end]');
    if (!els.length) return;
    var timer = null;
    function tick() {
      var now = Date.now();
      els.forEach(function (el) {
        var end = parseInt(el.getAttribute('data-countdown-end'), 10) * 1000;
        if (!end) return;
        var diff = end - now;
        if (diff <= 0) {
          el.textContent = 'Expired';
          el.classList.add('countdown-expired');
          return;
        }
        var days = Math.floor(diff / 86400000);
        var hours = Math.floor((diff % 86400000) / 3600000);
        el.textContent = days + ' Day' + (days === 1 ? '' : 's') + ' ' + hours + ' Hour' + (hours === 1 ? '' : 's') + ' Remaining';
      });
    }
    function start() { tick(); timer = setInterval(tick, 60000); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) stop(); else start();
    });
    start();
  })();
})();
