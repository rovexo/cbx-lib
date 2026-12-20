/* global define: false */

/**
 * @module configbox/customerformpage
 *
 * What the pages around the customer form share (the quotation request, Save cart): send the form with the
 * cart, say problems where they belong - on the fields, or above the buttons - and go on where the server says.
 */
define(['configbox/customerform', 'configbox/server'], function(customerForm, server) {

	"use strict";

	/**
	 * @exports configbox/customerformpage
	 */
	const module = {

		/**
		 * @param {HTMLElement} button The pressed button; busy until the next page or a problem is there
		 * @param {HTMLElement} view   The page's view, with data-cart-id and a .cb-request-failure
		 * @param {string} controller
		 * @param {string} task
		 * @param {Object=} extraData  Sent along with the customer form
		 * @param {Object=} options    onSuccess(response): what happens once it worked, in place of going where the
		 *                             server says (the dialog "Save your cart" stays on the page)
		 * @returns {Promise<?CbResponse>} The answer; null when nothing was sent (busy, or the fields said what is missing)
		 */
		submit: async function(button, view, controller, task, extraData, options) {

			if (button.classList.contains('is-busy')) {
				return null;
			}

			const failure = view.querySelector('.cb-request-failure');

			// What is missing is said without a request
			if (!customerForm.validate()) {
				return null;
			}

			button.classList.add('is-busy');
			button.setAttribute('aria-busy', 'true');
			if (failure) {
				failure.hidden = true;
			}

			let response = null;
			try {
				response = await server.request(controller, task, {
					...customerForm.getCustomerFormData(),
					cartId: view.dataset.cartId,
					...extraData,
				});
			}
			catch (error) {
				// The request never got through (no connection): said like any other failure
				response = { ok: false, data: {}, validationIssues: [], errors: [failure?.dataset.textFailed ?? ''] };
			}

			customerForm.removeValidationIssues();

			if (response.ok && typeof options?.onSuccess === 'function') {
				button.classList.remove('is-busy');
				button.removeAttribute('aria-busy');
				options.onSuccess(response);
				return response;
			}

			if (response.ok && response.data.redirectUrl) {
				// Stays busy: the next page is on its way
				window.location.href = response.data.redirectUrl;
				return response;
			}

			button.classList.remove('is-busy');
			button.removeAttribute('aria-busy');

			if (response.validationIssues.length) {
				customerForm.displayValidationIssues(response.validationIssues);
				return response;
			}

			if (failure && response.errors.length) {
				failure.textContent = response.errors.join(' ');
				failure.hidden = false;
			}

			return response;

		}

	};

	return module;

});
