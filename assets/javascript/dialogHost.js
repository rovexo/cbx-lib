/* global define: false */
/**
 * @module configbox/dialogHost
 *
 * The one way a dialog gets to the end of <body>, where no container of the page clips it or stacks over it.
 *
 * Bootstrap and the storefront's styles apply inside a .cb-content only (bootstrap-namespaced.css, storefront.css):
 * right on the body a dialog has bare fields and a close button without its icon. So it stands in a host of its
 * own, a .cb-content with the store's colour scheme.
 */
define(['configbox/colorScheme'], function(colorScheme) {

	"use strict";

	const module = {

		/**
		 * @returns {HTMLElement} An empty host at the end of the page
		 */
		create: function() {
			const host = document.createElement('div');
			host.className = 'cb-content cb-dialog-host';
			colorScheme.applyTo(host);
			document.body.appendChild(host);
			return host;
		},

		/**
		 * Puts a dialog at the end of the page.
		 *
		 * @param {HTMLElement} dialog The .modal, or a .cb-content with the .modal in it (a copy of a <template>)
		 * @returns {HTMLElement} The host. Remove it once the dialog is gone for good.
		 */
		add: function(dialog) {

			if (dialog.classList.contains('cb-content')) {
				colorScheme.applyTo(dialog);
				document.body.appendChild(dialog);
				return dialog;
			}

			const host = module.create();
			host.appendChild(dialog);
			return host;
		}

	};

	return module;

});
