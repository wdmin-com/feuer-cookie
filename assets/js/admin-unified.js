/*
 * Feuer-Cookie 2.0.2 – einheitliche Admin-Tabellen.
 * Entwickler: Walter Färber · wdmin.com
 * Breite Tabellen scrollen innerhalb ihres Rahmens statt über den Rand zu laufen;
 * Datumsangaben brechen nicht um.
 */
(function () {
	'use strict';
	var wrap = document.querySelector('#wpbody-content');
	if (!wrap) { return; }
	var datePattern = /^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$|^\d{2}\.\d{2}\.(\d{4})?( \d{2}:\d{2})?$/;
	Array.prototype.forEach.call(wrap.querySelectorAll('table'), function (table) {
		if (table.closest('.form-table') || table.classList.contains('form-table')) { return; }
		var parent = table.parentElement;
		var scrolls = parent && (parent.classList.contains('fc-table-scroll') || parent.classList.contains('feuer-cookie-table-scroll') || /auto|scroll/.test(getComputedStyle(parent).overflowX));
		if (!scrolls) {
			var box = document.createElement('div');
			box.className = 'fc-table-scroll';
			parent.insertBefore(box, table);
			box.appendChild(table);
		}
		Array.prototype.forEach.call(table.querySelectorAll('td, th'), function (cell) {
			var text = (cell.textContent || '').trim();
			if (text.length <= 19 && datePattern.test(text)) { cell.classList.add('fc-nowrap'); }
		});
	});
	// Kennzahlen, die ein Datum statt einer Zahl zeigen, kleiner setzen.
	Array.prototype.forEach.call(wrap.querySelectorAll('.feuer-cookie-card__value'), function (el) {
		if (/[-.:]\d{2}.*\d{2}:\d{2}|^\D/.test((el.textContent || '').trim())) { el.classList.add('fc-kpi-text'); }
	});
}());
