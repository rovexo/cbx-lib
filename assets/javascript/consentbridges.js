/* global define, window, document */

/**
 * @module configbox/consentbridges
 *
 * Reads the answer of the website's cookie banner without anything to set up, and hands it to configbox/consent:
 *
 *   - Google consent mode (v2): `gtag('consent', 'update', ...)`, which every certified banner sends (Cookiebot,
 *     Usercentrics, OneTrust, CookieYes, Complianz, Klaro and others). analytics_storage is `statistics`, ad_storage
 *     is `marketing`. Read from `window.dataLayer` and, where the settings of Conversion tracking name another data layer,
 *     from that one too: a banner may use either.
 *   - the WP Consent API (WordPress).
 *
 * A banner that speaks neither uses the event `cbx:consent`, see configbox/consent. `external_media` has no counterpart
 * in either and stays with that event and the "Load map" buttons.
 */
define(['configbox/consent', 'configbox/server'], function(consent, server) {

	'use strict';

	let started = false;

	/** @param {Object<string, boolean>} answer category => granted */
	const tell = function(answer) {
		const granted = Object.keys(answer).filter((category) => answer[category]);
		const denied = Object.keys(answer).filter((category) => !answer[category]);
		if (granted.length) {
			consent.grant(granted);
		}
		if (denied.length) {
			consent.revoke(denied);
		}
	};

	/** @param {*} entry of the dataLayer; consent commands are `arguments` objects: 'consent', 'default'|'update', {...} */
	const readEntry = function(entry) {
		if (!entry || entry[0] !== 'consent' || !entry[2]) {
			return;
		}
		// A default of "denied" is no answer yet; a default for some regions does not say whether it is this visitor's
		const isAnswer = entry[1] === 'update';
		if (!isAnswer && (entry[1] !== 'default' || entry[2].region)) {
			return;
		}
		const answer = {};
		[['analytics_storage', 'statistics'], ['ad_storage', 'marketing']].forEach(([key, category]) => {
			if (entry[2][key] === 'granted' || (isAnswer && entry[2][key] === 'denied')) {
				answer[category] = entry[2][key] === 'granted';
			}
		});
		tell(answer);
	};

	/** @param {string} name of the data layer, a global */
	const readConsentMode = function(name) {
		const layer = window[name] = window[name] || [];
		const entries = Array.from(layer);
		const isRegional = entries.some((entry) => entry?.[0] === 'consent' && entry[1] === 'default' && entry[2]?.region);
		entries.filter((entry) => !(isRegional && entry?.[1] === 'default')).forEach(readEntry);

		// Tag Manager replaces push() with its own and calls ours from there, or ours calls its - either way both run
		const push = layer.push;
		layer.push = function() {
			const result = push.apply(layer, arguments);
			Array.from(arguments).forEach(readEntry);
			return result;
		};
	};

	const readWordPress = function() {
		const categories = ['statistics', 'marketing'];
		if (typeof window.wp_has_consent === 'function') {
			const answer = {};
			categories.forEach((category) => {
				if (window.wp_has_consent(category)) {
					answer[category] = true;
				}
			});
			tell(answer);
		}
		document.addEventListener('wp_listen_for_consent_change', (event) => {
			const answer = {};
			categories.forEach((category) => {
				if (event.detail?.[category] !== undefined) {
					answer[category] = event.detail[category] === 'allow';
				}
			});
			tell(answer);
		});
	};

	return {

		/** Runs once per page (main.js), while the store waits for consent */
		init: function() {
			if (started) {
				return;
			}
			started = true;
			new Set(['dataLayer', server.config?.tracking?.dataLayer || 'dataLayer']).forEach(readConsentMode);
			readWordPress();
		}

	};

});
