/**
 * @module configbox/payments/klarna
 *
 * Klarna's widget on the Commerce payment page. It shows what Klarna offers for the order; authorize() opens Klarna's
 * window over the page, where the customer signs in and approves the purchase. Nothing is charged by that: the server
 * makes the order of the approval.
 *
 * Before the widget loads, `cbx:klarna-options` bubbles from the slot: a store's script can change `detail.load` and
 * `detail.authorize` (options of Klarna.Payments.load() and authorize()). See
 * docs/customization/storefront/checkout-and-quotes.md.
 */
define([], function() {

	"use strict";

	const INSTANCE = 'cbx-klarna';

	/**
	 * @exports configbox/payments/klarna
	 */
	const module = {

		/** @type {Object} options of authorize() */
		authorizeOptions: {},

		/**
		 * @param {HTMLElement} slot
		 * @param {{clientToken: string, categories: string[]}} payload
		 * @returns {Promise<boolean>} false when Klarna offers the customer nothing
		 */
		mount: async function(slot, payload) {

			const options = {
				load: { container: slot, payment_method_categories: payload.categories, instance_id: INSTANCE },
				authorize: { payment_method_categories: payload.categories, instance_id: INSTANCE }
			};
			slot.dispatchEvent(new CustomEvent('cbx:klarna-options', { bubbles: true, detail: options }));
			module.authorizeOptions = options.authorize;

			window.Klarna.Payments.init({ client_token: payload.clientToken });

			const answer = await new Promise((resolve) => { window.Klarna.Payments.load(options.load, resolve); });
			return answer?.show_form === true;

		},

		/**
		 * Opens Klarna's window. To be called from the click itself, or the browser blocks it.
		 *
		 * @returns {Promise<string>} approved | cancelled (the customer closed it, and can try again) | refused
		 */
		authorize: async function() {
			const answer = await new Promise((resolve) => { window.Klarna.Payments.authorize(module.authorizeOptions, resolve); });
			if (answer?.approved === true && answer.authorization_token) {
				return 'approved';
			}
			return (answer?.show_form === true) ? 'cancelled' : 'refused';
		}

	};

	return module;

});
