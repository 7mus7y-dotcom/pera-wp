/* The same navigation is a persistent desktop rail and a mobile disclosure. */
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.getElementById('pm-toggle');
  const links = document.getElementById('pm-links');
  const mobile = matchMedia('(max-width: 940px)');
  function show(open) {
    links.hidden = !open;
    toggle.setAttribute('aria-expanded',String(open));
  }
  function sync() {
    toggle.hidden = !mobile.matches;
    show(!mobile.matches);
  }
  sync();
  mobile.addEventListener('change',sync);
  toggle.addEventListener('click', () => show(links.hidden));
  document.addEventListener('keydown', event => {
    if (mobile.matches && event.key === 'Escape' && !links.hidden) {
      show(false);
      toggle.focus();
    }
  });

  // This renderer is shared with wp-admin. Keep the adaptation local to Manage.
  const report = document.querySelector('.pm-performance');
  if (report) {
    for (const [selector, classes] of [
      ['.card-shell', 'pera-card'], ['.pm-stats', 'pera-grid'],
      ['.pm-filters', 'pera-row pera-card'], ['label','pera-field'],
      ['select, input:not([type=hidden])','pera-input'], ['button.btn','pera-btn pera-btn--primary'],
      ['.pera-performance-table-wrap','pera-scroll'], ['.pera-performance-table','pera-table'],
      ['h2','pera-heading']
    ]) {
      report.querySelectorAll(selector).forEach(node => node.classList.add(...classes.split(' ')));
    }
  }
});

// Resolve light-dark() through a real property before passing colours to canvas.
document.addEventListener('DOMContentLoaded', () => {
  const chart = window.Chart?.getChart?.('pera-visits-by-day-chart');
  if (!chart) return;
  const probe = document.createElement('span');
  probe.hidden = true;
  document.body.append(probe);
  function colour(token) {
    probe.style.color = 'var(--pera-ui-' + token + ')';
    return getComputedStyle(probe).color;
  }
  function refresh() {
    const ink = colour('muted');
    const line = colour('line');
    chart.data.datasets.forEach((series,index) => {
      series.borderColor = series.backgroundColor = colour(index ? 'positive' : 'link');
    });
    chart.options.plugins.legend.labels.color = ink;
    for (const axis of Object.values(chart.options.scales)) {
      axis.ticks.color = ink;
      axis.grid.color = line;
    }
    chart.update('none');
  }
  refresh();
  new MutationObserver(refresh).observe(document.documentElement, {attributes:true, attributeFilter:['data-appearance']});
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change',refresh);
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
        item.classList.toggle('pera-btn--primary', active);
        item.classList.toggle('pera-btn--secondary', !active);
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
