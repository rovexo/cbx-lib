/**
 * @module configbox/adminOrders
 *
 * The order screen's three mutations: set the status, release a generated invoice, upload one.
 *
 * All three used to be plain form posts that mutated and then redirected back to the order, with the
 * outcome delivered as a system message on whatever page you landed on — so a rejected status change
 * looked exactly like an accepted one. They are two steps now: call the endpoint, read what it says,
 * and only then decide what to show. Every call goes through configbox/server, the one place that
 * knows what a ConfigBox endpoint can answer.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @exports configbox/adminOrders
	 */
	const module = {

		initOrdersListOnce: function() {
		},

		initOrdersListEach: function() {
		},

		/**
		 * Binds the order screen's mutations. Delegated on document, so a screen injected by an XHR
		 * view load is live immediately and there is nothing to re-attach.
		 */
		initOrderOnce: function() {

			cbj(document).on('submit', '.cb-order-status-form', module.onSubmitStatus);
			cbj(document).on('submit', '.cb-order-invoice-form', module.onSubmitInvoice);
			cbj(document).on('click', '.cb-order-release-invoice', module.onReleaseInvoice);

			// The materials tab's plain-POST forms (a corrected line, an added part, a hand-over to
			// the ERP): the page reloads with the outcome, but a hand-over can take seconds - the
			// button says so and refuses a second click meanwhile.
			cbj(document).on('submit', '.cb-bom-push-form, .cb-bom-inline-form, .cb-bom-add-line', module.onSubmitMaterialsForm);

		},

		initOrderEach: function() {
		},

		/**
		 * Marks the submitting button busy until the page comes back.
		 *
		 * @param {Event} event
		 */
		onSubmitMaterialsForm: function(event) {

			const form = cbj(this);
			const button = form.find('button[type="submit"]').first();

			if (button.hasClass('cb-busy')) {
				event.preventDefault();
				return;
			}

			button.addClass('cb-busy').attr('aria-busy', 'true');

			const busyLabel = button.data('busy-label');

			if (busyLabel) {
				button.data('idle-label', button.text()).text(busyLabel);
			}

			// Disabling a submit button before the request leaves would drop it from the POST; the
			// class and aria-busy are what stop the second click and style the wait.
			form.find('button[type="submit"]').not(button).prop('disabled', true);

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onSubmitStatus: async function(event) {

			event.preventDefault();

			const form = cbj(this);

			module.report(form, await server.submitForm(form.get(0)));

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onSubmitInvoice: async function(event) {

			event.preventDefault();

			const form = cbj(this);
			const response = await server.submitForm(form.get(0));

			module.report(form, response);

			// The invoice box shows a different thing entirely once an invoice exists, so the screen has
			// to be reloaded — but only after we know it worked.
			if (response.ok) {
				window.location.reload();
			}

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onReleaseInvoice: async function(event) {

			event.preventDefault();

			const button = cbj(this);

			button.prop('disabled', true);

			const response = await server.requestUrl(button.data('url'));

			module.report(button, response);

			if (response.ok) {
				window.location.reload();
				return;
			}

			button.prop('disabled', false);

		},

		/**
		 * Shows whatever the endpoint said, in the order screen's message area.
		 *
		 * @param {jQuery} context An element inside the order screen.
		 * @param {CbResponse} response
		 */
		report: function(context, response) {

			const box = context.closest('.view-adminorder').find('.cb-order-messages').first();
			const lines = response.ok ? response.messages : response.errors;

			if (box.length === 0) {
				if (!response.ok) {
					window.alert(lines.join('\n'));
				}
				return;
			}

			box
				.removeClass('alert alert-success alert-danger')
				.addClass('alert ' + (response.ok ? 'alert-success' : 'alert-danger'))
				.text(lines.join(' '));

		}

	};

	return module;

});
