/*
 * Feuer-Cookie 2.0 – Admin-Skript: Diagramm-Reiter, „Was ist neu“, Cookie-Scanner.
 *
 * Entwickler: Walter Färber · https://wdmin.com
 */
(function () {
	'use strict';

	var cfg = window.FeuerCookieAdminV2 || {};

	// Diagramm-Reiter (Pfeiltasten wie bei ARIA-Tabs).
	Array.prototype.forEach.call(document.querySelectorAll('[data-fc2-chart]'), function (chart) {
		var tabs = Array.prototype.slice.call(chart.querySelectorAll('[data-fc2-tab]'));
		function select(tab, focus) {
			tabs.forEach(function (t) {
				var on = t === tab;
				t.setAttribute('aria-selected', on ? 'true' : 'false');
				t.tabIndex = on ? 0 : -1;
				var pane = chart.querySelector('[data-fc2-pane="' + t.getAttribute('data-fc2-tab') + '"]');
				if (pane) { pane.hidden = !on; }
			});
			if (focus) { tab.focus(); }
		}
		tabs.forEach(function (tab, i) {
			tab.addEventListener('click', function () { select(tab, false); });
			tab.addEventListener('keydown', function (e) {
				var next = null;
				if (e.key === 'ArrowRight') { next = tabs[(i + 1) % tabs.length]; }
				if (e.key === 'ArrowLeft') { next = tabs[(i - 1 + tabs.length) % tabs.length]; }
				if (e.key === 'Home') { next = tabs[0]; }
				if (e.key === 'End') { next = tabs[tabs.length - 1]; }
				if (next) { e.preventDefault(); select(next, true); }
			});
		});
	});

	// „Was ist neu“ ausblenden.
	Array.prototype.forEach.call(document.querySelectorAll('[data-fc2-news-close]'), function (btn) {
		btn.addEventListener('click', function () {
			var card = btn.closest('[data-fc2-news]');
			if (card) { card.hidden = true; }
			var body = new URLSearchParams();
			body.set('action', 'feuer_cookie_news_seen');
			body.set('nonce', cfg.newsNonce || '');
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).catch(function () {});
		});
	});

	// Cookie-Scanner: Seiten derselben Domain in unsichtbaren Rahmen laden.
	var scanner = document.querySelector('[data-fc2-scanner]');
	if (scanner) {
		var startBtn = scanner.querySelector('[data-fc2-scan-start]');
		var status = scanner.querySelector('[data-fc2-scan-status]');
		var holder = scanner.querySelector('[data-fc2-scan-frames]');
		var urls = [];
		try { urls = JSON.parse(scanner.getAttribute('data-urls') || '[]'); } catch (e) { urls = []; }

		var found = { cookies: {}, storage: {}, hosts: {} };
		function collect(win) {
			try {
				(win.document.cookie || '').split(';').forEach(function (part) {
					var name = part.split('=')[0].trim();
					if (name) { found.cookies[name] = true; }
				});
			} catch (e) { /* kein Zugriff */ }
			try {
				for (var i = 0; i < win.localStorage.length; i++) { found.storage[win.localStorage.key(i)] = true; }
			} catch (e) { /* kein Zugriff */ }
			try {
				win.performance.getEntriesByType('resource').forEach(function (entry) {
					try {
						var u = new URL(entry.name);
						if (/^https?:$/.test(u.protocol) && u.hostname !== location.hostname) { found.hosts[u.hostname] = true; }
					} catch (e) { /* ungültig */ }
				});
			} catch (e) { /* kein Zugriff */ }
		}
		function loadOne(url) {
			return new Promise(function (resolve) {
				var frame = document.createElement('iframe');
				frame.setAttribute('aria-hidden', 'true');
				frame.tabIndex = -1;
				frame.style.cssText = 'position:absolute;width:1024px;height:768px;left:-10000px;top:0;border:0';
				var done = false;
				function finish() {
					if (done) { return; }
					done = true;
					try { collect(frame.contentWindow); } catch (e) { /* ignorieren */ }
					frame.remove();
					resolve();
				}
				frame.addEventListener('load', function () { setTimeout(finish, 3500); });
				setTimeout(finish, 15000);
				frame.src = url;
				holder.appendChild(frame);
			});
		}
		startBtn.addEventListener('click', function () {
			startBtn.disabled = true;
			holder.hidden = false;
			collect(window);
			var chain = Promise.resolve();
			urls.forEach(function (url, i) {
				chain = chain.then(function () {
					status.textContent = 'Seite ' + (i + 1) + ' von ' + urls.length + ' wird geprüft …';
					return loadOne(url);
				});
			});
			chain.then(function () {
				status.textContent = 'Ergebnis wird gespeichert …';
				var body = new URLSearchParams();
				body.set('action', 'feuer_cookie_scan_save');
				body.set('nonce', cfg.scanNonce || '');
				body.set('payload', JSON.stringify({ pages: urls.length, cookies: Object.keys(found.cookies), storage: Object.keys(found.storage), hosts: Object.keys(found.hosts) }));
				return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
			}).then(function (res) {
				if (res && res.success) {
					status.textContent = 'Fertig: ' + res.data.cookies + ' Cookies, ' + res.data.hosts + ' externe Hosts. Seite wird neu geladen …';
					setTimeout(function () { location.reload(); }, 800);
				} else {
					status.textContent = 'Speichern fehlgeschlagen.';
					startBtn.disabled = false;
				}
			}).catch(function () {
				status.textContent = 'Scan fehlgeschlagen.';
				startBtn.disabled = false;
			});
		});
	}
}());
