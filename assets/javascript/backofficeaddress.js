/**
 * Reads a back-office address the way the platform writes it: whether it leads into this back office, and the screen,
 * the record, the field and the part it points at.
 *
 * WHY THE SERVER SAYS THE FORM. Every platform writes its back-office addresses differently - Joomla
 * administrator/index.php?option=com_configbox&controller=quotes, WordPress wp-admin/admin.php?page=quotes&controller=quotes,
 * Magento admin/configbox/admin/index/controller/quotes/key/<secret>/ - and a script that guessed them would need a rule
 * per platform. The server learns the form from its own address builder (ConfigboxBackOfficeMap::getAddressForm()) and
 * the assistant's panel hands it over (data-cb-backoffice-address on .cb-assistant):
 *
 *   {style: 'query'|'path', base: '<address the parameters follow>', screenKeys: ['controller', ...], required: {option: 'com_configbox'}}
 *
 * Without one (a store's own panel template that leaves it out) the form is this page's own address, query style.
 *
 * Pure functions, no state: a store's script may use them too (cbrequire(['configbox/backofficeaddress'], ...)).
 *
 * @module configbox/backofficeaddress
 * @see helpers/backofficemap.php getAddressForm()
 * @see assets/javascript/adminassistant.js
 */
define([], function() {
	"use strict";

	/** "/administrator/" and "/administrator/index.php" are the same entry point. */
	const entryPoint = (path) => String(path).replace(/index\.php$/, '');

	const module = {

		/**
		 * The form when the server gave none: the parameters in the query string of this page's own entry point.
		 *
		 * @param {String} currentHref
		 * @returns {{style: String, base: String, screenKeys: String[], required: Object}}
		 */
		getDefaultForm: function(currentHref) {
			const here = new URL(currentHref);
			return {style: 'query', base: here.origin + here.pathname, screenKeys: ['controller'], required: {option: 'com_configbox'}};
		},

		/**
		 * The form the assistant's panel carries, or the default.
		 *
		 * @param {Element|null} panel .cb-assistant
		 * @param {String} currentHref
		 * @returns {Object}
		 */
		getFormOf: function(panel, currentHref) {
			const raw = panel?.getAttribute('data-cb-backoffice-address') ?? '';
			if (raw !== '') {
				try {
					const form = JSON.parse(raw);
					if (form && (form.style === 'query' || form.style === 'path') && typeof form.base === 'string') {
						return form;
					}
				}
				catch (e) {
					// A broken attribute is the default form, not a dead panel
				}
			}
			return module.getDefaultForm(currentHref);
		},

		/**
		 * Reads an address.
		 *
		 * @param {String} href Absolute, relative or only a fragment (read against currentHref)
		 * @param {Object} form @see getFormOf()
		 * @param {String} currentHref The page the address is read on
		 * @returns {{params: Object<String, String>, controller: String, focus: String, part: String}|null}
		 *   null when the address does not lead into this back office. controller '' when the address names no screen (the
		 *   back office's start page); part is the "Show me" fragment's id (#cb-part-<id>), '' for none.
		 */
		read: function(href, form, currentHref) {

			let target;
			let base;

			try {
				target = new URL(String(href ?? ''), currentHref);
				base = new URL(form.base, currentHref);
			}
			catch (e) {
				return null;
			}

			// Same site as the page it is read on: the base's own origin may be the configured one, the page's is the real one
			if (target.origin !== new URL(currentHref).origin) {
				return null;
			}

			const params = {};

			if (form.style === 'path') {

				const basePath = base.pathname.replace(/\/?$/, '/');
				const path = target.pathname.replace(/\/?$/, '/');
				// Magento leaves out the action "index" when an address has no parameters
				const shortBase = basePath.replace(/index\/$/, '');

				let rest;
				if (path.indexOf(basePath) === 0) {
					rest = path.substring(basePath.length);
				}
				else if (path === shortBase) {
					rest = '';
				}
				else {
					return null;
				}

				const segments = rest.split('/').filter((segment) => segment !== '');
				for (let i = 0; i + 1 < segments.length; i += 2) {
					params[decodeURIComponent(segments[i])] = decodeURIComponent(segments[i + 1]);
				}

			}
			else if (entryPoint(target.pathname) !== entryPoint(base.pathname)) {
				return null;
			}

			// The query string counts in both styles (Magento takes some parameters there as well)
			target.searchParams.forEach((value, key) => {
				params[key] = value;
			});

			const required = form.required || {};
			const mismatch = Object.keys(required).some((key) => params[key] !== undefined && params[key] !== required[key]);
			if (mismatch) {
				return null;
			}

			const screenKeys = Array.isArray(form.screenKeys) && form.screenKeys.length ? form.screenKeys : ['controller'];
			const controller = screenKeys.map((key) => params[key] || '').find((value) => value !== '') || '';
			const found = /^#cb-part-([a-z0-9]+)$/i.exec(target.hash);

			return {
				params: params,
				controller: controller,
				focus: params.focus || '',
				part: found ? found[1] : '',
			};

		},

	};

	return module;

});
