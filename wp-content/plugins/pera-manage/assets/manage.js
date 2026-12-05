/* Pera Manage shell: same header/off-canvas class contract as the public site,
   without loading public analytics, consent, gallery or WhatsApp scripts. */
document.addEventListener('DOMContentLoaded', function () {
  var header = document.getElementById('site-header');
  var toggle = document.querySelector('.header-menu-toggle');
  var panel = document.getElementById('pera-offcanvas-menu');
  var close = document.querySelector('.offcanvas-close');
  var backdrop = document.querySelector('.offcanvas-backdrop');
  var lastFocus = null;
  var ticking = false;

  function syncHeader() {
    if (!header) return;
    var height = Math.round(header.getBoundingClientRect().height || header.offsetHeight || 0);
    if (height) {
      document.documentElement.style.setProperty('--header-height', height + 'px');
      document.documentElement.style.setProperty('--sticky-offset', height + 'px');
    }
    header.classList.toggle('is-scrolled', window.scrollY > 12);
    ticking = false;
  }
  function queueHeader() {
    if (ticking) return;
    ticking = true;
    window.requestAnimationFrame(syncHeader);
  }
  syncHeader();
  window.addEventListener('scroll', queueHeader, { passive: true });
  window.addEventListener('resize', queueHeader);

  if (!toggle || !panel || !close || !backdrop) return;
  function setOpen(open) {
    var wasOpen = document.body.classList.contains('is-nav-open');
    document.body.classList.toggle('is-nav-open', open);
    panel.inert = !open;
    panel.setAttribute('aria-hidden', String(!open));
    toggle.setAttribute('aria-expanded', String(open));
    if (open) {
      lastFocus = document.activeElement;
      close.focus();
    } else if (wasOpen) {
      (lastFocus && typeof lastFocus.focus === 'function' ? lastFocus : toggle).focus();
    }
  }
  setOpen(false);
  toggle.addEventListener('click', function () { setOpen(!document.body.classList.contains('is-nav-open')); });
  close.addEventListener('click', function () { setOpen(false); });
  backdrop.addEventListener('click', function () { setOpen(false); });
  panel.querySelectorAll('a').forEach(function (link) {
    link.addEventListener('click', function () { setOpen(false); });
  });
  document.addEventListener('keydown', function (event) {
    if (!document.body.classList.contains('is-nav-open')) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      setOpen(false);
    }
    if (event.key === 'Tab') {
      var items = Array.prototype.slice.call(panel.querySelectorAll('a[href], button:not([disabled])'));
      if (!items.length) return;
      var first = items[0], last = items[items.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
});

/* Progressive enhancement: fetch only the authenticated recent-content table. */
document.addEventListener('DOMContentLoaded', function () {
  var tabs = document.querySelector('.pm-recent-tabs');
  var results = document.getElementById('pm-recent-results');
  if (!tabs || !results || !window.fetch || !window.AbortController) return;
  var pending;
  tabs.addEventListener('click', async function (event) {
    var link = event.target.closest('a[href]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    event.preventDefault();
    if (pending) pending.abort();
    var controller = new AbortController();
    pending = controller;
    var url = new URL(link.href);
    url.searchParams.set('recent_fragment', '1');
    results.setAttribute('aria-busy', 'true');
    try {
      var response = await fetch(url.href, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
      if (!response.ok || response.redirected) throw new Error('Unable to load content');
      var doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      var table = doc.querySelector('.pm-table-wrap');
      if (!table) throw new Error('Missing content table');
      if (pending !== controller) return;
      results.replaceChildren(table);
      tabs.querySelectorAll('a').forEach(function (item) {
        var active = item === link;
        item.classList.toggle('btn--solid', active);
        item.classList.toggle('btn--ghost', !active);
        if (active) item.setAttribute('aria-current', 'page');
        else item.removeAttribute('aria-current');
      });
      history.replaceState(history.state, '', link.href);
    } catch (error) {
      if (error.name !== 'AbortError' && pending === controller) window.location.assign(link.href);
    } finally {
      if (pending === controller) {
        results.removeAttribute('aria-busy');
        pending = null;
      }
    }
  });
});
