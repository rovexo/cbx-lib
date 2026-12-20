/**
 * @module configbox/quoteRecord
 *
 * The forms of the back-office quote's summary card (views/quote): releasing or saving the prices,
 * answering without prices, the internal note. Each is a plain post that takes a moment (totals are
 * rebuilt, the customer is e-mailed), so its button says that it is running and cannot be pressed twice.
 *
 * Bound once per document, so a quote opened without a page load is covered.
 */
define([], function() {

	"use strict";

	/**
	 * The answer without prices needs a message - blanks are none.
	 *
	 * @param {HTMLFormElement} form
	 * @returns {boolean} whether the form may go out
	 */
	const hasMessage = (form) => {

		const message = form.querySelector('.cb-quote-decline-message');

		if (!message || message.value.trim() !== '') {
			return true;
		}

		message.classList.add('is-invalid');
		message.focus();
		return false;
	};

	return {

		initOnce: function() {

			document.addEventListener('submit', (event) => {

				const form = event.target;

				if (!form.closest('.cb-quote-summary')) {
					return;
				}

				if (!hasMessage(form)) {
					event.preventDefault();
					return;
				}

				const buttons = form.querySelectorAll('button[type=submit]');
				(event.submitter || buttons[0])?.querySelector('.spinner-border')?.classList.remove('d-none');

				// After the submit took its values: the pressed button's own value (the outcome) goes with them.
				window.setTimeout(() => {
					buttons.forEach((button) => {
						button.disabled = true;
					});
				}, 0);

			});

			// Back from the next page (the browser's cache): the buttons work again.
			window.addEventListener('pageshow', (event) => {
				if (!event.persisted) {
					return;
				}
				document.querySelectorAll('.cb-quote-summary form button[type=submit]').forEach((button) => {
					button.disabled = false;
					button.querySelector('.spinner-border')?.classList.add('d-none');
				});
			});

		},

	};

});
