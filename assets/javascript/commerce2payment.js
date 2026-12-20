/**
 * @module configbox/commerce2payment
 *
 * The Commerce payment page. Reads #commerce2-payment-bridge-data and runs the handler for the order's flow, so one
 * view serves every on-page shape without a per-provider template:
 *
 *   - 'tokenize' - card fields on our page, a token of them goes to /confirm and the server charges it
 *                  (Braintree / Authorize.Net Accept.js shape). The sandbox provider uses this.
 *   - 'element'  - card fields, the client "confirms" (a simulated step for the sandbox) and sends an intent id to
 *                  /confirm, the server verifies it.
 *   - 'stripe'   - Stripe's Payment Element, confirmed in the browser (3DS opens inline), then the PaymentIntent id
 *                  goes to /confirm for the server to re-check.
 *   - 'poll'     - no card entry: the waiting card, asking /status until the webhook settled the order.
 *
 * The browser is never trusted for the outcome: /confirm answers {status, redirect} from the processor. On 'paid' the
 * page goes to the confirmation. "No money was taken" is said only where the provider said so; where the answer is
 * missing the page says that it does not know yet and keeps asking.
 *
 * "Pay" is disabled in the template. It opens once its handler is there (enablePayButton) - pressed before that, the browser
 * itself would send the form and leave the page.
 */
define(['cbj', 'configbox/cardfields'], function(cbj, cardFields) {

	"use strict";

	const POLL_FIRST_MS = 1500;
	const POLL_EVERY_MS = 3000;
	const POLL_TIMES = 40; // about 2 minutes

	/**
	 * @exports configbox/commerce2payment
	 */
	const module = {

		/** @type {Object} the page's data (the template's JSON) */
		data: {},

		isReady: false,
		isBusy: false,
		isPolling: false,

		initBridge: function() {

			const dataEl = document.getElementById('commerce2-payment-bridge-data');
			if (!dataEl) {
				return;
			}
			module.data = JSON.parse(dataEl.textContent);

			switch (module.data.flow) {
				case 'stripe': module.initStripe(); break;
				case 'poll': module.poll(); break;
				default: module.initCardForm(); break;
			}

		},

		// --- Our own card fields (tokenize, element) --------------------------------------------------

		initCardForm: function() {

			const form = cbj('.commerce2-card-form');
			if (form.length === 0) {
				module.poll(); // no fields on this page: all it can do is wait for the provider's word
				return;
			}

			cardFields.init(form);

			form.on('submit', function(event) {

				event.preventDefault();
				if (module.isReady === false || module.isBusy || cardFields.validate(form) === false) {
					return;
				}

				// Stands in for a provider's SDK: the outcome goes into an opaque credential the server re-checks
				const pan = cardFields.digits(form.find('[data-card="number"]').val());
				const outcome = pan.endsWith('0002') ? '_decline' : '_ok';
				const isIntent = (module.data.flow === 'element');
				const credential = (isIntent ? 'sbx_intent_' : 'sbx_tok_') + pan.slice(-4) + outcome;

				module.confirm(isIntent ? { intent_id: credential } : { token: credential });

			});

			module.enablePayButton();

		},

		// --- Stripe's fields ------------------------------------------------------------------------------

		initStripe: function() {

			const publicKey = module.data.config?.publishableKey;
			const clientSecret = module.data.payload?.clientSecret;
			if (typeof window.Stripe !== 'function' || !publicKey || !clientSecret) {
				module.showNotStarted();
				return;
			}

			window.cbrequire(['configbox/payments/stripeelements'], function(stripeElements) {

				const slot = cbj('#commerce2-stripe-element').removeAttr('hidden').get(0);
				const stripe = window.Stripe(publicKey);
				const { elements, paymentElement } = stripeElements.mount(stripe, clientSecret, slot, module.data.locale, module.data.billingDetails);

				cbj('.commerce2-card-form').on('submit', async function(event) {

					event.preventDefault();
					if (module.isReady === false || module.isBusy) {
						return;
					}
					module.hideError();
					module.setBusy(true);

					let result = {};
					try {
						// 3DS opens inline; 'if_required' stays on the page unless the bank forces a redirect
						result = await stripe.confirmPayment({
							elements: elements,
							redirect: 'if_required',
							confirmParams: { return_url: new URL(module.data.returnUrl, document.baseURI).href }
						});
					}
					catch (e) {
						// No answer is not a "no": the server asks Stripe
					}

					// A wrong entry and a declined card: Stripe says it at its field, in the customer's language. Said
					// once - our box is for what belongs to no field.
					if (result.error?.type === 'validation_error' || result.error?.type === 'card_error') {
						module.setBusy(false);
						return;
					}
					const intent = result.paymentIntent || result.error?.payment_intent;
					module.confirm({ intent_id: intent?.id || module.data.payload.intentId || '' });

				});

				paymentElement.on('ready', module.enablePayButton);
				paymentElement.on('loaderror', module.showNotStarted);

			}, module.showNotStarted);

		},

		// --- The server's word ------------------------------------------------------------------------------

		/**
		 * @param {Object} credential what the provider re-checks: intent_id or token
		 */
		confirm: async function(credential) {

			module.hideError();
			module.setBusy(true);

			let answer = null;
			try {
				answer = await cbj.ajax({
					url: module.data.urlConfirm,
					method: 'POST',
					data: { output_mode: 'view_only', ...credential },
					dataType: 'json'
				});
			}
			catch (e) {
				// Lost on the way: the charge may have gone through
			}

			if (answer?.status === 'paid') {
				module.leave(answer.redirect);
				return;
			}
			if (answer?.status === 'pending') {
				module.poll();
				return;
			}
			if (answer?.status === 'failed' && !answer.error) {
				module.setBusy(false);
				module.showDeclined();
				return;
			}
			if (answer?.status === 'failed' && answer.error !== 'confirm_failed') {
				module.setBusy(false);
				module.showNotStarted();
				return;
			}
			module.poll(module.data.texts.unknownTitle, module.data.texts.unknownText);

		},

		/**
		 * Shows the waiting card instead of the form and asks until the payment is decided, or for about 2 minutes.
		 *
		 * @param {string} [title]
		 * @param {string} [text]
		 */
		poll: async function(title, text) {

			if (module.isPolling) {
				return;
			}
			module.isPolling = true;

			const card = cbj('.commerce2-bridge-processing');
			const formCard = cbj('.commerce2-payment-form-card');
			if (title) {
				card.find('.cb-payment-state-title').text(title);
				card.find('.cb-payment-state-text').text(text);
			}
			if (formCard.length) {
				formCard.attr('hidden', 'hidden');
				card.removeAttr('hidden').trigger('focus');
			}

			let answer = null;
			for (let attempt = 0; attempt < POLL_TIMES; attempt++) {

				await new Promise((resolve) => { window.setTimeout(resolve, attempt ? POLL_EVERY_MS : POLL_FIRST_MS); });
				try {
					answer = await cbj.ajax({ url: module.data.urlStatus, method: 'GET', dataType: 'json' });
				}
				catch (e) {
					continue; // one lost answer says nothing, the next one may
				}

				if (answer?.status === 'paid') {
					module.leave(answer.redirect);
					return;
				}
				if (answer?.status === 'failed' && !answer.error) {
					module.isPolling = false;
					card.attr('hidden', 'hidden');
					formCard.removeAttr('hidden');
					module.setBusy(false);
					module.showDeclined();
					return;
				}

			}

			card.addClass('is-late').find('.cb-payment-state-text').text(module.data.texts.late);

		},

		leave: function(url) {
			window.location = url || module.data.returnUrl;
		},

		// --- The button ----------------------------------------------------------------------------------------

		/** The template prints the button disabled: pressed before the handler is bound, it would submit the plain form. */
		enablePayButton: function() {
			module.isReady = true;
			module.updateButton();
		},

		setBusy: function(isBusy) {
			module.isBusy = isBusy;
			module.updateButton();
		},

		updateButton: function() {
			cbj('.commerce2-pay-button')
				.prop('disabled', module.isReady === false || module.isBusy)
				.toggleClass('is-waiting', module.isReady === false)
				.toggleClass('is-busy', module.isBusy);
		},

		// --- Messages ---------------------------------------------------------------------------------------------

		/** The provider said no, and no field of the form says so: our words, in the box. */
		showDeclined: function() {
			module.showError(module.data.texts.declinedTitle, module.data.texts.declinedText);
		},

		/** Nothing can be paid here now: "Pay" stays closed. */
		showNotStarted: function() {
			module.isReady = false;
			module.updateButton();
			cbj('.commerce2-pay-button').removeClass('is-waiting');
			cbj('#commerce2-stripe-element').attr('hidden', 'hidden');
			module.showError(module.data.texts.notStartedTitle, module.data.texts.notStartedText);
		},

		showError: function(title, text) {
			const box = cbj('.commerce2-bridge-error');
			box.find('.cb-payment-message-title').text(title);
			box.find('.cb-payment-message-text').text(text);
			box.removeAttr('hidden').trigger('focus');
		},

		hideError: function() {
			cbj('.commerce2-bridge-error').attr('hidden', 'hidden');
		}

	};

	return module;

});
