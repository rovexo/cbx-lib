/* global define: false */
/**
 * @module configbox/colorScheme
 *
 * Gives a dialog the page's storefront colour scheme (store setting "Colour scheme of the storefront").
 * The server puts the scheme's class on every storefront view (helpers/storefrontscheme.php); a dialog sits
 * at the end of <body>, outside the view, in a .cb-content wrapper of its own.
 */
define([], function() {

	"use strict";

	const CLASSES = ['cb-scheme-light', 'cb-scheme-dark', 'cb-scheme-auto'];

	return {

		/**
		 * @param {Element} host the dialog's .cb-content wrapper
		 */
		applyTo: function(host) {
			const view = document.querySelector(CLASSES.map((name) => '.cb-content.' + name).join(','));
			host.classList.add(...CLASSES.filter((name) => view?.classList.contains(name)));
		}

	};

});
