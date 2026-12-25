/* global define, window, document */

/**
 * @module configbox/consent
 *
 * THE COOKIE CONSENT HOOK. Everything the storefront loads from other companies' servers, or that
 * tracks visitors, asks this module first: Google Analytics (configbox/ga, the checkout's client id),
 * Google Maps (configbox/partnerLocator) and embedded videos (configbox/productmedia).
 *
 * CBX has no cookie banner of its own - the store's banner (a consent management platform, CMP: Cookiebot,
 * Complianz, Klaro, Joomla's or WordPress's own, a hand-made one) is the one that asks. It tells CBX
 * what the visitor agreed to in one of three ways, whichever suits it:
 *
 *   1. the window event `cbx:consent`, any time:
 *        window.dispatchEvent(new CustomEvent('cbx:consent', { detail: { statistics: true, external_media: true } }));
 *      `false` takes a category back.
 *   2. a global object set before CBX's scripts run (for a banner that answers first):
 *        window.cbxConsent = { statistics: true };
 *   3. a click on any element with `data-cbx-consent-grant="external_media statistics"` (space-separated
 *      categories) - what CBX's own "Load map" buttons use. A ticked `<input data-cbx-consent-remember>` next to it
 *      (in the same `[data-cbx-consent-box]`, else the same parent) makes the grant one for the whole site, kept
 *      across visits ("Always load maps on this site").
 *   A click on `data-cbx-consent-forget="external_media"` takes categories back, the kept ones included.
 *
 * Categories: `statistics`, `marketing`, `external_media` (anything else is accepted too, for a store's
 * own scripts).
 *
 * The store's setting "Wait for cookie consent" (consent_required, Settings > Data protection) decides
 * whether any of this applies: switched off, every category counts as granted and nothing waits.
 *
 * MEMORY. Grants are kept for the browser tab in sessionStorage (key `cbxConsent`), so a banner that
 * speaks only once per visit (on its first page) is not asked again on every page. Remembering the
 * visitor's choice is what a consent tool is allowed to store without asking; nothing here identifies
 * the visitor or leaves the tab. The banner remains the authority: an event with `false` takes a grant
 * back at once.
 *
 * KEPT FOR THE SITE. A grant the visitor asked to keep ("Always load maps on this site", grant(c, {always: true}))
 * is stored in localStorage (key `cbxConsentAlways`) and applies on every later visit. The banner still wins:
 * `false` for that category - in a `cbx:consent` event, in window.cbxConsent or through revoke() - deletes the
 * kept grant as well. Events: `cbx:consent-changed` as for any change.
 *
 * After every change the module dispatches `cbx:consent-changed` on document (bubbling), detail
 * `{ granted: {category: bool, ...} }`.
 */
define(['configbox/server'], function(server) {

	'use strict';

	const STORAGE_KEY = 'cbxConsent';
	const ALWAYS_KEY = 'cbxConsentAlways';
	const EVENT_IN = 'cbx:consent';
	const EVENT_OUT = 'cbx:consent-changed';

	/** @type {Object<string, boolean>} category => granted */
	const state = {};

	/** @type {Object<string, Function[]>} category => resolvers waiting for it */
	const waiting = {};

	let started = false;

	/**
	 * @param {string|string[]} categories
	 * @returns {string[]}
	 */
	const toList = function(categories) {
		if (Array.isArray(categories)) {
			return categories.map((c) => String(c).trim()).filter(Boolean);
		}
		return String(categories ?? '').split(/[\s,]+/).filter(Boolean);
	};

	/**
	 * Tells the server too (ConfigboxTracking::getConsent()): a session cookie with the answers alone, e.g. "s1m0".
	 */
	const writeCookie = function() {
		if (server.config?.consentRequired !== true) {
			return;
		}
		const value = 's' + (state.statistics === true ? 1 : 0) + 'm' + (state.marketing === true ? 1 : 0);
		document.cookie = 'cbx_consent=' + value + '; path=/; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
	};

	const remember = function() {
		writeCookie();
		try {
			window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(state));
		}
		catch (e) {
			// Storage switched off or full: the grants hold for this page.
		}
	};

	/**
	 * @returns {Object<string, boolean>} The grants kept for the site (localStorage)
	 */
	const readAlways = function() {
		try {
			const stored = JSON.parse(window.localStorage.getItem(ALWAYS_KEY) || '{}');
			return (stored && typeof stored === 'object') ? stored : {};
		}
		catch (e) {
			return {};
		}
	};

	/**
	 * @param {string} category
	 * @param {boolean} keep true keeps the grant for the site, false deletes a kept one
	 */
	const writeAlways = function(category, keep) {
		const always = readAlways();
		if (keep === (always[category] === true)) {
			return;
		}
		if (keep) {
			always[category] = true;
		}
		else {
			delete always[category];
		}
		try {
			if (Object.keys(always).length) {
				window.localStorage.setItem(ALWAYS_KEY, JSON.stringify(always));
			}
			else {
				window.localStorage.removeItem(ALWAYS_KEY);
			}
		}
		catch (e) {
			// Storage switched off: the grant holds for this tab only.
		}
	};

	const announce = function() {
		document.dispatchEvent(new CustomEvent(EVENT_OUT, { bubbles: true, detail: { granted: Object.assign({}, state) } }));
	};

	/**
	 * Takes in a map category => bool.
	 * @param {Object<string, boolean>} map
	 * @param {boolean} [quiet] no event, no storage (start-up)
	 */
	const apply = function(map, quiet) {

		if (!map || typeof map !== 'object') {
			return;
		}

		let changed = false;

		Object.keys(map).forEach((category) => {
			const value = map[category] === true || map[category] === 1 || map[category] === '1';
			// A "no" - from the banner or the visitor - also ends a grant kept for the site
			if (!value) {
				writeAlways(category, false);
			}
			if (state[category] !== value) {
				state[category] = value;
				changed = true;
			}
			if (value && waiting[category]) {
				const resolvers = waiting[category];
				delete waiting[category];
				resolvers.forEach((resolve) => resolve(category));
			}
		});

		if (changed && !quiet) {
			remember();
			announce();
		}
	};

	/**
	 * @exports configbox/consent
	 */
	const module = {

		/** The categories CBX itself asks for. */
		CATEGORIES: ['statistics', 'marketing', 'external_media'],

		/**
		 * @returns {boolean} Whether the store waits for consent at all (setting consent_required)
		 */
		isRequired: function() {
			return server.config?.consentRequired === true;
		},

		/**
		 * @param {string} category
		 * @returns {boolean} Granted now (always true while the store does not wait for consent)
		 */
		isGranted: function(category) {
			module.start();
			return !module.isRequired() || state[category] === true;
		},

		/**
		 * @param {string} category
		 * @returns {Promise<string>} Resolves (with the category) once it is granted - at once when it already is
		 */
		granted: function(category) {
			module.start();
			if (module.isGranted(category)) {
				return Promise.resolve(category);
			}
			return new Promise((resolve) => {
				(waiting[category] = waiting[category] || []).push(resolve);
			});
		},

		/**
		 * @param {string|string[]} categories e.g. 'external_media' or ['statistics', 'marketing']
		 * @param {{always: boolean}} [options] always: keep the grant for the site, across visits (localStorage)
		 */
		grant: function(categories, options) {
			module.start();
			const map = {};
			toList(categories).forEach((category) => {
				map[category] = true;
				if (options?.always) {
					writeAlways(category, true);
				}
			});
			apply(map);
		},

		/**
		 * @param {string} category
		 * @returns {boolean} Whether the visitor asked to keep this grant for the site ("Always load maps")
		 */
		isKept: function(category) {
			return readAlways()[category] === true;
		},

		/**
		 * Takes categories back, a grant kept for the site included.
		 * @param {string|string[]} categories
		 */
		revoke: function(categories) {
			module.start();
			const map = {};
			toList(categories).forEach((category) => { map[category] = false; });
			apply(map);
		},

		/**
		 * @returns {Object<string, boolean>} A copy of what is granted (and taken back) so far
		 */
		getState: function() {
			module.start();
			return Object.assign({}, state);
		},

		/**
		 * Reads what is known already and starts listening. Runs once, on the first use (main.js loads the
		 * module on every storefront page, so an early banner event is not missed).
		 */
		start: function() {

			if (started) {
				return;
			}
			started = true;

			// Kept for the site first; this tab's decisions and the banner's come after and win
			apply(readAlways(), true);

			try {
				const stored = window.sessionStorage.getItem(STORAGE_KEY);
				if (stored) {
					apply(JSON.parse(stored), true);
				}
			}
			catch (e) {
				// No storage: nothing remembered.
			}

			if (window.cbxConsent && typeof window.cbxConsent === 'object') {
				apply(window.cbxConsent, true);
			}

			writeCookie();

			window.addEventListener(EVENT_IN, (event) => {
				apply(event.detail);
			});

			document.addEventListener('click', (event) => {
				const trigger = event.target?.closest?.('[data-cbx-consent-grant]');
				if (trigger) {
					const box = trigger.closest('[data-cbx-consent-box]') || trigger.parentElement;
					const keep = box?.querySelector('input[data-cbx-consent-remember]');
					module.grant(trigger.getAttribute('data-cbx-consent-grant'), { always: keep?.checked === true });
				}
				const forget = event.target?.closest?.('[data-cbx-consent-forget]');
				if (forget) {
					module.revoke(forget.getAttribute('data-cbx-consent-forget'));
				}
			}, true);

		},

	};

	module.start();

	return module;

});
