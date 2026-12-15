/* Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com */
/* Feuer-Cookie 1.27.29 – local SVG country map, no external scripts or calls. */
(function () {
  'use strict';

  function formatNumber(number) {
    return new Intl.NumberFormat('de-DE').format(Number(number) || 0);
  }

  function createCountryLink(root, code) {
    var base = root.getAttribute('data-link-base') || 'admin.php';
    var url = new URL(base, window.location.href);
    url.searchParams.set('page', 'feuer-cookie-visitors');
    url.searchParams.set('country', code);
    url.searchParams.set('from', root.getAttribute('data-date-from') || '');
    url.searchParams.set('to', root.getAttribute('data-date-to') || '');
    return url.toString();
  }

  function intensity(count, max) {
    if (count <= 0 || max <= 0) { return 0; }
    if (max === 1) { return 5; }
    var ratio = Math.log(1 + count) / Math.log(1 + max);
    return Math.max(1, Math.min(5, Math.ceil(ratio * 5)));
  }

  function initializeWorldMap(root) {
    var rows;
    try { rows = JSON.parse(root.getAttribute('data-rows') || '{}'); }
    catch (error) { rows = {}; }
    var info = root.querySelector('[data-feuer-world-info]');
    var zoom = root.querySelector('[data-feuer-world-zoom]');
    if (zoom) {
      zoom.addEventListener('click', function () {
        var expanded = root.classList.toggle('is-zoomed');
        zoom.textContent = expanded ? 'Gesamtansicht' : 'Karte vergrößern';
        zoom.setAttribute('aria-pressed', expanded ? 'true' : 'false');
      });
    }
    var paths = root.querySelectorAll('svg [data-country]');
    var max = Object.keys(rows).reduce(function (peak, code) {
      return Math.max(peak, Number(rows[code].sessions) || 0);
    }, 0);

    paths.forEach(function (path) {
      var code = path.getAttribute('data-country');
      var data = rows[code] || {};
      var country = data.name && data.name !== code ? data.name : (path.getAttribute('data-name') || code);
      var sessions = Number(data.sessions) || 0;
      var views = Number(data.views) || 0;
      var description = country + ': ' + formatNumber(sessions) + ' Sitzungen, ' + formatNumber(views) + ' Seitenaufrufe';
      var level = intensity(sessions, max);

      path.classList.add('feuer-world-level-' + level);
      if (!code) { return; }
      path.setAttribute('role', 'link');
      path.setAttribute('tabindex', sessions > 0 ? '0' : '-1');
      path.setAttribute('aria-label', description + '. Besucherliste anzeigen.');
      var title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
      title.textContent = description;
      path.appendChild(title);
      path.addEventListener('mouseenter', function () { if (info) { info.textContent = description; } });
      path.addEventListener('focus', function () { if (info) { info.textContent = description; } });
      path.addEventListener('click', function () { window.location.assign(createCountryLink(root, code)); });
      path.addEventListener('keydown', function (event) {
        if ('Enter' === event.key || ' ' === event.key) {
          event.preventDefault();
          window.location.assign(createCountryLink(root, code));
        }
      });
    });
  }

  function initialize() {
    document.querySelectorAll('[data-feuer-world-map]').forEach(initializeWorldMap);
  }

  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initialize); }
  else { initialize(); }
})();
