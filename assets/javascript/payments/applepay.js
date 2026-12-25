/**
 * @module configbox/payments/applepay
 *
 * Apple Pay on the Commerce payment page (views/commerce2payment/tmpl/applepay.php): Apple's button, drawn by Stripe's
 * Express Checkout Element with every other wallet off. The customer confirms in Apple's sheet, Stripe charges the card,
 * and the PaymentIntent's id goes to the page's confirm() for the server to ask Stripe itself.
 *
 * `cbx:applepay-options` bubbles from the button's place before it is made, and again when the page turns light or dark: a
 * store's script changes `detail.elements` (options of Stripe's elements(), first time only) and `detail.button` (of the
 * Express Checkout Element). See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, stripeElements) {

	"use strict";

	/** Stripe says neither yes nor no: a blocked script or a lost connection. Then the page says so. */
	const READY_WITHIN_MS = 15000;

	/**
	 * @exports configbox/payments/applepay
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {Object} Stripe(publishableKey) */
		stripe: null,
		/** @type {Object} Stripe's elements() */
		elements: null,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			const slot = document.querySelector('[data-applepay-button]');
			const publicKey = page.data.config?.publishableKey;
			const clientSecret = page.data.payload?.clientSecret;

			// The amount is Apple's button to pay, Enter in the form is not
			cbj('.commerce2-card-form').on('submit', (event) => event.preventDefault());

			if (!slot || typeof window.Stripe !== 'function' || !publicKey || !clientSecret) {
				module.setState('unavailable');
				return;
			}

			const options = module.getOptions(slot, {
				clientSecret: clientSecret,
				locale: stripeElements.getLocale(page.data.locale),
				appearance: { variables: { borderRadius: getComputedStyle(slot).getPropertyValue('--cb-radius-control').trim() || '14px' } }
			});

			module.stripe = window.Stripe(publicKey);
			module.elements = module.stripe.elements(options.elements);

			const button = module.elements.create('expressCheckout', options.button);
			const timer = window.setTimeout(() => module.setState('unavailable'), READY_WITHIN_MS);

			button.on('ready', (event) => {
				window.clearTimeout(timer);
				module.setState(event.availablePaymentMethods?.applePay ? 'ready' : 'unavailable');
			});
			button.on('loaderror', () => {
				window.clearTimeout(timer);
				module.setState('unavailable');
			});
			button.on('click', (event) => {
				page.hideError();
				event.resolve();
			});
			button.on('confirm', module.pay);
			button.mount(slot);

			let drawn = JSON.stringify(options.button);
			stripeElements.followColorScheme(() => {
				const changed = module.getOptions(slot, {}).button;
				if (JSON.stringify(changed) !== drawn) {
					drawn = JSON.stringify(changed);
					button.update({ buttonTheme: changed.buttonTheme });
				}
			});

		},

		/**
		 * @param {HTMLElement} slot
		 * @param {Object} elementsOptions
		 * @returns {{elements: Object, button: Object}} after the store's scripts had their say
		 */
		getOptions: function(slot, elementsOptions) {
			const options = {
				elements: elementsOptions,
				button: {
					buttonHeight: 55,
					buttonTheme: { applePay: module.isDark(slot) ? 'white' : 'black' },
					buttonType: { applePay: 'buy' },
					// "always": also where no card is in the Wallet yet, and in desktop browsers other than Safari
					paymentMethods: { applePay: 'always', googlePay: 'never', link: 'never', paypal: 'never', amazonPay: 'never', klarna: 'never' }
				}
			};
			slot.dispatchEvent(new CustomEvent('cbx:applepay-options', { bubbles: true, detail: options }));
			return options;
		},

		/** @returns {boolean} whether the card the button stands on is dark */
		isDark: function(slot) {
			const probe = document.createElement('span');
			probe.hidden = true;
			probe.style.color = 'var(--cb-surface)';
			slot.parentNode.appendChild(probe);
			const colour = stripeElements.getPlainColour(getComputedStyle(probe).color);
			probe.remove();
			const [red, green, blue] = [1, 3, 5].map((at) => parseInt(colour.slice(at, at + 2), 16));
			return (red * 299 + green * 587 + blue * 114) / 1000 < 128;
		},

		/**
		 * The customer confirmed in Apple's sheet.
		 *
		 * @param {Object} event of the Express Checkout Element
		 */
		pay: async function(event) {

			const page = module.page;
			const payload = page.data.payload;
			module.setState('busy');

			let result = {};
			try {
				result = await module.elements.submit();
				if (!result.error) {
					result = await module.stripe.confirmPayment({
						elements: module.elements,
						clientSecret: payload.clientSecret,
						redirect: 'if_required',
						confirmParams: { return_url: new URL(page.data.returnUrl, document.baseURI).href }
					});
				}
			}
			catch (e) {
				// No answer is not a "no": the server asks Stripe
			}

			if (result.error) {
				event.paymentFailed?.({ reason: 'fail' });
			}
			if (['card_error', 'validation_error'].includes(result.error?.type)) {
				module.setState('ready');
				page.showDeclined();
				return;
			}

			await page.confirm({ intent_id: result.paymentIntent?.id || result.error?.payment_intent?.id || payload.intentId });
			// Paid leaves the page. Pending hides the form while it asks, and shows it again for another try after a "no"
			if (page.isBusy === false || page.isPolling) {
				module.setState('ready');
			}

		},

		/**
		 * @param {string} state loading | ready | busy | unavailable
		 */
		setState: function(state) {
			const box = cbj('.commerce2-applepay').attr('data-state', state);
			// Written when it happens, so that a screen reader says it
			const busy = box.find('.commerce2-applepay-busy');
			busy.text(state === 'busy' ? busy.data('label') : '');
		}

	};

	return module;

});
