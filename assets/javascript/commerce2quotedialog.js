/* global define: false */
/**
 * The dialog "Add to a quote" on the configurator page, for somebody of a sales partner: puts the
 * finished configuration into one of the company's open quotes or into a new one, then goes to
 * that quote in the partner area.
 *
 * The dialog itself is rendered by the server on request (views/commerce2partner/tmpl/quotedialog.php).
 *
 * A visitor who is not signed in gets the button too, marked data-needs-login (ConfigboxCommerce2Partner::
 * getConfiguratorFinishOptions()): pressing it opens the sign-in modal first (configbox/loginModal), and
 * once they are signed in the same steps run on - the configuration on the page is the one that goes in.
 *
 * @module configbox/commerce2quotedialog
 */
define(['cbj', 'bootstrap', 'configbox/server', 'configbox/configurator', 'configbox/loginModal'], function(cbj, bootstrap, server, configurator, loginModal) {

	"use strict";

	const module = {

		initQuoteDialog: function() {

			cbj(document).on('click', '.trigger-add-to-quote', module.onAddToQuote);
			cbj(document).on('change', '.commerce2-quote-dialog input[name=quote_id], .commerce2-quote-dialog select[name=customer_id]', module.onChoiceChange);
			cbj(document).on('submit', '.commerce2-quote-dialog-form', module.onSubmit);

		},

		/**
		 * Checks the configuration is complete (and shows what is missing, as "Add to cart" does),
		 * then opens the dialog.
		 * @param {Event} event
		 */
		onAddToQuote: async function(event) {

			event.preventDefault();
			event.stopPropagation();

			const btn = cbj(this);

			if (configurator.getBtnState(btn) === 'processing') {
				return;
			}

			configurator.setBtnState(btn, 'processing');

			// Not signed in: the sign-in modal first - outside the configurator's request queue, which
			// would otherwise wait for the visitor. Closed without signing in: nothing happens.
			if (btn.attr('data-needs-login') === '1') {
				const signedIn = await loginModal.ensureLoggedIn();
				if (!signedIn) {
					configurator.setBtnState(btn, 'normal');
					return;
				}
				cbj('.trigger-add-to-quote').removeAttr('data-needs-login');
			}

			configurator.queueRequest(async function() {

				const data = {cartPositionId: configurator.getCartPositionId()};

				try {

					const missingSelections = await server.makeRequest('configuratorpage', 'getMissingSelectionsProduct', data);

					if (missingSelections.length !== 0) {
						configurator.noScroll = true;
						configurator.switchPage(missingSelections[0].pageId, function() {
							delete configurator.noScroll;
							configurator.addValidationErrors(missingSelections);
						});
						return;
					}

					const response = await server.makeRequest('commerce2partner', 'getQuoteDialog', data);

					if (response.success !== true) {
						window.alert(response.feedback);
						return;
					}

					module.openDialog(response.html, data.cartPositionId);

				}
				finally {
					configurator.setBtnState(btn, 'normal');
				}

			});

		},

		/**
		 * @param {String} html The dialog as the server rendered it
		 * @param {Number} cartPositionId The configuration it is about
		 */
		openDialog: function(html, cartPositionId) {

			cbj('.commerce2-quote-dialog').remove();

			const dialog = cbj(html).filter('.commerce2-quote-dialog');
			dialog.data('cart-position-id', cartPositionId);
			cbj('body').append(dialog);

			const element = dialog.get(0);

			// Bootstrap 5 dispatches native events - jQuery's .on() does not hear them.
			element.addEventListener('hidden.bs.modal', function() {
				bootstrap.Modal.getInstance(element)?.dispose();
				dialog.remove();
			});

			element.addEventListener('shown.bs.modal', function() {
				dialog.find('input[name=quote_id]:checked, select[name=customer_id]:visible, input[name=customer_name]:visible').first().trigger('focus');
			});

			module.onChoiceChange.call(element);

			new bootstrap.Modal(element).show();

		},

		/**
		 * Shows what a new quote needs only while "a new quote" is chosen, and the name field only
		 * while "a new customer" is.
		 */
		onChoiceChange: function() {

			const dialog = cbj(this).closest('.commerce2-quote-dialog');
			const picked = dialog.find('input[name=quote_id]:checked');
			const isNew = (picked.length === 0 || picked.val() === '0');

			dialog.find('.commerce2-quote-dialog-new-fields').prop('hidden', !isNew);
			dialog.find('.commerce2-quote-dialog-customer-name').prop('hidden', dialog.find('select[name=customer_id]').val() !== 'new');
			dialog.find('.commerce2-quote-dialog-error').prop('hidden', true);

		},

		/**
		 * @param {Event} event
		 */
		onSubmit: async function(event) {

			event.preventDefault();

			const form = cbj(this);
			const dialog = form.closest('.commerce2-quote-dialog');
			const btn = form.find('.button-commerce2-quote-dialog-submit');

			if (btn.prop('disabled')) {
				return;
			}

			const picked = form.find('input[name=quote_id]:checked');

			const data = {
				cartPositionId: dialog.data('cart-position-id'),
				quote_id: (picked.length !== 0) ? picked.val() : '0',
				customer_id: form.find('select[name=customer_id]').val() ?? '',
				customer_name: form.find('input[name=customer_name]').val() ?? '',
				// The session's form token (ConfigboxFormTokenHelper): the task refuses a request without it.
				cb_form_token: form.find('input[name=cb_form_token]').val() ?? ''
			};

			btn.prop('disabled', true);
			form.find('.commerce2-quote-dialog-spinner').prop('hidden', false);
			form.find('.commerce2-quote-dialog-error').prop('hidden', true);

			let response;

			try {
				response = await server.makeRequest('commerce2partner', 'putConfigurationInQuote', data);
			}
			catch (error) {
				response = {success: false, feedback: ''};
			}

			if (response.success === true) {
				// The button stays busy: the page is on its way to the quote.
				window.location.href = response.redirectUrl;
				return;
			}

			btn.prop('disabled', false);
			form.find('.commerce2-quote-dialog-spinner').prop('hidden', true);
			form.find('.commerce2-quote-dialog-error').text(response.feedback || form.data('failed') || '').prop('hidden', false);

		}

	};

	return module;

});
