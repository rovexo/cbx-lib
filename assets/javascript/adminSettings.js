/**
 * @module configbox/adminSettings
 *
 * The Settings screen (views/adminconfig). A link that names groups (`&open=<group>[,<group>]`, built
 * by ConfigboxCommerce2SettingsFields::getSettingsLink - the setup checklist, the dashboard and the
 * screens' "Settings" links use it) gets those groups unfolded by the server
 * (KenedoPropertyGroupstart::isOpenedByRequest). This module brings the first of them into view, so
 * the link lands on its settings instead of on the top of a long page.
 *
 * It also warns under the AI model pickers when the chosen model's provider processes data outside the EU/EEA
 * (the view's data-ai-outside-eea map and text, ConfigboxViewAdminconfig::getViewAttributes()). The warning is
 * a `.cb-ai-region-warning` element after the field's input; it follows the picker's change event.
 */
define(['cbj'], function(cbj) {

	"use strict";

	// The address the last scroll was for. Saving re-renders the form in place and runs initEach again
	// with the same address - the page must then stay where the person was working, not jump back.
	let scrolledFor = '';

	const module = {

		initEach: function() {

			module.initRegionWarnings();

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

		},

		/**
		 * The data-location warning under each AI model picker. Idempotent: initEach runs again after a save.
		 */
		initRegionWarnings: function() {

			const view = document.querySelector('.view-adminconfig[data-ai-outside-eea]');

			if (!view) {
				return;
			}

			let outside = {};
			let fields = [];

			try {
				outside = JSON.parse(view.dataset.aiOutsideEea || '{}');
				fields = JSON.parse(view.dataset.aiModelFields || '[]');
			}
			catch (e) {
				return;
			}

			const text = view.dataset.aiOutsideEeaText || '';

			for (const name of fields) {

				const select = view.querySelector('select[name="' + name + '"]');

				if (!select) {
					continue;
				}

				let warning = view.querySelector('.cb-ai-region-warning[data-for="' + name + '"]');

				if (!warning) {
					warning = document.createElement('div');
					warning.className = 'alert alert-warning small py-2 px-3 mt-2 mb-0 cb-ai-region-warning';
					warning.setAttribute('role', 'note');
					warning.dataset.for = name;
					const field = select.closest('.form-field, .cb-field-input, .property-field') || select.parentElement;
					field.appendChild(warning);
				}

				const update = () => {
					const provider = outside[select.value];
					warning.hidden = !provider;
					warning.textContent = provider ? text.replace('%s', provider) : '';
				};

				if (!select.dataset.cbRegionWarningBound) {
					select.dataset.cbRegionWarningBound = '1';
					select.addEventListener('change', update);
				}

				update();
			}

		}

	};

	return module;

});
