/**
 * @module configbox/payments/paypalfields
 *
 * PayPal on the Commerce payment page: PayPal's buttons (the login opens in PayPal's window, over the page) and PayPal's
 * card fields, each a frame of PayPal's in our form. Closing the window or the bank's check takes nothing: the customer is
 * still on the page and can pay again.
 *
 * The server made a PayPal order for each way to pay (data.payload.paypalOrderId, .cardOrderId). What the customer approved
 * goes to the page's confirm, where the server captures it; a declined one comes back with a new PayPal order.
 *
 * Before PayPal's script loads, `cbx:paypal-options` bubbles from the wallet's slot: a store's script can change
 * `detail.sdk` (the script's parameters), `detail.button` (style of the buttons) and `detail.card` (style of the fields).
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, stripeElements) {

	"use strict";

	const SDK_URL = 'https://www.paypal.com/sdk/js';
	// Its own name: another script of the site may have loaded PayPal, too
	const NAMESPACE = 'cbxPaypal';
	const FIELDS = { number: ['NumberField', 'cardNumberField'], expiry: ['ExpiryField', 'cardExpiryField'], cvv: ['CVVField', 'cardCvvField'] };

	/**
	 * @exports configbox/payments/paypalfields
	 */
	const module = {

		/** @type {Object} configbox/commerce2payment, with the page's data */
		page: null,

		/** @param {Object} page configbox/commerce2payment */
		init: async function(page) {

			module.page = page;
			const slot = document.querySelector('[data-paypal="wallet"]');
			const { config, payload } = page.data;
			if (!slot || !config?.clientId || !payload?.paypalOrderId) {
				page.showNotStarted();
				return;
			}

			const options = module.getOptions(slot);
			let sdk = null;
			try {
				sdk = await module.loadSdk(options.sdk);
			}
			catch (e) {
				// PayPal refuses its script for a language and country it does not know together
				const { locale, ...withoutLocale } = options.sdk;
				sdk = await module.loadSdk(withoutLocale).catch(() => null);
			}

			if (!sdk) {
				module.stopLoading(slot);
				page.showNotStarted();
				return;
			}

			const hasCards = module.mountCard(sdk, options.card);
			const hasWallet = await module.mountButtons(sdk, slot, options.button, hasCards);
			module.stopLoading(slot);
			if (!hasCards && !hasWallet) {
				page.showNotStarted();
			}

		},

		stopLoading: function(slot) {
			slot.classList.remove('is-loading');
			slot.removeAttribute('aria-busy');
		},

		getOptions: function(slot) {

			const { config, payload, locale } = module.page.data;
			const look = stripeElements.getAppearance(slot).variables;
			const options = {
				sdk: {
					'client-id': config.clientId,
					components: payload.cardOrderId ? 'buttons,card-fields' : 'buttons',
					currency: payload.currency,
					intent: 'capture',
					commit: 'true',
					locale: (locale || '').replace('-', '_')
				},
				button: { height: 50, color: 'gold', borderRadius: Math.min(parseInt(look.borderRadius, 10) || 0, 25) },
				card: {
					'input': {
						'font-size': look.fontSizeBase,
						'font-family': look.fontFamily,
						'color': look.colorText,
						'background': look.colorBackground,
						'padding': '13px 16px',
						'border': 'none',
						'box-shadow': 'none',
						'outline': 'none'
					},
					'.invalid': { 'color': look.colorDanger, 'box-shadow': 'none' }
				}
			};
			slot.dispatchEvent(new CustomEvent('cbx:paypal-options', { bubbles: true, detail: options }));
			return options;

		},

		/** @returns {Promise<Object>} PayPal's SDK */
		loadSdk: function(parameters) {
			return new Promise((resolve, reject) => {
				const script = document.createElement('script');
				script.src = SDK_URL + '?' + new URLSearchParams(parameters);
				script.dataset.namespace = NAMESPACE;
				script.onload = () => window[NAMESPACE] ? resolve(window[NAMESPACE]) : reject(new Error('PayPal'));
				script.onerror = () => {
					script.remove();
					reject(new Error('PayPal'));
				};
				document.head.appendChild(script);
			});
		},

		// --- The buttons ------------------------------------------------------------------------------------------

		/** @returns {Promise<boolean>} Whether there is a button */
		mountButtons: async function(sdk, slot, style, hasCards) {

			const { page } = module;
			const sources = [sdk.FUNDING.PAYPAL, sdk.FUNDING.PAYLATER];
			if (!hasCards && page.data.payload.cardOrderId) {
				sources.push(sdk.FUNDING.CARD); // cards are wanted, but this account has no fields for them: PayPal's own form
			}

			let count = 0;
			for (const source of sources) {

				const button = sdk.Buttons({
					fundingSource: source,
					style: source === sdk.FUNDING.CARD ? { ...style, color: 'black' } : style,
					onClick: page.hideError,
					createOrder: () => page.data.payload.paypalOrderId,
					onApprove: module.confirm,
					onCancel: () => page.setBusy(false),
					onError: module.showProblem
				});
				if (!button.isEligible()) {
					continue;
				}

				const place = document.createElement('div');
				place.className = 'commerce2-paypal-button';
				place.dataset.funding = source;
				slot.appendChild(place);
				try {
					await button.render(place);
					count++;
				}
				catch (e) {
					place.remove();
				}

			}
			return count > 0;

		},

		// --- The card -----------------------------------------------------------------------------------------------

		/** @returns {boolean} Whether the customer can pay by card here */
		mountCard: function(sdk, style) {

			const { page } = module;
			const form = cbj('.commerce2-paypal-card-form');
			if (form.length === 0 || !page.data.payload.cardOrderId || typeof sdk.CardFields !== 'function') {
				return false;
			}

			const card = sdk.CardFields({
				style: style,
				createOrder: () => page.data.payload.cardOrderId,
				onApprove: module.confirm,
				// The customer closed the bank's check
				onCancel: () => page.setBusy(false),
				onError: module.showProblem
			});
			if (!card.isEligible()) {
				return false;
			}

			form.removeAttr('hidden');
			const rendered = Object.keys(FIELDS).map((name) => {
				const place = form.find('[data-paypal="' + name + '"]');
				// PayPal's field tells a screen reader its own name; what shows is our label above it
				return card[FIELDS[name][0]]({
					placeholder: name === 'expiry' ? place.data('placeholder') || 'MM/YY' : ' ',
					inputEvents: {
						// These must return nothing: PayPal's script sends what they return to its frame. An element or a jQuery
						// object cannot be sent, and the messages waiting with it are lost, getState's too
						onFocus: () => { place.addClass('is-focused'); },
						onBlur: () => { place.removeClass('is-focused'); },
						// PayPal reports a change late, so only a right entry takes the message away
						onChange: (state) => {
							if (state?.fields?.[FIELDS[name][1]]?.isValid) {
								module.showFieldError(form, name, false);
							}
						}
					}
				}).render(place.get(0));
			});
			Promise.all(rendered).then(page.enablePayButton, page.showNotStarted);

			form.on('submit', async function(event) {

				event.preventDefault();
				if (page.isReady === false || page.isBusy) {
					return;
				}
				page.hideError();

				const state = await card.getState().catch(() => null);
				if (!state) {
					module.showProblem();
					return;
				}
				let isValid = true;
				Object.keys(FIELDS).forEach((name) => {
					const isWrong = state.fields[FIELDS[name][1]]?.isValid !== true;
					module.showFieldError(form, name, isWrong);
					isValid = isValid && !isWrong;
				});
				if (!isValid) {
					return;
				}

				page.setBusy(true);
				try {
					await card.submit({ billingAddress: module.getBillingAddress() });
				}
				catch (e) {
					module.showProblem();
				}

			});

			return true;

		},

		showFieldError: function(form, name, isWrong) {
			const field = form.find('[data-paypal-field="' + name + '"]');
			const text = field.find('.cb-error-text');
			field.toggleClass('is-invalid', isWrong);
			text.text(isWrong ? text.data('message') : '');
		},

		/** @returns {Object} the order's billing address as PayPal's script names it */
		getBillingAddress: function() {
			const address = module.page.data.billingDetails?.address || {};
			const named = {
				addressLine1: address.line1,
				addressLine2: address.line2,
				adminArea2: address.city,
				adminArea1: address.state,
				postalCode: address.postal_code,
				countryCode: address.country
			};
			return Object.fromEntries(Object.entries(named).filter(([, value]) => value));
		},

		/**
		 * Approved: the server captures it. Meanwhile the page's waiting card stands in for the buttons, so that nobody
		 * starts a second payment; they come back where it was declined.
		 *
		 * @param {{orderID: string}} approved What PayPal's script hands over
		 */
		confirm: async function(approved) {

			const { page } = module;
			const form = cbj('.commerce2-payment-form-card');
			const waiting = cbj('.commerce2-bridge-processing');
			form.attr('hidden', 'hidden');
			waiting.removeAttr('hidden').trigger('focus');

			await page.confirm({ token: approved.orderID });

			// A message on the page: the customer has to do something
			if (!page.isPolling && !cbj('.commerce2-bridge-error').is('[hidden]')) {
				waiting.attr('hidden', 'hidden');
				form.removeAttr('hidden');
				cbj('.commerce2-bridge-error').trigger('focus');
			}

		},

		/** PayPal could not take it, and nothing was approved: the customer tries again or chooses another way. */
		showProblem: function() {
			module.page.setBusy(false);
			module.page.showDeclined();
		}

	};

	return module;

});
