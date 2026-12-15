/* Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com */
(function ($) {
	'use strict';

	$(function () {
		var adminData = window.FeuerCookieAdmin || {};

		$('[data-feuer-cookie-diagnostic-test]').on('click', function () {
			var $button = $(this);
			var $status = $('[data-feuer-cookie-diagnostic-result]');
			$button.prop('disabled', true);
			$status.text('Prüfung läuft …');
			$.post(adminData.ajaxUrl, {action: 'feuer_cookie_diagnostic_ping', nonce: adminData.nonce})
			.done(function (result) {
				if (!result || !result.success || !result.data) { $status.text('AJAX antwortet, aber der Test ist fehlgeschlagen.'); return; }
				var data = result.data;
				$status.text('AJAX erreichbar · Statistik-Tabelle: ' + (data.events_table ? 'vorhanden' : 'fehlt') + ' · DB-Lesezugriff: ' + (data.db_readable ? 'OK' : 'FEHLER') + ' · Events schreiben: ' + (data.events_writeable ? 'OK' : 'FEHLER') + ' · Diagnose-Aufräumen: ' + (data.events_probe_cleanup ? 'OK' : 'FEHLER') + ' · Anonyme Zugriffe: ' + (data.traffic_table ? 'Tabelle OK' : 'Tabelle FEHLT') + ' · Lesen: ' + (data.traffic_readable ? 'OK' : 'FEHLER') + ' · Schreiben: ' + (data.traffic_writeable ? 'OK' : 'FEHLER') + ' · Letzter Consent-Aufruf: ' + (data.last_page_view || 'keiner'));
			})
			.fail(function () { $status.text('AJAX-Test fehlgeschlagen. Bitte Netzwerkanfrage, Rechte und Serverlog prüfen.'); })
			.always(function () { $button.prop('disabled', false); });
		});


		$('[data-feuer-utm-builder]').each(function () {
			var $builder = $(this);
			var $result = $builder.find('[data-feuer-utm-result]');
			var $status = $builder.find('[data-feuer-utm-status]');
			function token(value, max) {
				value = String(value || '').trim().toLowerCase();
				if (value.length > max || !/^[a-z0-9][a-z0-9._-]*$/.test(value)) { return ''; }
				if (/[0-9]{11,}|[a-f0-9]{24,}|[a-f0-9]{8}-[a-f0-9]{4}-/.test(value)) { return ''; }
				return value;
			}
			$builder.find('[data-feuer-utm-generate]').on('click', function () {
				var source = token($builder.find('[data-feuer-utm-source]').val(), 64);
				var medium = token($builder.find('[data-feuer-utm-medium]').val(), 48);
				var campaignInput = $builder.find('[data-feuer-utm-campaign]').val();
				var campaign = token(campaignInput, 96);
				var target;
				try { target = new URL($builder.find('[data-feuer-utm-page]').val(), window.location.href); }
				catch (error) { $status.text('Ungültige Zielseite.'); return; }
				if (target.origin !== window.location.origin || !source || !medium || (campaignInput && !campaign)) {
					$result.val('');
					$status.text('Bitte gültige Quelle, Medium und Kampagne ohne personenbezogene Daten eingeben.');
					return;
				}
				target.searchParams.set('utm_source', source);
				target.searchParams.set('utm_medium', medium);
				if (campaign) { target.searchParams.set('utm_campaign', campaign); }
				target.hash = '';
				$result.val(target.toString());
				$status.text('Kampagnenlink erstellt.');
			});
			$builder.find('[data-feuer-utm-copy]').on('click', function () {
				var value = $result.val();
				if (!value) { $status.text('Bitte zuerst einen Link erstellen.'); return; }
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(value).then(function () { $status.text('Link kopiert.'); })
						.catch(function () { $status.text('Kopieren nicht erlaubt. Link manuell markieren.'); });
				} else { $result.trigger('focus').trigger('select'); $status.text('Link markieren und kopieren.'); }
			});
		});

		$('[data-feuer-cookie-media]').on('click', function (event) {
			event.preventDefault();

			var $button = $(this);
			var target = $button.data('target');
			var $field = $(target);

			if (!$field.length || typeof wp === 'undefined' || !wp.media) {
				return;
			}

			var frame = wp.media({
				title: 'Logo auswählen',
				button: {
					text: 'Logo übernehmen'
				},
				multiple: false
			});

			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();

				if (attachment && attachment.url) {
					$field.val(attachment.url).trigger('change');
				}
			});

			frame.open();
		});

		(function syncDemoModeControls() {
			var $inputs = $('input[name="demo_mode"]');

			if ($inputs.length < 2) {
				return;
			}

			$inputs.eq(1).prop('disabled', true).closest('tr').hide();
		}());

		$('[data-feuer-cookie-clear-browser-consent]').on('click', function (event) {
			var $button = $(this);
			var $result = $('[data-feuer-cookie-clear-browser-consent-result]');

			event.preventDefault();

			if (!adminData.ajaxUrl || !adminData.nonce) {
				return;
			}

			$button.prop('disabled', true);
			$result.prop('hidden', false).removeClass('notice-success notice-error').text('');

			$.ajax({
				url: adminData.ajaxUrl,
				method: 'POST',
				headers: { 'X-Feuer-Cookie-Ping': '1' },
				data: {
					action: 'feuer_cookie_set_consent',
					nonce: adminData.nonce,
					decision: 'delete_consent',
					current_url: adminData.currentUrl || window.location.href
				}
			}).done(function (response) {
				if (adminData.localStorageKey && window.localStorage) {
					try {
						window.localStorage.removeItem(adminData.localStorageKey);
					} catch (error) {
						/* noop */
					}
				}

				if (response && response.success) {
					$result.addClass('notice-success').text((adminData.messages && adminData.messages.cleared) || 'Einwilligung gelöscht.');
					return;
				}

				$result.addClass('notice-error').text((adminData.messages && adminData.messages.error) || 'Löschen fehlgeschlagen.');
			}).fail(function () {
				$result.addClass('notice-error').text((adminData.messages && adminData.messages.error) || 'Löschen fehlgeschlagen.');
			}).always(function () {
				$button.prop('disabled', false);
			});
		});

		$('[data-feuer-cookie-dashboard-widget]').on('click', '[data-feuer-cookie-dashboard-tab]', function () {
			var $button = $(this);
			var $widget = $button.closest('[data-feuer-cookie-dashboard-widget]');
			var tab = $button.attr('data-feuer-cookie-dashboard-tab');

			$widget.find('[data-feuer-cookie-dashboard-tab]')
				.removeClass('is-active')
				.attr('aria-selected', 'false')
				.attr('tabindex', '-1');
			$button.addClass('is-active').attr('aria-selected', 'true').attr('tabindex', '0');

			$widget.find('[data-feuer-cookie-dashboard-panel]').prop('hidden', true).removeClass('is-active');
			$widget.find('[data-feuer-cookie-dashboard-panel="' + tab + '"]').prop('hidden', false).addClass('is-active');
		});

		$('[data-feuer-cookie-dashboard-widget]').on('keydown', '[data-feuer-cookie-dashboard-tab]', function (event) {
			var $tabs = $(this).closest('[data-feuer-cookie-dashboard-widget]').find('[data-feuer-cookie-dashboard-tab]');
			var index = $tabs.index(this);
			var targetIndex = index;

			if ('ArrowRight' === event.key || 'ArrowDown' === event.key) {
				targetIndex = (index + 1) % $tabs.length;
			} else if ('ArrowLeft' === event.key || 'ArrowUp' === event.key) {
				targetIndex = (index - 1 + $tabs.length) % $tabs.length;
			} else if ('Home' === event.key) {
				targetIndex = 0;
			} else if ('End' === event.key) {
				targetIndex = $tabs.length - 1;
			} else {
				return;
			}

			event.preventDefault();
			$tabs.eq(targetIndex).trigger('focus').trigger('click');
		});
	});
}(jQuery));
