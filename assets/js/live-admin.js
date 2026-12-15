/* Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com */
(function () {
	'use strict';
	var state = { selected: '', busy: false };
	var list = document.querySelector('[data-fc-live-sessions]');
	if (!list || typeof FeuerCookieLive === 'undefined') { return; }
	var timeline = document.querySelector('[data-fc-live-timeline]');
	var status = document.querySelector('[data-fc-live-status]');
	function request(action, extra) {
		var form = new URLSearchParams();
		form.set('action', action);
		form.set('nonce', FeuerCookieLive.nonce);
		Object.keys(extra || {}).forEach(function (key) { form.set(key, extra[key]); });
		return fetch(FeuerCookieLive.ajaxUrl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: form.toString()
		}).then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
		.then(function (r) { if (!r.success || !r.data) { throw new Error('AJAX'); } return r.data; });
	}
	function cell(row, text) { var c = document.createElement('td'); c.textContent = String(text); row.appendChild(c); return c; }
	function render(data) {
		['active', 'todayPageViews', 'todaySessions'].forEach(function (k) {
			var element = document.querySelector('[data-fc-live="' + k + '"]');
			if (element) { element.textContent = Number(data[k] || 0).toLocaleString('de-DE'); }
		});
		list.replaceChildren();
		if (!data.sessions || !data.sessions.length) {
			var r = document.createElement('tr'); var c = cell(r, 'Momentan keine aktiven Sitzungen mit Statistik-Freigabe.'); c.colSpan = 11; list.appendChild(r);
		} else {
			data.sessions.forEach(function (session) {
				var r = document.createElement('tr');
				var first = document.createElement('td'); var button = document.createElement('button');
				button.type = 'button'; button.className = 'button button-small';
				button.textContent = session.session.slice(0, 8) + '…';
				button.setAttribute('aria-label', 'Verlauf dieser Sitzung anzeigen');
				button.addEventListener('click', function () { state.selected = session.session; loadTimeline(); });
				first.appendChild(button); r.appendChild(first);
				cell(r, session.page); cell(r, session.source); cell(r, session.country || 'Unbekannt');
				cell(r, session.ip || 'Nicht gespeichert'); cell(r, session.device || 'Unbekannt');
				cell(r, (session.browser || 'Unbekannt') + ' / ' + (session.os || 'Unbekannt'));
				cell(r, Math.floor(Number(session.activeSeconds || 0) / 60) + ' min ' + (Number(session.activeSeconds || 0) % 60) + ' s');
				cell(r, session.pageViews); cell(r, session.lastSeen);
				var details = document.createElement('td');
				if (session.detailUrl) { var link = document.createElement('a'); link.href = session.detailUrl; link.className = 'button button-small'; link.textContent = 'Besucherprofil'; details.appendChild(link); }
				r.appendChild(details); list.appendChild(r);
			});
		}
		status.textContent = 'Stand: ' + data.timestamp + (data.sampled ? ' · max. 40 Sitzungen' : '');
	}
	function loadTimeline() {
		if (!state.selected) { return; }
		timeline.replaceChildren(); var loading = document.createElement('li'); loading.textContent = 'Laden …'; timeline.appendChild(loading);
		request('feuer_cookie_live_timeline', { session: state.selected }).then(function (data) {
			timeline.replaceChildren();
			if (!data.events || !data.events.length) {
				var empty = document.createElement('li'); empty.textContent = 'Keine Ereignisse gespeichert.'; timeline.appendChild(empty); return;
			}
			data.events.forEach(function (event) {
				var item = document.createElement('li'); var title = document.createElement('strong');
				title.textContent = event.type === 'page_view' ? 'Seite besucht' : event.type === 'link_click' ? 'Link angeklickt' : 'Aktivität';
				var line = document.createElement('div'); line.textContent = event.page + (event.detail ? ' · ' + event.detail : '');
				var time = document.createElement('small'); time.textContent = event.time;
				item.appendChild(title); item.appendChild(line); item.appendChild(time); timeline.appendChild(item);
			});
		}).catch(function () { timeline.replaceChildren(); var error = document.createElement('li'); error.textContent = 'Verlauf konnte nicht geladen werden.'; timeline.appendChild(error); });
	}
	function refresh() {
		if (state.busy || document.hidden) { return; } state.busy = true;
		request('feuer_cookie_live_snapshot').then(render).catch(function () {
			status.textContent = 'Daten nicht erreichbar (AJAX/DB überprüfen).';
	}).finally(function () { state.busy = false; });
	}
	refresh(); window.setInterval(refresh, 15000);
	document.addEventListener('visibilitychange', function () { if (!document.hidden) { refresh(); } });
}());
