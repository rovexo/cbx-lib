/**
 * @module configbox/paymentResult
 *
 * The payment-result page's one job beyond rendering state: when the pending payment runs the
 * ONSITE flow, mount the provider's client module into the page (docs §11). The module id comes
 * from the markup (the provider declared it server-side); this module requires it on demand and
 * hands it the container, the persisted clientConfig, and the hooks — nothing provider-specific
 * lives here.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/paymentResult
	 */
	const module = {

		initOnce: function() {

			module.startPendingPoll();

			const slot = cbj('.cbx-onsite-payment').first();
			const moduleId = slot.data('client-module');

			if (!slot.length || !moduleId) {
				return;
			}

			// The provider's module loads only on pages that need it — a redirect or instructions
			// payment never pays the weight.
			window.cbrequire([moduleId], function(clientModule) {
				clientModule.mount(slot.get(0), slot.data('client-config') || {}, {
					returnUrl: slot.data('return-url'),
					// Presentation-only by contract: money state resolves server-side at returnUrl.
					onSettled: function() {
						window.location = slot.data('return-url');
					},
					onFailed: function(message) {
						const box = cbj('.cbx-onsite-messages').first();
						box.empty().append(cbj('<div>', { 'class': 'cbx-onsite-message-error', 'text': String(message || '') }));
					}
				});
			});

		},

		/**
		 * The pending page resolves itself (docs §15): while an async channel (webhook/poll) can
		 * still settle the payment, ask the status endpoint every few seconds and forward to the
		 * outcome URL the moment it changes — the customer watches the confirmation arrive instead
		 * of refreshing. Bounded: ~3 minutes, then the page simply stays pending (the order and
		 * ledger remain correct; email/admin paths take over).
		 */
		startPendingPoll: function() {

			const result = cbj('.cbx-payment-result[data-poll="1"]').first();
			const statusUrl = result.data('status-url');
			const startOutcome = result.data('outcome');

			if (!result.length || !statusUrl) {
				return;
			}

			let polls = 0;
			const timer = setInterval(async function() {

				polls += 1;
				if (polls > 45) {
					clearInterval(timer);
					return;
				}

				try {
					const answer = await cbj.getJSON(statusUrl);
					if (answer && answer.success !== false && answer.outcome && answer.outcome !== startOutcome && answer.url) {
						clearInterval(timer);
						window.location = answer.url;
					}
				}
				catch (e) {
					// One failed poll is noise; the next tick tries again.
				}

			}, 4000);

		}

	};

	return module;

});
