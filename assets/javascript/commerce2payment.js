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
 *   - 'form'     - the provider's own template part and script: config.module is an AMD module whose init(paymentPage)
 *                  gets this module, mounts its fields, calls enablePayButton() and, on submit, confirm(). Mollie.
 *   - 'klarna'   - Klarna's widget: "Pay" opens Klarna's window over the page, then the server places the order.
 *   - 'paypal'   - PayPal's buttons and card fields (configbox/payments/paypalfields), the approved PayPal order's id goes
 *                  to /confirm and the server captures it.
 *   - 'postfinance' - PostFinance Checkout's methods, their fields in PostFinance's frame. Paying leaves the page and comes
 *                  back over the return URL, so nothing goes to /confirm.
 *   - 'poll'     - no card entry: the waiting card, asking /status until the webhook settled the order.
 *
 * The browser is never trusted for the outcome: /confirm answers {status, redirect} from the processor. On 'paid' the
 * page goes to the confirmation, on 'requires_action' to the bank's page. "No money was taken" is said only where the provider said so; where the answer is
 * missing the page says that it does not know yet and keeps asking.
 *
 * "Pay" is disabled in the template. It opens once its handler is there (enablePayButton) - pressed before that, the browser
 * itself would send the form and leave the page.
 */
define(['cbj', 'configbox/cardfields'], function(cbj, cardFields) {

	"use strict";

	const POLL_FIRST_MS = 1500;
	const POLL_EVERY_MS = 3000;
	const POLL_TIMES = 40; // about 2 minutes, unless the provider's config.waitSeconds says longer (an approval in an app)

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
				case 'form': module.initProviderForm(); break;
				case 'klarna': module.initKlarna(); break;
				case 'paypal': module.initPaypal(); break;
				case 'postfinance': module.initPostfinance(); break;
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
				const { elements, paymentElement } = stripeElements.mount(stripe, clientSecret, slot, module.data.locale, module.data.billingDetails, module.data.config.wallets);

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

		// --- A provider's own part and script ---------------------------------------------------------------

		initProviderForm: function() {

			const name = module.data.config?.module;
			if (!name) {
				module.showNotStarted();
				return;
			}
			window.cbrequire([name], (form) => { form.init(module); }, module.showNotStarted);

			// Back from the bank's page with the browser's button: the page comes as it was left, with Pay at work
			window.addEventListener('pageshow', (event) => {
				if (event.persisted && module.isPolling === false) {
					module.setBusy(false);
				}
			});

		},

		// --- Klarna's widget --------------------------------------------------------------------------------

		initKlarna: function() {

			const slot = document.getElementById('commerce2-klarna-widget');
			if (!slot || !window.Klarna?.Payments || !module.data.payload?.clientToken) {
				module.showNotStarted();
				return;
			}

			// A plain function: RequireJS does not call an async one
			window.cbrequire(['configbox/payments/klarna'], function(klarna) {

				cbj('.commerce2-card-form').on('submit', async function(event) {

					event.preventDefault();
					if (module.isReady === false || module.isBusy) {
						return;
					}
					module.hideError();
					module.setBusy(true);

					let result = 'cancelled';
					try {
						result = await klarna.authorize();
					}
					catch (e) {
						module.setBusy(false);
						module.showNotStarted();
						return;
					}

					if (result === 'approved') {
						module.confirm({});
						return;
					}

					module.setBusy(false);
					if (result === 'refused') {
						module.showRefused();
						return;
					}
					module.showError(module.data.texts.cancelledTitle, module.data.texts.cancelledText);

				});

				klarna.mount(slot, module.data.payload).then(function(isOffered) {
					if (isOffered) {
						module.enablePayButton();
						return;
					}
					module.showRefused();
				}, module.showNotStarted);

			}, module.showNotStarted);

		},

		// --- PayPal's buttons and fields --------------------------------------------------------------------

		initPaypal: function() {
			window.cbrequire(['configbox/payments/paypalfields'], function(paypalFields) {
				paypalFields.init(module);
			}, module.showNotStarted);
		},

		// --- PostFinance's fields --------------------------------------------------------------------------

		initPostfinance: function() {

			const form = cbj('.commerce2-card-form');

			window.cbrequire(['configbox/payments/postfinanceframe'], function(postfinanceFrame) {

				form.on('submit', function(event) {
					event.preventDefault();
					if (module.isReady === false || module.isBusy) {
						return;
					}
					module.hideError();
					module.setBusy(true);
					postfinanceFrame.pay(form.get(0));
				});

				// Back from PostFinance's sign-in with the browser's back button: the page as it was left, "Pay" busy
				window.addEventListener('pageshow', (event) => {
					if (event.persisted) {
						window.location.reload();
					}
				});

				postfinanceFrame.mount(form.get(0), module.data.payload.scriptUrl, {
					onLoading: function() {
						module.isReady = false;
						module.updateButton();
					},
					onReady: function() {
						module.hideError();
						module.enablePayButton();
					},
					onInvalid: function(messages) {
						module.setBusy(false);
						if (messages.length) {
							module.showError(messages[0], messages.slice(1).join(' '));
						}
						else {
							module.showError(module.data.texts.notStartedTitle, module.data.texts.notStartedText);
						}
					},
					onFailed: module.showNotStarted
				});

			}, module.showNotStarted);

		},

		// --- The server's word ------------------------------------------------------------------------------

		/**
		 * @param {Object} credential what the provider re-checks: intent_id or token, and the method where the page
		 *                            offers several
		 */
		confirm: async function(credential) {

			module.hideError();
			module.setBusy(true);

			module.handleAnswer(await module.send(credential));

		},

		/**
		 * Posts to /confirm and gives its answer, null where none came (the charge may have gone through all the same).
		 * A provider's module that has steps of its own (Redsys: 3-D Secure) sends them here and hands the last answer to
		 * handleAnswer().
		 *
		 * @param {Object} credential
		 * @returns {Promise<Object|null>}
		 */
		send: async function(credential) {
			try {
				return await cbj.ajax({
					url: module.data.urlConfirm,
					method: 'POST',
					data: { output_mode: 'view_only', ...credential },
					dataType: 'json'
				});
			}
			catch (e) {
				return null;
			}
		},

		/**
		 * What /confirm said, shown: the order's page when paid, the bank for requires_action, the waiting card while
		 * pending, the reason otherwise; "we do not know yet" where no answer came.
		 *
		 * @param {Object|null} answer
		 */
		handleAnswer: function(answer) {

			if (answer?.status === 'paid') {
				module.leave(answer.redirect);
				return;
			}
			if (answer?.status === 'requires_action' && answer.redirect) {
				module.leave(answer.redirect);
				return;
			}
			if (answer?.status === 'pending') {
				module.poll();
				return;
			}
			// A new order at the provider, for another try
			if (answer?.payload) {
				module.data.payload = answer.payload;
			}
			if (answer?.status === 'failed' && answer.code === 'processing_error') {
				// Not the card's fault; Pay stays open, another method may do
				module.setBusy(false);
				module.showError(module.data.texts.notStartedTitle, module.data.texts.notStartedText);
				return;
			}
			if (['failed', 'cancelled'].includes(answer?.status) && !answer.error) {
				module.setBusy(false);
				module.showDeclined(answer.status === 'failed' ? answer.code : '');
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
		 * Shows the waiting card instead of the form and asks until the payment is decided, or for about 2 minutes - longer
		 * where the provider's config.waitSeconds says so.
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
			const times = Math.max(POLL_TIMES, Math.ceil((Number(module.data.config?.waitSeconds) || 0) * 1000 / POLL_EVERY_MS));
			for (let attempt = 0; attempt < times; attempt++) {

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
				if ((answer?.status === 'failed' && !answer.error) || answer?.status === 'cancelled') {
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

		/**
		 * The provider said no, and no field of the form says so: our words, in the box - why, where the provider's decline
		 * code has words of its own (texts.declineReasons: incorrect_cvc, expired_card, insufficient_funds, ...).
		 *
		 * @param {string} [code] the decline code of /confirm's answer
		 */
		showDeclined: function(code) {
			const reason = (code && module.data.texts.declineReasons?.[code]) || '';
			module.showError(module.data.texts.declinedTitle, reason || module.data.texts.declinedText);
		},

		/** The provider does not take this order: "Pay" closes, the way back to the checkout offers the other methods. */
		showRefused: function() {
			module.isReady = false;
			module.updateButton();
			cbj('.commerce2-pay-button').removeClass('is-waiting');
			module.showError(module.data.texts.declinedTitle, module.data.texts.refusedText);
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
