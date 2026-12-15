/**
 * @module configbox/selectionlist
 *
 * Unfolds and folds a line's selections on quote and order pages ("Show all 23 selections" / "Show
 * fewer"). The page is printed folded - the folded selections carry `cb-selection-extra` inside an
 * element with `cb-selections-collapsed` - and the button names that element in aria-controls.
 *
 * One delegated listener for the whole document, so lists injected later (the back office loads its
 * views by XHR, the cart and order details sit in modals) need no init of their own. A native button:
 * Enter and Space work as they do on any button.
 *
 * @see views/selectionlist, helpers/selectionlist.php
 */
define([], function() {

	'use strict';

	let bound = false;

	/**
	 * @param {HTMLButtonElement} button
	 */
	const toggle = function(button) {
		const target = document.getElementById(button.getAttribute('aria-controls') || '');
		if (!target) {
			return;
		}
		const expand = button.getAttribute('aria-expanded') !== 'true';
		target.classList.toggle('cb-selections-collapsed', !expand);
		button.setAttribute('aria-expanded', expand ? 'true' : 'false');
		const label = button.querySelector('.cb-selections-toggle-label') ?? button;
		label.textContent = expand ? button.dataset.labelLess : button.dataset.labelMore;
	};

	return {

		init: function() {

			if (bound) {
				return;
			}
			bound = true;

			document.addEventListener('click', function(event) {
				const button = event.target instanceof Element ? event.target.closest('.cb-selections-toggle') : null;
				if (button) {
					event.preventDefault();
					toggle(button);
				}
			});

			// For the specs: the listener is in place.
			document.documentElement.dataset.cbSelectionList = '1';
		},

		toggle: toggle

	};

});
