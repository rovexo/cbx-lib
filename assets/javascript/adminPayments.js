/**
 * @module configbox/adminPayments
 *
 * The payment detail screen's actions: settle, fail, poll the provider, add a note. Every one is a
 * call-read-decide mutation through configbox/server (the adminOrders pattern) — the buttons carry
 * their endpoint URL, the JS posts payment_id plus the shared note field, and the screen reloads
 * only after the endpoint said it worked, so a refused state change (the service's transition matrix
 * saying no) shows its reason instead of dressing up as success.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @exports configbox/adminPayments
	 */
	const module = {

		initPaymentOnce: function() {

			cbj(document).on('click', '.trigger-payment-settle, .trigger-payment-fail, .trigger-payment-poll', module.onAction);
			cbj(document).on('click', '.trigger-payment-note', module.onAddNote);

		},

		initPaymentEach: function() {
		},

		/**
		 * Settle / fail / poll — same shape: post, report, reload on success (state pill, actions and
		 * timeline all change with the state, so a reload is the honest refresh).
		 *
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onAction: async function(event) {

			event.preventDefault();

			const button = cbj(this);
			button.prop('disabled', true);

			const response = await server.requestUrl(button.data('url'), module.payload(button));

			module.report(button, response);

			if (response.ok) {
				window.location.reload();
				return;
			}

			button.prop('disabled', false);

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onAddNote: async function(event) {

			event.preventDefault();

			const button = cbj(this);
			const payload = module.payload(button);

			if (payload.note === '') {
				module.showMessages(button, [button.closest('.cbx-payment-detail').find('.cbx-payment-note-input').attr('placeholder')], false);
				return;
			}

			button.prop('disabled', true);

			const response = await server.requestUrl(button.data('url'), payload);

			module.report(button, response);

			if (response.ok) {
				window.location.reload();
				return;
			}

			button.prop('disabled', false);

		},

		/**
		 * @param {jQuery} button
		 * @returns {{payment_id: number, note: string}}
		 */
		payload: function(button) {

			const detail = button.closest('.cbx-payment-detail');

			return {
				payment_id: parseInt(button.closest('.cbx-payment-actions').data('payment-id'), 10),
				note: String(detail.find('.cbx-payment-note-input').val() || '').trim()
			};

		},

		/**
		 * @param {jQuery} context An element inside the payment screen.
		 * @param {CbResponse} response
		 */
		report: function(context, response) {

			const messages = response.ok ? response.messages : response.errors;
			module.showMessages(context, messages, response.ok);

		},

		/**
		 * @param {jQuery} context
		 * @param {String[]} messages
		 * @param {boolean} ok
		 */
		showMessages: function(context, messages, ok) {

			const box = context.closest('.cbx-payment-detail').find('.cbx-payment-messages').first();

			box.empty();
			for (const message of messages) {
				box.append(cbj('<div>', {
					'class': ok ? 'cbx-payment-message' : 'cbx-payment-message cbx-payment-message-error',
					'text': message
				}));
			}

		}

	};

	return module;

});
