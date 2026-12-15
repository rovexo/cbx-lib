/**
 * @module configbox/quotelineprices
 *
 * The unit price fields of a quote's lines where staff set the store's own prices - the storefront
 * pricing page (views/quotepricing, layout quote) and the back-office quote (views/quote). Each field
 * carries its list price (`data-list-price`); next to it "Back to the list price" puts that price back,
 * and shows only while the field holds another one. Saving is the form's own (configbox/xhrforms on the
 * pricing page, a plain post in the back office): the server takes a unit price equal to the list price
 * as "no price of our own", so nothing is worked out here.
 *
 * Bound once per document, so a view put in place by configbox/xhrforms keeps working.
 */
define([], function() {

	"use strict";

	const FIELD = 'input[data-list-price]';
	const RESET = '.cb-quote-pricing-reset, .cb-quote-reset-list';

	/**
	 * @param {HTMLInputElement} field
	 * @returns {HTMLElement|null} its "Back to the list price" button
	 */
	const resetOf = (field) => field.parentElement?.querySelector(RESET) || null;

	/**
	 * @param {string} value
	 * @returns {number|null}
	 */
	const toNumber = (value) => {
		const normalised = String(value).trim().replace(',', '.');
		return (normalised === '' || Number.isNaN(Number(normalised))) ? null : Number(normalised);
	};

	/**
	 * Shows the button while the field holds a price other than the list price.
	 *
	 * @param {HTMLInputElement} field
	 */
	const update = (field) => {
		const button = resetOf(field);
		if (!button) {
			return;
		}
		const value = toNumber(field.value);
		button.hidden = (value === null || value === toNumber(field.dataset.listPrice));
	};

	return {

		init: function() {

			if (document.documentElement.dataset.cbQuoteLinePrices === '1') {
				return;
			}

			document.documentElement.dataset.cbQuoteLinePrices = '1';

			document.addEventListener('input', (event) => {
				if (event.target.matches?.(FIELD)) {
					update(event.target);
				}
			});

			document.addEventListener('click', (event) => {

				const button = event.target.closest?.(RESET);

				if (!button) {
					return;
				}

				event.preventDefault();

				const field = button.parentElement?.querySelector(FIELD);

				if (field) {
					field.value = field.dataset.listPrice;
					field.dispatchEvent(new Event('input', { bubbles: true }));
					field.focus();
				}
			});
		},

	};

});
