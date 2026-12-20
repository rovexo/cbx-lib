/* global define: false */

/**
 * @module configbox/savedcarts
 *
 * The tab "Saved carts" of the customer area and the partner area (views/commerce2customer/tmpl/list_savedcarts.php).
 * "Open in cart" puts the saved cart in the place of the cart on the page: where that holds something
 * (data-replaces="1"), a dialog asks first (configbox/dialog, the <template> cb-dialog-replace-cart on the page).
 * The form (data-cb-saved-cart-open) is then sent the plain way and leads to the cart; `replace` says that the person
 * was asked. Without this script the page asks.
 */
define(['configbox/dialog'], function(dialog) {

	"use strict";

	const TEMPLATE_ID = 'cb-dialog-replace-cart';

	/**
	 * @param {SubmitEvent} event
	 * @returns {Promise<void>}
	 */
	const onSubmit = async (event) => {

		const form = event.target;

		if (!(form instanceof HTMLFormElement) || !form.matches('form[data-cb-saved-cart-open]')) {
			return;
		}

		event.preventDefault();

		const button = form.querySelector('button[type="submit"]');

		if (button.classList.contains('is-busy')) {
			return;
		}

		if (form.dataset.replaces === '1' && form.elements.namedItem('replace').value !== '1') {

			const text = document.getElementById(TEMPLATE_ID).content.querySelector('.cb-dialog-text').dataset.text;

			if (!await dialog.open(TEMPLATE_ID, text)) {
				return;
			}

			form.elements.namedItem('replace').value = '1';
		}

		button.classList.add('is-busy');
		button.setAttribute('aria-busy', 'true');
		form.submit();
	};

	return {

		/** Once per document: a list put in place after a removal keeps working. */
		initSavedCarts: function() {

			if (document.documentElement.dataset.cbSavedCarts === '1') {
				return;
			}

			document.documentElement.dataset.cbSavedCarts = '1';
			document.addEventListener('submit', onSubmit);

			// Back from the cart: the browser shows the page as it was left, with a busy button
			window.addEventListener('pageshow', (event) => {
				if (event.persisted && document.querySelector('form[data-cb-saved-cart-open]')) {
					window.location.reload();
				}
			});
		}

	};

});
