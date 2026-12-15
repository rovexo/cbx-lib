/**
 * The browser's time zone, and the "Time zone" selects of the account forms.
 *
 * - rememberBrowserZone(): writes the browser's zone into the cbx_tz cookie, which
 *   ConfigboxTimeZoneHelper::getBrowserZoneName() reads (and keeps in the session). main.js calls it on
 *   every page, so the server knows the zone from the second request on.
 * - initSelects(): the selects rendered by ConfigboxTimeZoneHelper::getSelectHtml() become searchable Tom
 *   Selects. One whose preselection was only a fallback (data-cb-timezone-guess="1": the server did not know
 *   the browser's zone yet) is set to the browser's zone, so nobody has to touch it.
 *
 * @module configbox/timezone
 */
define(['configbox/tomselect'], function(tomselect) {

	'use strict';

	const COOKIE_NAME = 'cbx_tz';

	/**
	 * @returns {string} The browser's IANA zone, '' when the browser does not say
	 */
	function getBrowserZone() {
		try {
			return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
		}
		catch (e) {
			return '';
		}
	}

	/**
	 * @exports configbox/timezone
	 */
	const module = {

		getBrowserZone: getBrowserZone,

		/**
		 * Writes the browser's zone into the cookie, unless it is there already.
		 */
		rememberBrowserZone: function() {
			const zone = getBrowserZone();
			if (!zone) {
				return;
			}
			const pair = COOKIE_NAME + '=' + encodeURIComponent(zone);
			if (document.cookie.split('; ').includes(pair)) {
				return;
			}
			document.cookie = pair + '; path=/; max-age=31536000; SameSite=Lax' + ((window.location.protocol === 'https:') ? '; Secure' : '');
		},

		/**
		 * Enhances the time zone selects within a wrapper and applies the browser's zone where the server only
		 * guessed. Idempotent.
		 *
		 * @param {Element|Document} [wrapper]
		 */
		initSelects: function(wrapper) {

			const root = wrapper || document;
			const zone = getBrowserZone();

			root.querySelectorAll('select[data-cb-timezone]').forEach((select) => {

				if (select.dataset.cbTimezoneGuess === '1' && zone && select.querySelector('option[value="' + CSS.escape(zone) + '"]')) {
					select.value = zone;
					select.dataset.cbTimezoneGuess = '0';
					if (select.tomselect) {
						select.tomselect.setValue(zone, true);
					}
				}

				select.dataset.alwaysSearch = '1';
				tomselect.enhance(select);
			});
		}

	};

	return module;

});
