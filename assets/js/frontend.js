/* Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com */
(function () {
	'use strict';
	var reopenPanelCount = 0;
	var bodyOverflowBeforeReopen = '';
	var trackingAllowed = false;
	var activeSince = 0;
	var activeMs = 0;
	var engagementHooksBound = false;
	var maxScrollDepth = 0;
	var attributionOnEntry = captureEntryAttribution();
	var pendingAttributionKey = 'feuer-cookie-attribution-consented';

	function safeCampaignToken(value, maximum) {
		if (typeof value !== 'string' || value.length > maximum || !/^[a-z0-9][a-z0-9._-]*$/i.test(value)) { return ''; }
		if (/[0-9]{11,}|[a-f0-9]{24,}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-/i.test(value)) { return ''; }
		return value.toLowerCase();
	}

	function safeRefererHost(referrer) {
		try {
			var parsed = new URL(referrer);
			return /^[a-z0-9.-]+$/i.test(parsed.hostname) && parsed.hostname.length <= 191 ? parsed.hostname.toLowerCase() : '';
		} catch (error) { return ''; }
	}

	function captureEntryAttribution() {
		var search = new URLSearchParams(window.location.search || '');
		return {
			referrer_host: safeRefererHost(document.referrer || ''),
			utm_source: safeCampaignToken(search.get('utm_source') || '', 64),
			utm_medium: safeCampaignToken(search.get('utm_medium') || '', 48),
			utm_campaign: safeCampaignToken(search.get('utm_campaign') || '', 96)
		};
	}

	function saveAttributionAfterConsent(preferences) {
		var approved = !!(preferences && preferences.categories && preferences.categories.statistics
			&& preferences.vendors && preferences.vendors.feuer_cookie_statistics);
		try {
			if (approved) {
				sessionStorage.setItem(pendingAttributionKey, JSON.stringify({ value: attributionOnEntry, expires: Date.now() + 300000 }));
			} else {
				sessionStorage.removeItem(pendingAttributionKey);
			}
		} catch (error) { /* Browsers can disable session storage. */ }
	}

	function getAttributionForPageView() {
		try {
			var raw = sessionStorage.getItem(pendingAttributionKey);
			if (raw) {
				var item = JSON.parse(raw);
				if (item && item.expires > Date.now() && item.value) { return item.value; }
				sessionStorage.removeItem(pendingAttributionKey);
			}
		} catch (error) { /* Fall back to the document's current referral. */ }
		return attributionOnEntry;
	}

	function clearPendingAttribution() {
		try { sessionStorage.removeItem(pendingAttributionKey); } catch (error) { /* noop */ }
	}

	function getConsentRoot(element) {
		if (!element) {
			return document.querySelector('[data-feuer-cookie-consent]');
		}

		var closestMatrix = element.closest('[data-feuer-cookie-consent]');
		if (closestMatrix) { return closestMatrix; }
		var host = element.closest('.feuer-cookie-reopen__panel, [data-feuer-cookie-banner]');
		return (host && host.querySelector('[data-feuer-cookie-consent]')) || document.querySelector('[data-feuer-cookie-consent]');
	}

	function getCategoryInput(root, category) {
		return root ? root.querySelector('[data-feuer-cookie-category="' + category + '"]') : null;
	}

	function getVendorInputs(root, category) {
		if (!root) {
			return [];
		}

		return Array.prototype.slice.call(
			root.querySelectorAll('[data-feuer-cookie-category-parent="' + category + '"]')
		);
	}

	function updateCategoryState(root, category) {
		var categoryInput = getCategoryInput(root, category);
		var vendorInputs = getVendorInputs(root, category);
		var enabledInputs;
		var checkedInputs;

		if (!categoryInput || categoryInput.disabled || !vendorInputs.length) {
			return;
		}

		enabledInputs = vendorInputs.filter(function (input) {
			return !input.disabled;
		});

		if (!enabledInputs.length) {
			categoryInput.checked = false;
			categoryInput.indeterminate = false;
			return;
		}

		checkedInputs = enabledInputs.filter(function (input) {
			return input.checked;
		});

		categoryInput.checked = checkedInputs.length > 0;
		categoryInput.indeterminate = checkedInputs.length > 0 && checkedInputs.length < enabledInputs.length;
	}

	function syncVendorsFromCategory(root, category, checked) {
		getVendorInputs(root, category).forEach(function (input) {
			if (!input.disabled) {
				input.checked = checked;
			}
		});

		updateCategoryState(root, category);
	}

	function collectPreferences(root) {
		var categories = {};
		var vendors = {};

		if (!root) {
			return {
				categories: categories,
				vendors: vendors
			};
		}

		root.querySelectorAll('[data-feuer-cookie-category]').forEach(function (input) {
			categories[input.getAttribute('data-feuer-cookie-category')] = !!input.checked;
		});

		root.querySelectorAll('[data-feuer-cookie-vendor]').forEach(function (input) {
			vendors[input.getAttribute('data-feuer-cookie-vendor')] = !!input.checked;
		});

		return {
			categories: categories,
			vendors: vendors
		};
	}

	function setButtonsDisabled(root, disabled) {
		var host = root && root.closest('.feuer-cookie-reopen__panel, [data-feuer-cookie-banner]');
		(host || root || document).querySelectorAll('[data-feuer-cookie-decision]').forEach(function (button) {
			button.disabled = !!disabled;
		});
		document.querySelectorAll('[data-feuer-cookie-allow-service]').forEach(function (button) {
			button.disabled = !!disabled;
		});
	}

	function getLocalStorage() {
		try {
			return window.localStorage;
		} catch (error) {
			return null;
		}
	}

	function syncLocalStorage(record) {
		var storage = getLocalStorage();

		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.localStorageKey || !storage) {
			return;
		}

		try {
			storage.setItem(FeuerCookieData.localStorageKey, JSON.stringify(record || {}));
		} catch (error) {
			/* noop */
		}
	}

	function clearLocalStorage() {
		var storage = getLocalStorage();

		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.localStorageKey || !storage) {
			return;
		}

		try {
			storage.removeItem(FeuerCookieData.localStorageKey);
		} catch (error) {
			/* noop */
		}
	}

	function updateGtmConsent(consent) {
		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.gtmConsentMode || !consent) {
			return;
		}

		window.dataLayer = window.dataLayer || [];
		if (typeof window.gtag === 'function') {
			window.gtag('consent', 'update', consent);
		} else {
			window.dataLayer.push(['consent', 'update', consent]);
		}
	}

	function showDecisionError(message, root) {
		var host = root && root.closest('.feuer-cookie-reopen__panel, [data-feuer-cookie-banner]');
		var error = host ? host.querySelector('[data-feuer-cookie-error]') : document.querySelector('[data-feuer-cookie-error]');
		if (error) {
			error.textContent = message;
			error.removeAttribute('hidden');
		} else {
			console.warn('Feuer-Cookie: ' + message);
		}
	}

	function requestFreshNonce() {
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_get_nonce');
		return fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			},
			body: payload.toString()
		}).then(function (r) { return r.json(); }).then(function (result) {
			if (!result || !result.success || !result.data || !result.data.nonce) {
				throw new Error('Nonce konnte nicht erneuert werden');
			}
			FeuerCookieData.nonce = result.data.nonce;
			return result.data.nonce;
		});
	}

	function postDecision(decision, root, extraData) {
		var extra = extraData || {};
		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.ajaxUrl) {
			return Promise.resolve();
		}

		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_set_consent');
		payload.set('nonce', FeuerCookieData.nonce);
		payload.set('decision', decision);
		payload.set('current_url', window.location.href || FeuerCookieData.currentUrl || '/');
		if (extra.service) { payload.set('service', extra.service); }
		if (!extra.skipPreferences) {
			payload.set('preferences', JSON.stringify(collectPreferences(root)));
		}
		function send(allowNonceRetry) {
			return fetch(FeuerCookieData.ajaxUrl, {
				method: 'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Feuer-Cookie-Ping': '1'},
				body: payload.toString(),
				credentials: 'same-origin',
				cache: 'no-store'
			}).then(function (response) {
				if (response.status === 403 && allowNonceRetry) {
					return requestFreshNonce().then(function (nonce) {
						payload.set('nonce', nonce);
						return send(false);
					});
				}
				return response.json();
			});
		}

		setButtonsDisabled(root, true);
		var host = root && root.closest('.feuer-cookie-reopen__panel, [data-feuer-cookie-banner]');
		var existingError = host ? host.querySelector('[data-feuer-cookie-error]') : document.querySelector('[data-feuer-cookie-error]');
		if (existingError) { existingError.setAttribute('hidden', 'hidden'); }
		return send(true).then(function (response) {
			setButtonsDisabled(root, false);
			if (!response || !response.success || !response.data) {
				showDecisionError('Die Auswahl konnte nicht gespeichert werden. Bitte erneut versuchen.', root);
				return;
			}
			if (response.data.clearClientStorage) { clearLocalStorage(); }
			else { syncLocalStorage(response.data.consentRecord || {}); }
			saveAttributionAfterConsent(response.data.preferences || {});
			updateGtmConsent(response.data.gtmConsent || FeuerCookieData.gtmConsent);
			if (response.data.demoMode) { return; }
			markConsentReload();
			window.location.href = response.data.redirect || window.location.href;
		}).catch(function () {
			setButtonsDisabled(root, false);
			showDecisionError('Die Auswahl konnte nicht gesendet werden. Bitte Verbindung prüfen und erneut versuchen.', root);
		});
	}


	var scrollLockTouchStartY = 0;
	var scrollLockHandlersBound = false;
	var scrollLockPageY = 0;
	var scrollLockBodyStyle = null;

	function hasVisibleConsentOverlay() {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		var popup = document.querySelector('.feuer-cookie-reopen__panel:not([hidden])');
		return !!((banner && !banner.hasAttribute('hidden')) || popup);
	}

	function findScrollableAncestor(node, boundary) {
		var current = node;

		while (current && current !== boundary && current !== document.body) {
			var styles = window.getComputedStyle(current);
			var overflowY = styles ? styles.overflowY : '';

			if (current.scrollHeight > current.clientHeight + 1 && ('auto' === overflowY || 'scroll' === overflowY)) {
				return current;
			}

			current = current.parentElement;
		}

		return boundary || null;
	}

	function canScrollElement(element, deltaY) {
		if (!element) {
			return false;
		}

		if (element.scrollHeight <= element.clientHeight + 1) {
			return false;
		}

		if (deltaY < 0) {
			return element.scrollTop + element.clientHeight < element.scrollHeight - 1;
		}

		if (deltaY > 0) {
			return element.scrollTop > 0;
		}

		return true;
	}

	function handleScrollLockTouchStart(event) {
		if (!hasVisibleConsentOverlay()) {
			return;
		}

		if (event.touches && event.touches.length > 0) {
			scrollLockTouchStartY = event.touches[0].clientY;
		}
	}

	function handleScrollLockTouchMove(event) {
		var target;
		var boundary;
		var scrollable;
		var currentY;
		var deltaY;

		if (!hasVisibleConsentOverlay()) {
			return;
		}

		target = event.target;
		boundary = target ? target.closest('.feuer-cookie-banner__body, .feuer-cookie-ui-v2__scroll, .feuer-cookie-reopen__panel') : null;

		if (!boundary) {
			event.preventDefault();
			return;
		}

		currentY = event.touches && event.touches.length > 0 ? event.touches[0].clientY : scrollLockTouchStartY;
		deltaY = currentY - scrollLockTouchStartY;
		scrollable = findScrollableAncestor(target, boundary);

		if (!canScrollElement(scrollable, deltaY)) {
			event.preventDefault();
		}
	}

	function setTouchScrollLock(locked) {
		if (locked) {
			if (!document.body.classList.contains('feuer-cookie-lock-scroll')) {
				scrollLockPageY = window.scrollY || window.pageYOffset || 0;
				scrollLockBodyStyle = {
					position: document.body.style.position,
					top: document.body.style.top,
					width: document.body.style.width
				};
				document.body.style.position = 'fixed';
				document.body.style.top = '-' + scrollLockPageY + 'px';
				document.body.style.width = '100%';
			}
			document.documentElement.classList.add('feuer-cookie-lock-scroll');
			document.body.classList.add('feuer-cookie-lock-scroll');
			if (!scrollLockHandlersBound) {
				document.addEventListener('touchstart', handleScrollLockTouchStart, { passive: true });
				document.addEventListener('touchmove', handleScrollLockTouchMove, { passive: false });
				scrollLockHandlersBound = true;
			}
			return;
		}
		var wasLocked = document.body.classList.contains('feuer-cookie-lock-scroll');
		document.documentElement.classList.remove('feuer-cookie-lock-scroll');
		document.body.classList.remove('feuer-cookie-lock-scroll');
		if (wasLocked && scrollLockBodyStyle) {
			document.body.style.position = scrollLockBodyStyle.position;
			document.body.style.top = scrollLockBodyStyle.top;
			document.body.style.width = scrollLockBodyStyle.width;
			scrollLockBodyStyle = null;
			window.scrollTo(0, scrollLockPageY);
		}
		if (scrollLockHandlersBound) {
			document.removeEventListener('touchstart', handleScrollLockTouchStart);
			document.removeEventListener('touchmove', handleScrollLockTouchMove);
			scrollLockHandlersBound = false;
		}
	}

	function bindDecisionButtons() {
		document.querySelectorAll('[data-feuer-cookie-decision]').forEach(function (button) {
			function submitDecision() {
				if (button.disabled || 'true' === button.getAttribute('data-feuer-cookie-pending')) {
					return;
				}

				button.setAttribute('data-feuer-cookie-pending', 'true');
				var root = getConsentRoot(button);

				postDecision(button.getAttribute('data-feuer-cookie-decision'), root).then(function () {
					button.removeAttribute('data-feuer-cookie-pending');
				});
			}

			/*
			 * Only a real click/tap is a decision. The former touchend handler also fired
			 * when a finger scrolling the banner was lifted over a button and could record
			 * consent that was never given. data-feuer-cookie-pending prevents double posts.
			 */
			button.addEventListener('click', submitDecision);
		});
	}

	function bindConsentMatrix(root) {
		if (!root) {
			return;
		}

		root.querySelectorAll('[data-feuer-cookie-category]').forEach(function (input) {
			var category = input.getAttribute('data-feuer-cookie-category');

			updateCategoryState(root, category);

			input.addEventListener('change', function () {
				syncVendorsFromCategory(root, category, input.checked);
			});
		});

		root.querySelectorAll('[data-feuer-cookie-vendor]').forEach(function (input) {
			input.addEventListener('change', function () {
				updateCategoryState(root, input.getAttribute('data-feuer-cookie-category-parent'));
			});
		});
	}

	function setCategoryDetailsState(button, details, expanded) {
		var openLabel;
		var closedLabel;

		if (!button || !details) {
			return;
		}

		openLabel = button.getAttribute('data-feuer-cookie-label-open') || 'Dienste ausblenden';
		closedLabel = button.getAttribute('data-feuer-cookie-label-closed') || 'Dienste anzeigen';

		if (expanded) {
			details.removeAttribute('hidden');
			button.setAttribute('aria-expanded', 'true');
			button.textContent = openLabel;
			return;
		}

		details.setAttribute('hidden', 'hidden');
		button.setAttribute('aria-expanded', 'false');
		button.textContent = closedLabel;
	}

	function bindCategoryDetails(root) {
		if (!root) {
			return;
		}

		root.querySelectorAll('[data-feuer-cookie-category-toggle]').forEach(function (button) {
			var category = button.getAttribute('data-feuer-cookie-category-toggle');
			var details = root.querySelector('[data-feuer-cookie-category-details="' + category + '"]');

			if (!details) {
				return;
			}

			setCategoryDetailsState(button, details, !details.hasAttribute('hidden'));

			button.addEventListener('click', function () {
				var shouldExpand = details.hasAttribute('hidden');

				root.querySelectorAll('[data-feuer-cookie-category-toggle]').forEach(function (otherButton) {
					var otherCategory = otherButton.getAttribute('data-feuer-cookie-category-toggle');
					var otherDetails;

					if (otherButton === button) {
						return;
					}

					otherDetails = root.querySelector('[data-feuer-cookie-category-details="' + otherCategory + '"]');

					if (otherDetails) {
						setCategoryDetailsState(otherButton, otherDetails, false);
					}
				});

				setCategoryDetailsState(button, details, shouldExpand);
			});
		});
	}

	function setElementVisibility(element, visible) {
		if (!element) {
			return false;
		}

		if (visible) {
			element.removeAttribute('hidden');
			return true;
		}

		element.setAttribute('hidden', 'hidden');
		return false;
	}

	function toggleElementVisibility(element) {
		if (!element) {
			return false;
		}

		return setElementVisibility(element, element.hasAttribute('hidden'));
	}

	function openReopenPanels() {
		document.querySelectorAll('[data-feuer-cookie-panel]').forEach(function (panel) {
			setReopenPanelState(panel, true, false);
		});
	}

	function setReopenPanelState(panel, expanded, restoreFocus) {
		var openButton = panel ? panel.querySelector('[data-feuer-cookie-open]') : null;
		var popup = panel ? panel.querySelector('.feuer-cookie-reopen__panel') : null;
		var closeButton;

		if (!openButton || !popup) {
			return;
		}

		if (expanded && popup.hasAttribute('hidden')) {
			if (0 === reopenPanelCount) {
				bodyOverflowBeforeReopen = document.body.style.overflow;
				document.body.style.overflow = 'hidden';
				setTouchScrollLock(true);
			}
			reopenPanelCount += 1;
		} else if (!expanded && !popup.hasAttribute('hidden')) {
			reopenPanelCount = Math.max(0, reopenPanelCount - 1);
			if (0 === reopenPanelCount) {
				document.body.style.overflow = bodyOverflowBeforeReopen;
			}
		}

		setElementVisibility(popup, expanded);
		if (!expanded && 0 === reopenPanelCount && !hasVisibleConsentOverlay()) {
			setTouchScrollLock(false);
		}
		panel.classList.toggle('is-open', !!expanded);
		openButton.setAttribute('aria-expanded', expanded ? 'true' : 'false');
		if (!expanded && panel.classList.contains('is-from-banner')) {
			returnToBanner(panel);
			return;
		}

		if (expanded) {
			closeButton = popup.querySelector('[data-feuer-cookie-close]');
			if (closeButton) {
				closeButton.focus();
			}
		} else if (restoreFocus) {
			openButton.focus();
		}
	}

	function setInitialConsentView(showSettings) {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		if (!banner) { return; }
		var settings = banner.querySelector('[data-feuer-cookie-banner-settings]');
		var intro = banner.querySelector('[data-feuer-cookie-banner-intro]');
		var actions = banner.querySelector('[data-feuer-cookie-banner-actions]');
		var foot = banner.querySelector('[data-feuer-cookie-banner-foot]');
		var toggle = banner.querySelector('[data-feuer-cookie-toggle-settings]');
		var back = banner.querySelector('[data-feuer-cookie-back]');
		setElementVisibility(settings, showSettings);
		setElementVisibility(intro, !showSettings);
		setElementVisibility(actions, !showSettings);
		setElementVisibility(foot, !showSettings);
		if (toggle) { toggle.setAttribute('aria-expanded', showSettings ? 'true' : 'false'); }
		if (showSettings && back) { back.focus(); }
		if (!showSettings && toggle) { toggle.focus(); }
	}

	/*
	 * 1.27.32: "Einstellungen" in the first-layer banner opens the same settings
	 * dialog as the floating button, so visitors see one design only. The older
	 * inline view stays as a fallback when the floating panel is not rendered.
	 */
	function openSettingsFromBanner(trigger) {
		var wrap = document.querySelector('[data-feuer-cookie-panel]');
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		if (!wrap || !banner || !wrap.querySelector('.feuer-cookie-reopen__panel')) { return false; }
		wrap.hidden = false;
		wrap.removeAttribute('inert');
		wrap.removeAttribute('aria-hidden');
		wrap.classList.add('is-from-banner');
		wrap.__feuerCookieTrigger = trigger || null;
		banner.hidden = true;
		window.setTimeout(function () { setReopenPanelState(wrap, true, false); }, 0);
		return true;
	}

	function returnToBanner(wrap) {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		if (!wrap || !wrap.classList.contains('is-from-banner') || !banner) { return; }
		wrap.classList.remove('is-from-banner');
		wrap.hidden = true;
		wrap.setAttribute('inert', '');
		banner.hidden = false;
		setTouchScrollLock(true);
		document.body.style.overflow = 'hidden';
		if (wrap.__feuerCookieTrigger) { wrap.__feuerCookieTrigger.focus(); }
	}

	function bindSettingsToggles() {
		document.querySelectorAll('[data-feuer-cookie-toggle-settings]').forEach(function (button) {
			button.addEventListener('click', function (event) {
				if (button.closest('[data-feuer-cookie-banner]') && openSettingsFromBanner(button)) {
					event.preventDefault();
					return;
				}
				if (document.querySelector('[data-feuer-cookie-banner-settings]')) {
					setInitialConsentView(true);
					return;
				}
				event.preventDefault();
				window.setTimeout(openReopenPanels, 0);
			});
		});
		document.querySelectorAll('[data-feuer-cookie-back]').forEach(function (button) {
			button.addEventListener('click', function () { setInitialConsentView(false); });
		});
	}

	function bindAllowServiceButtons() {
		document.querySelectorAll('[data-feuer-cookie-allow-service]').forEach(function (button) {
			button.addEventListener('click', function () {
				var root = getConsentRoot(button);
				var service = button.getAttribute('data-feuer-cookie-allow-service');

				if (!service) {
					return;
				}

				postDecision('allow_service', root, {
					service: service,
					skipPreferences: true
				});
			});
		});
	}

	function bindReopenPanel() {
		document.querySelectorAll('[data-feuer-cookie-panel]').forEach(function (panel) {
			var openButton = panel.querySelector('[data-feuer-cookie-open]');
			var popup = panel.querySelector('.feuer-cookie-reopen__panel');
			var expanded = false;

			if (!openButton || !popup) {
				return;
			}

			openButton.setAttribute('aria-expanded', 'false');

			openButton.addEventListener('click', function () {
				expanded = popup.hasAttribute('hidden');
				setReopenPanelState(panel, expanded, false);
			});

			panel.querySelectorAll('[data-feuer-cookie-close]').forEach(function (closeButton) {
				closeButton.addEventListener('click', function () {
					setReopenPanelState(panel, false, true);
				});
			});

			document.addEventListener('click', function (event) {
				if (popup.hasAttribute('hidden')) {
					return;
				}

				if (!popup.contains(event.target) && !openButton.contains(event.target)) {
					setReopenPanelState(panel, false, false);
				}
			});

			document.addEventListener('keydown', function (event) {
				var focusable;
				var first;
				var last;

				if (popup.hasAttribute('hidden')) {
					return;
				}

				if ('Escape' === event.key) {
					setReopenPanelState(panel, false, true);
					return;
				}

				if ('Tab' !== event.key) {
					return;
				}

				focusable = Array.prototype.slice.call(popup.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled])'));
				first = focusable[0];
				last = focusable[focusable.length - 1];

				if (!first || !last) {
					return;
				}

				if (event.shiftKey && document.activeElement === first) {
					event.preventDefault();
					last.focus();
				} else if (!event.shiftKey && document.activeElement === last) {
					event.preventDefault();
					first.focus();
				}
			});
		});
	}

	/* 2.0.4: Anzeige-Modus. overlay = Seite abgedeckt, docked = unten angedockt. */
	function isDockedMode() {
		return typeof FeuerCookieData !== 'undefined' && 'docked' === FeuerCookieData.displayMode;
	}

	var dockedObserver = null;
	function setDockedSpacing(active) {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		var root = document.documentElement;
		if (!active || !banner) {
			root.classList.remove('feuer-cookie-docked');
			root.style.removeProperty('--feuer-cookie-docked-height');
			if (dockedObserver) { dockedObserver.disconnect(); dockedObserver = null; }
			return;
		}
		root.classList.add('feuer-cookie-docked');
		function update() {
			root.style.setProperty('--feuer-cookie-docked-height', Math.ceil(banner.getBoundingClientRect().height + 16) + 'px');
		}
		update();
		if (window.ResizeObserver && !dockedObserver) {
			dockedObserver = new ResizeObserver(update);
			dockedObserver.observe(banner);
		}
	}

	/*
	 * 2.0.4: Öffentliche Schnittstelle für die Schwester-Plugins
	 * (Feuer-Einsatzberichte, Feuer-Kontaktformular, Feuer-Mannschaft).
	 * Kompatibel zum früheren Feuer-Cookie-Analytics: allows(resource), onChange(callback).
	 */
	var consentApiState = { ready: false, configured: false, preferences: { categories: {}, vendors: {} } };
	var consentApiListeners = [];

	function resolveIntegrationResource(resource) {
		var map = (typeof FeuerCookieData !== 'undefined' && FeuerCookieData.integrations) ? FeuerCookieData.integrations : {};
		var plugin = resource.integration || resource.plugin || resource.service || '';
		var entries = map[plugin];
		var key;
		if (!entries) { return null; }
		if (resource.resource && entries[resource.resource]) { return entries[resource.resource]; }
		for (key in entries) {
			if (Object.prototype.hasOwnProperty.call(entries, key)) { return entries[key]; }
		}
		return null;
	}

	function consentApiAllows(resource) {
		var prefs = consentApiState.preferences || {};
		var categories = prefs.categories || {};
		var vendors = prefs.vendors || {};
		var entry;
		if (!consentApiState.configured || !resource) { return false; }
		if ('string' === typeof resource) { resource = { vendor: resource }; }
		entry = resolveIntegrationResource(resource);
		if (entry) {
			if (entry.vendor) { return vendors[entry.vendor] === true; }
			if ('necessary' === entry.category) { return true; }
			return !!entry.category && categories[entry.category] === true;
		}
		if (resource.vendor && Object.prototype.hasOwnProperty.call(vendors, resource.vendor)) { return vendors[resource.vendor] === true; }
		if (resource.category && Object.prototype.hasOwnProperty.call(categories, resource.category)) { return categories[resource.category] === true; }
		return false;
	}

	function emitConsentApiEvent(name) {
		var detail = { configured: consentApiState.configured, preferences: consentApiState.preferences };
		var event;
		try {
			event = new CustomEvent(name, { detail: detail });
		} catch (error) {
			event = document.createEvent('CustomEvent');
			event.initCustomEvent(name, false, false, detail);
		}
		document.dispatchEvent(event);
	}

	function updateConsentApiState(configured, preferences) {
		var wasReady = consentApiState.ready;
		consentApiState.ready = true;
		consentApiState.configured = !!configured;
		consentApiState.preferences = preferences || { categories: {}, vendors: {} };
		consentApiListeners.slice().forEach(function (listener) {
			try { listener(consentApiState); } catch (error) { /* Ein Fehler darf andere nicht blockieren. */ }
		});
		if (!wasReady) {
			emitConsentApiEvent('feuer-cookie:consent-ready');
			emitConsentApiEvent('feuer-cookie-analytics:consent-ready');
		}
		emitConsentApiEvent('feuer-cookie:consent-change');
		emitConsentApiEvent('feuer-cookie-analytics:consent-change');
	}

	window.FeuerCookieConsent = window.FeuerCookieConsent || {
		allows: consentApiAllows,
		isReady: function () { return consentApiState.ready; },
		hasDecision: function () { return consentApiState.configured; },
		onChange: function (callback) {
			if (typeof callback !== 'function') { return function () {}; }
			consentApiListeners.push(callback);
			return function () {
				consentApiListeners = consentApiListeners.filter(function (listener) { return listener !== callback; });
			};
		},
		openSettings: function () {
			var trigger = document.querySelector('[data-feuer-cookie-open]');
			if (trigger) { trigger.click(); return true; }
			return false;
		}
	};

	function bindConsentDialogFocus() {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		var backdrop = document.querySelector('.feuer-cookie-backdrop');
		var dialog;
		var backgroundElements = [];

		if (!banner) {
			return;
		}

		dialog = banner.querySelector('[role="dialog"]') || banner;
		if (isDockedMode()) {
			// Angedockt: Seite bleibt bedienbar, kein Sperren, keine Fokusfalle.
			return;
		}
		document.body.style.overflow = 'hidden';
		document.documentElement.style.overflow = 'hidden';
		setTouchScrollLock(true);
		Array.prototype.forEach.call(document.body.children, function (element) {
			if (element === banner || element === backdrop) {
				return;
			}

			backgroundElements.push({
				element: element,
				inert: element.hasAttribute('inert'),
				ariaHidden: element.hasAttribute('aria-hidden'),
				ariaHiddenValue: element.getAttribute('aria-hidden')
			});
			element.setAttribute('inert', '');
			element.setAttribute('aria-hidden', 'true');
		});

		window.setTimeout(function () {
			// 1.27.32: Fokus auf den Dialog selbst statt auf einen Button, damit beim
			// Laden kein Fokusrahmen erscheint. Die erste Tab-Taste führt zum ersten Button.
			if (!dialog.hasAttribute('tabindex')) {
				dialog.setAttribute('tabindex', '-1');
			}
			try {
				dialog.focus({ preventScroll: true });
			} catch (e) {
				dialog.focus();
			}
		}, 0);

		document.addEventListener('keydown', function (event) {
			var focusable;
			var first;
			var last;

			if ('Tab' !== event.key || banner.hidden) {
				return;
			}

			focusable = Array.prototype.slice.call(dialog.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled])')).filter(function (el) { return el.getClientRects().length > 0; });
			first = focusable[0];
			last = focusable[focusable.length - 1];

			if (!dialog.contains(document.activeElement) || document.activeElement === dialog) {
				event.preventDefault();
				if (event.shiftKey && last) {
					last.focus();
				} else if (first) {
					first.focus();
				}
				return;
			}

			if (!first || !last) {
				return;
			}

			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		});

		window.addEventListener('pagehide', function () {
			setTouchScrollLock(false);
			backgroundElements.forEach(function (state) {
				if (!state.inert) {
					state.element.removeAttribute('inert');
				}

				if (state.ariaHidden) {
					state.element.setAttribute('aria-hidden', state.ariaHiddenValue);
				} else {
					state.element.removeAttribute('aria-hidden');
				}
			});
		});
	}


	/* Consented live activity: no IP, raw URL, text, form values or search terms. */
	var liveHooksBound = false;
	var liveLastInteraction = Date.now();
	var liveLastPing = 0;
	function sendLiveEvent(kind, destination) {
		if (!trackingAllowed || document.hidden || !window.fetch || typeof FeuerCookieData === 'undefined') { return; }
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_live_event');
		payload.set('kind', kind);
		payload.set('page_url', window.location.origin + window.location.pathname);
		if (destination) { payload.set('target_url', destination); }
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store', keepalive: true,
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			}, body: payload.toString()
		}).catch(function () { /* The website remains usable if analytics fails. */ });
	}
	function sendHeartbeat() {
		var now = Date.now();
		if (!trackingAllowed || document.hidden || now - liveLastInteraction > 90000 || now - liveLastPing < 20000) { return; }
		liveLastPing = now;
		sendLiveEvent('heartbeat', '');
	}
	function bindLiveTraffic() {
		if (liveHooksBound) { return; }
		liveHooksBound = true;
		liveLastInteraction = Date.now();
		['pointerdown', 'keydown', 'touchstart', 'scroll'].forEach(function (type) {
			document.addEventListener(type, function () { liveLastInteraction = Date.now(); }, { passive: true });
		});
		document.addEventListener('click', function (event) {
			if (!trackingAllowed || !event.isTrusted) { return; }
			var element = event.target && event.target.closest ? event.target.closest('a[href]') : null;
			if (!element) { return; }
			try {
				var target = new URL(element.href, window.location.href);
				if (!/^https?:$/.test(target.protocol)) { return; }
				// The server strips parameters and rejects non-public paths.
				sendLiveEvent('link_click', target.origin + target.pathname);
			} catch (error) { /* Ignore unparseable links. */ }
		}, true);
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && trackingAllowed) { liveLastInteraction = Date.now(); sendHeartbeat(); }
		});
		window.setInterval(sendHeartbeat, 25000);
		sendHeartbeat();
	}

	function sendEngagement() {
		if (!trackingAllowed || !window.fetch) { return; }
		var resume = activeSince > 0 && !document.hidden;
		if (activeSince) {
			activeMs += Date.now() - activeSince;
			activeSince = 0;
		}
		if (resume) { activeSince = Date.now(); }
		var seconds = Math.floor(activeMs / 1000);
		activeMs = 0;
		if (seconds < 2) { return; }
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_engagement');
		payload.set('page_url', window.location.href);
		payload.set('active_seconds', String(Math.min(3600, seconds)));
		payload.set('scroll_depth', String(maxScrollDepth));
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			keepalive: true,
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			},
			body: payload.toString()
		}).catch(function () { /* Do not interrupt visitors. */ });
	}

	function bindEngagement() {
		if (engagementHooksBound) { return; }
		engagementHooksBound = true;
		function updateScrollDepth() {
			var documentHeight = Math.max(document.documentElement.scrollHeight || 0, document.body.scrollHeight || 0);
			var scrollBottom = (window.scrollY || window.pageYOffset || 0) + window.innerHeight;
			var percent = documentHeight > 0 ? Math.max(0, Math.min(100, Math.round(scrollBottom / documentHeight * 100))) : 100;
			maxScrollDepth = Math.max(maxScrollDepth, percent);
		}
		updateScrollDepth();
		window.addEventListener('scroll', updateScrollDepth, { passive: true });
		window.addEventListener('resize', updateScrollDepth, { passive: true });
		if (!document.hidden) { activeSince = Date.now(); }
		document.addEventListener('visibilitychange', function () {
			if (document.hidden) { sendEngagement(); }
			else if (trackingAllowed) { activeSince = Date.now(); }
		});
		window.addEventListener('pagehide', sendEngagement);
		// Long visits otherwise generate no activity if the browser closes abruptly.
		window.setInterval(function () {
			if (trackingAllowed && !document.hidden) { sendEngagement(); }
		}, 45000);
	}

	// 2.0.0: Consent-ID im Einstellungsdialog anzeigen (für Auskunftsanfragen).
	function showConsentId(id) {
		Array.prototype.forEach.call(document.querySelectorAll('[data-feuer-cookie-consent-id]'), function (el) {
			var code = el.querySelector('code');
			if (id && /^[A-F0-9]{5}-[A-F0-9]{5}$/.test(id) && code) {
				code.textContent = id;
				el.hidden = false;
			} else {
				el.hidden = true;
			}
		});
	}

	function applyServerPreferences(preferences) {
		if (!preferences) { return; }
		document.querySelectorAll('[data-feuer-cookie-consent]').forEach(function (root) {
			root.querySelectorAll('[data-feuer-cookie-category]').forEach(function (input) {
				if (!input.disabled) { input.checked = !!(preferences.categories || {})[input.getAttribute('data-feuer-cookie-category')]; }
			});
			root.querySelectorAll('[data-feuer-cookie-vendor]').forEach(function (input) {
				if (!input.disabled) { input.checked = !!(preferences.vendors || {})[input.getAttribute('data-feuer-cookie-vendor')]; }
			});
			root.querySelectorAll('[data-feuer-cookie-category]').forEach(function (input) {
				updateCategoryState(root, input.getAttribute('data-feuer-cookie-category'));
			});
		});
	}

	/* Anonymous daily total of banner displays for the consent funnel (no cookie data). */
	function countBannerView() {
		if (window.__feuerCookieBannerViewSent || typeof FeuerCookieData === 'undefined' || !FeuerCookieData.ajaxUrl || !window.fetch) { return; }
		window.__feuerCookieBannerViewSent = true;
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_banner_view');
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Feuer-Cookie-Ping': '1' },
			body: payload.toString()
		}).catch(function () { /* Counting must never block the banner. */ });
	}

	function revealConsentUI(consentRequired, showSettingsButton) {
		var banner = document.querySelector('[data-feuer-cookie-banner]');
		var backdrop = document.querySelector('.feuer-cookie-backdrop');
		if (consentRequired) {
			if (isDockedMode()) {
				if (backdrop) { backdrop.hidden = true; }
				if (banner) {
					banner.hidden = false;
					setDockedSpacing(true);
					countBannerView();
				}
				return;
			}
			if (backdrop) { backdrop.hidden = false; }
			if (banner) {
				banner.hidden = false;
				bindConsentDialogFocus();
				countBannerView();
			}
			setTouchScrollLock(true);
		} else {
			setDockedSpacing(false);
			if (banner) { banner.hidden = true; }
			if (backdrop) { backdrop.hidden = true; }
			setTouchScrollLock(false);
			document.body.style.overflow = '';
			document.documentElement.style.overflow = '';
			document.querySelectorAll('[data-feuer-cookie-panel]').forEach(function (panel) {
				panel.hidden = showSettingsButton === false;
			});
		}
	}

	/**
	 * Counts anonymous page requests separately from opt-in session analytics.
	 * Sends no cookies by design; only the public page URL is submitted and its
	 * query/fragment are discarded server-side before aggregation.
	 */
	var consentReloadKey = 'feuer-cookie-consent-reload';

	/* The page reloads after a consent decision; that reload is not a new page request. */
	function markConsentReload() {
		try {
			sessionStorage.setItem(consentReloadKey, JSON.stringify({ path: window.location.pathname, expires: Date.now() + 30000 }));
		} catch (error) { /* Without session storage the reload is counted once more. */ }
	}

	function consumeConsentReload() {
		try {
			var raw = sessionStorage.getItem(consentReloadKey);
			if (!raw) { return false; }
			sessionStorage.removeItem(consentReloadKey);
			var item = JSON.parse(raw);
			return !!(item && item.expires > Date.now() && item.path === window.location.pathname);
		} catch (error) { return false; }
	}

	function pingAnonymousPage() {
		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.ajaxUrl || !window.fetch) { return; }
		if (window.__feuerCookieAnonymousHitSent) { return; }
		window.__feuerCookieAnonymousHitSent = true;
		if (consumeConsentReload()) { return; }
		var url = window.location.origin + window.location.pathname;
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_public_hit');
		payload.set('page_url', url);
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			}, body: payload.toString()
		}).then(function (response) {
			if (!response.ok && FeuerCookieData.debug) { console.warn('Feuer-Cookie anonymous hit HTTP', response.status); }
		}).catch(function () { /* Consent dialog must not depend on analytics delivery. */ });
	}

	function loadConsentStatus() {
		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.ajaxUrl || !window.fetch) {
			revealConsentUI(true);
			return;
		}
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_status');
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			},
			body: payload.toString()
		}).then(function (response) {
			if (!response.ok) { throw new Error('Status HTTP ' + response.status); }
			return response.json();
		}).then(function (response) {
			if (!response || !response.success || !response.data) { throw new Error('Status fehlt'); }
			var data = response.data;
			applyServerPreferences(data.preferences);
			updateConsentApiState(!data.consentRequired, data.preferences);
			if (data.consentRequired) { clearLocalStorage(); }
			if (data.gtmConsent) { updateGtmConsent(data.gtmConsent); }
			revealConsentUI(!!data.consentRequired, !!data.showSettingsButton);
			showConsentId(data.consentId || '');
			if (data.analyticsAllowed) { pingPageView(); }
		}).catch(function () {
			// Fail closed for optional tracking. The visitor must still be able to select.
			updateConsentApiState(false, null);
			revealConsentUI(true);
		});
	}

	function pingPageView() {
		if (typeof FeuerCookieData === 'undefined' || !FeuerCookieData.ajaxUrl || !window.fetch) {
			return;
		}
		// The server checks the consent cookies, not the potentially cached HTML/JS config.
		var payload = new URLSearchParams();
		payload.set('action', 'feuer_cookie_page_view');
		payload.set('page_url', window.location.origin + window.location.pathname);
		var attribution = getAttributionForPageView();
		payload.set('referrer_host', attribution.referrer_host || '');
		payload.set('utm_source', attribution.utm_source || '');
		payload.set('utm_medium', attribution.utm_medium || '');
		payload.set('utm_campaign', attribution.utm_campaign || '');
		fetch(FeuerCookieData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			cache: 'no-store',
			keepalive: true,
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Feuer-Cookie-Ping': '1'
			},
			body: payload.toString()
		}).then(function (response) {
			return response.json();
		}).then(function (result) {
			if (result && result.success && result.data) {
				if (result.data.gtmConsent) { updateGtmConsent(result.data.gtmConsent); }
				if (result.data.recorded) {
					clearPendingAttribution();
					trackingAllowed = true;
					bindEngagement();
					bindLiveTraffic();
				}
			}
		}).catch(function () {
			/* Unavailable connections must never block site navigation. */
		});
	}

	function initializeFrontend() {
		// Some themes include the template macro and WordPress enqueue simultaneously.
		if (window.__feuerCookieFrontendReady) { return; }
		window.__feuerCookieFrontendReady = true;
		if (typeof FeuerCookieData !== 'undefined' && FeuerCookieData.demoMode) {
			clearLocalStorage();
		}

		document.querySelectorAll('[data-feuer-cookie-consent]').forEach(function (root) {
			bindConsentMatrix(root);
			bindCategoryDetails(root);
		});

		bindDecisionButtons();
		bindSettingsToggles();
		bindAllowServiceButtons();
		bindReopenPanel();
		pingAnonymousPage();
		loadConsentStatus();
		if (typeof FeuerCookieData !== 'undefined' && FeuerCookieData.consentRecord) {
			syncLocalStorage(FeuerCookieData.consentRecord);
		}
	}

	/*
	 * Optimisation plugins may defer this file until after DOMContentLoaded. In
	 * that case, registering only an event listener leaves every consent button
	 * without a handler. Initialise immediately when the DOM is already ready.
	 */
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initializeFrontend, { once: true });
	} else {
		initializeFrontend();
	}
}());
