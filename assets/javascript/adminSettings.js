/**
 * @module configbox/adminSettings
 *
 * The Settings screen (views/adminconfig). A link that names groups (`&open=<group>[,<group>]`, built
 * by ConfigboxCommerce2SettingsFields::getSettingsLink - the setup checklist, the dashboard and the
 * screens' "Settings" links use it) gets those groups unfolded by the server
 * (KenedoPropertyGroupstart::isOpenedByRequest). This module brings the first of them into view, so
 * the link lands on its settings instead of on the top of a long page.
 */
define(['cbj'], function(cbj) {

	"use strict";

	// The address the last scroll was for. Saving re-renders the form in place and runs initEach again
	// with the same address - the page must then stay where the person was working, not jump back.
	let scrolledFor = '';

	const module = {

		initEach: function() {

			if (scrolledFor === window.location.href) {
				return;
			}
			scrolledFor = window.location.href;

			const params = new URLSearchParams(window.location.search);
			const requested = (params.get('open') || '').split(',').map((name) => name.trim()).filter((name) => /^[\w-]+$/.test(name));

			if (requested.length === 0) {
				return;
			}

			const group = cbj('.view-adminconfig .cb-field-group.property-name-' + requested[0]).filter(':visible').first();

			if (group.length) {
				group.get(0).scrollIntoView({block: 'start'});
			}

		}

	};

	return module;

});
