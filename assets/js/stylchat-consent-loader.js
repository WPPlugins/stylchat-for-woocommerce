/**
 * Loads the Stylchat widget only after the visitor consents.
 * Runs in the browser so full-page caches can't bake in one visitor's answer.
 * Consent modes: WP Consent API, custom adapter, or explicit built-in opt-in.
 * External modes never fall back to a second consent prompt.
 * Legacy callers without a mode retain their previous detection behavior.
 */
(function () {
	'use strict';

	var c = window.StylchatConsent;
	if (!c || !c.src || !c.config || !c.config.widgetId) {
		return;
	}

	// Scope consent to this widget; do not reuse the old site-wide opt-in.
	var KEY = 'stylchat_optin_v2_' + c.config.widgetId;
	var started = false;
	var sdkReady = false;
	var initialized = false;
	var pausedSdk = null;
	var hasSource = false;
	var sessionOptIn = false;
	var reloading = false;
	// WP Consent API answers per category; each purpose reads its own category.
	var apiChoices = {};
	var consentListeners = [];
	var mode = c.mode || 'legacy';
	var category = c.category || 'marketing';
	var customReader = typeof window.StylchatConsentAdapter === 'function' ? window.StylchatConsentAdapter : null;

	// The site's adapter owns persistence and expiry. Never save its answer here.
	window.StylchatConsentBridge = {
		register: function (reader) {
			if (mode !== 'custom' || typeof reader !== 'function') { return; }
			customReader = reader;
			start();
		},
		refresh: function () { start(); }
	};
	document.addEventListener('stylchat_consent_changed', function () { start(); });

	function cookie(name) {
		var parts = document.cookie.split(';');
		for (var i = 0; i < parts.length; i++) {
			var part = parts[i].trim();
			if (part.indexOf(name + '=') === 0) {
				try {
					return decodeURIComponent(part.substring(name.length + 1));
				} catch (e) {
					return 'invalid';
				}
			}
		}
		return '';
	}

	function cookieyesAllows() {
		// CookieYes has no "marketing" category; "advertisement" is its equivalent.
		return /(?:^|,)advertisement:yes(?:,|$)/.test(cookie('cookieyes-consent'));
	}

	// WP Consent API 1.0.8+: an explicit denial of our registered service
	// overrides an allowed category. Older API versions lack the function.
	function serviceDenied() {
		if (typeof window.wp_is_service_denied !== 'function') { return false; }
		try { return window.wp_is_service_denied('Stylchat') !== false; } catch (e) { return true; }
	}

	function optedIn() {
		try {
			return sessionOptIn || window.localStorage.getItem(KEY) === '1';
		} catch (e) {
			return sessionOptIn;
		}
	}

	function allowed() {
		hasSource = mode !== 'legacy' && mode !== 'builtin';
		if (mode === 'builtin') { return optedIn(); }
		if (mode === 'custom') {
			try { return !!customReader && customReader(category) === 'allow'; }
			catch (e) { return false; }
		}
		if (mode !== 'legacy' && mode !== 'wp_consent_api') { return false; }
		if (mode === 'legacy' && (c.cookieyes || /(?:^|;\s*)cookieyes-consent=/.test(document.cookie))) {
			// Once detected, an expired/deleted banner cookie cannot restore an
			// older built-in choice or bypass the site's consent manager.
			c.cookieyes = true;
			hasSource = true;
			return cookieyesAllows();
		}
		if (typeof window.wp_has_consent === 'function') {
			var api = window.consent_api || {};
			var choice = apiChoices[category] || cookie((api.cookie_prefix || 'wp_consent') + '_' + category);
			var type = typeof window.wp_consent_type !== 'undefined' ? window.wp_consent_type : window.wp_fallback_consent_type;
			hasSource = mode === 'wp_consent_api' || !!type || choice !== '';
			// wp_has_consent also returns true for an unconfigured API or opt-out
			// defaults. Only an explicit category choice authorizes this widget.
			if (hasSource) {
				try {
					return choice === 'allow' && window.wp_has_consent(category) === true && !serviceDenied();
				} catch (e) {
					return false;
				}
			}
			return optedIn();
		}
		// The API plugin is active but its script isn't ready yet: wait for its events.
		if (mode === 'wp_consent_api' || c.consentApi) {
			hasSource = true;
			return false;
		}
		return optedIn();
	}

	// Optional widget purposes (analytics/presence = statistics, advertising = marketing).
	// Returns true, false or 'pending'. Built-in/legacy chat opt-in never grants these.
	function purposeAnswer(cat) {
		if (mode === 'custom') {
			try {
				var answer = customReader ? customReader(cat) : '';
				return answer === 'allow' ? true : answer === 'pending' ? 'pending' : false;
			} catch (e) { return false; }
		}
		if (mode === 'legacy' && c.cookieyes) {
			// CookieYes names: analytics for statistics, advertisement for marketing.
			var cy = cat === 'statistics' ? 'analytics' : cat === 'marketing' ? 'advertisement' : cat;
			return new RegExp('(?:^|,)' + cy + ':yes(?:,|$)').test(cookie('cookieyes-consent'));
		}
		if (mode !== 'legacy' && mode !== 'wp_consent_api') { return false; }
		if (typeof window.wp_has_consent !== 'function') {
			return (mode === 'wp_consent_api' || c.consentApi) ? 'pending' : false;
		}
		var api = window.consent_api || {};
		var choice = apiChoices[cat] || cookie((api.cookie_prefix || 'wp_consent') + '_' + cat);
		// Same rule as loading: only an explicit category choice counts.
		if (choice !== 'allow' || serviceDenied()) { return false; }
		try { return window.wp_has_consent(cat) === true; } catch (e) { return false; }
	}

	function notifyWidget() {
		var listeners = consentListeners.slice();
		for (var i = 0; i < listeners.length; i++) {
			try { listeners[i](); } catch (e) {}
		}
	}

	function widgetConfig() {
		var config = {};
		for (var k in c.config) {
			if (Object.prototype.hasOwnProperty.call(c.config, k)) { config[k] = c.config[k]; }
		}
		config.consent = {
			source: 'woocommerce',
			analytics: function () { return purposeAnswer('statistics'); },
			advertising: function () { return purposeAnswer('marketing'); },
			subscribe: function (notify) {
				consentListeners.push(notify);
				return function () {
					var i = consentListeners.indexOf(notify);
					if (i !== -1) { consentListeners.splice(i, 1); }
				};
			}
		};
		return config;
	}

	function removeControl(id) {
		var control = document.getElementById(id);
		if (control) {
			control.parentNode.removeChild(control);
		}
	}

	function withdraw() {
		sessionOptIn = false;
		try {
			window.localStorage.removeItem(KEY);
		} catch (e) {}
		initialized = false;
		// If withdrawal races the download, onload applies it before init.
		if (!started || !sdkReady || reloading) { return; }
		var sdk = window.Stylchat || window.ChatWidget;
		if (pausedSdk === sdk) { return; }
		try {
			if (sdk && typeof sdk.optOut === 'function' && typeof sdk.optIn === 'function' && typeof sdk.isOptedOut === 'function') {
				// Do not claim/reverse a full opt-out already active before our withdrawal.
				if (!sdk.isOptedOut()) {
					sdk.optOut();
					pausedSdk = sdk;
				}
				return;
			}
		} catch (e) { /* Keep the safe unload fallback for incompatible widgets. */ }
		reloading = true;
		window.location.reload();
	}

	function showWithdrawal() {
		if (document.getElementById('stylchat-withdraw')) {
			return;
		}
		var button = document.createElement('button');
		button.id = 'stylchat-withdraw';
		button.type = 'button';
		button.textContent = (c.strings || {}).withdraw || 'Disable chat';
		button.style.cssText = 'position:fixed;left:16px;bottom:16px;z-index:2147483646;padding:6px 10px;background:#fff;color:#1d2327;border:1px solid #c3c4c7;border-radius:4px;cursor:pointer;font:13px/1.4 sans-serif';
		button.addEventListener('click', function () { withdraw(); start(); });
		document.body.appendChild(button);
	}

	function initialize() {
		if (reloading || initialized || !sdkReady) { return; }
		if (!allowed()) { withdraw(); return; }
		var sdk = window.Stylchat || window.ChatWidget;
		if (!sdk || typeof sdk.init !== 'function') { return; }
		if (pausedSdk === sdk) {
			sdk.optIn();
			pausedSdk = null;
		}
		if (typeof sdk.isOptedOut === 'function' && sdk.isOptedOut()) { return; }
		initialized = true;
		sdk.init(widgetConfig());
	}

	function load() {
		if (started) {
			initialize();
			return;
		}
		started = true;
		var s = document.createElement('script');
		s.src = c.src;
		s.async = true;
		s.onload = function () {
			sdkReady = true;
			initialize();
		};
		s.onerror = function () {
			started = false;
			sdkReady = false;
		};
		document.body.appendChild(s);
	}

	function showOptIn() {
		if (document.getElementById('stylchat-optin')) {
			return;
		}
		var s = c.strings || {};
		var box = document.createElement('div');
		box.id = 'stylchat-optin';
		box.style.cssText = 'position:fixed;right:16px;bottom:16px;z-index:2147483646;max-width:280px;padding:12px 14px;background:#fff;color:#1d2327;border:1px solid #c3c4c7;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.15);font:13px/1.4 sans-serif';

		var p = document.createElement('p');
		p.style.cssText = 'margin:0 0 8px';
		p.textContent = s.notice || '';
		box.appendChild(p);

		if (c.privacyUrl) {
			var a = document.createElement('a');
			a.href = c.privacyUrl;
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			a.textContent = s.privacy || '';
			a.style.cssText = 'display:block;margin:0 0 8px;color:#2271b1';
			box.appendChild(a);
		}

		var b = document.createElement('button');
		b.type = 'button';
		b.textContent = s.button || '';
		b.style.cssText = 'cursor:pointer;padding:6px 12px;background:#2271b1;color:#fff;border:0;border-radius:4px;font:inherit';
		b.addEventListener('click', function () {
			// A consent manager may have appeared after this control was rendered.
			allowed();
			if (hasSource) {
				start();
				return;
			}
			sessionOptIn = true;
			try {
				window.localStorage.setItem(KEY, '1');
			} catch (e) {}
			start();
		});
		box.appendChild(b);
		document.body.appendChild(box);
	}

	function start() {
		if (reloading) {
			return;
		}
		notifyWidget();
		if (allowed()) {
			removeControl('stylchat-optin');
			if (!hasSource) {
				showWithdrawal();
			} else {
				removeControl('stylchat-withdraw');
			}
			load();
		} else {
			if (started || hasSource) {
				withdraw();
			}
			removeControl('stylchat-withdraw');
			if (!hasSource) {
				showOptIn();
			} else {
				removeControl('stylchat-optin');
			}
		}
	}

	document.addEventListener('wp_listen_for_consent_change', function (event) {
		var detail = event.detail || {};
		for (var cat in detail) {
			if (Object.prototype.hasOwnProperty.call(detail, cat) && (detail[cat] === 'allow' || detail[cat] === 'deny')) {
				apiChoices[cat] = detail[cat];
			}
		}
		start();
	});
	document.addEventListener('wp_consent_type_defined', start);
	document.addEventListener('wp_consent_api_status_change_service', start);
	['cookieyes_banner_load', 'cookieyes_consent_update'].forEach(function (evt) {
		document.addEventListener(evt, function () {
			// Also recognize CookieYes installed through its hosted snippet.
			// A banner without a consent cookie must not expose our fallback.
			if (mode !== 'legacy') { return; }
			c.cookieyes = true;
			start();
		});
	});
	window.addEventListener('storage', function (event) {
		if (event.key === KEY || event.key === null) {
			sessionOptIn = false;
			start();
		}
	});
	function refreshConsent() {
		// A category may have been changed in another tab while this page was
		// hidden or frozen. Read the current cookie instead of an old API event.
		apiChoices = {};
		start();
	}
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'visible') {
			refreshConsent();
		}
	});
	window.addEventListener('pageshow', refreshConsent);
	window.addEventListener('load', start);
	start();
})();
