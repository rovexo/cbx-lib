/**
 * @module configbox/payments/applepaysession
 *
 * Apple's button and sheet through Apple's own script (Apple Pay JS), for a processor that takes Apple's payment token:
 * Mollie. Used by the payment method Apple Pay (init) and by Mollie's choice of methods (mount). The server has the
 * session that opens the sheet from the processor, and charges the token (page.send()).
 *
 * `cbx:applepay-options` bubbles from the button's place before the button is made, and again when the page turns light or
 * dark: a store's script changes `detail.request` (Apple's ApplePayPaymentRequest; the amount charged is the server's) and
 * `detail.button` ({style, type, locale} of <apple-pay-button>). See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/applepay', 'configbox/payments/stripeelements'], function(cbj, applepay, stripeElements) {

	"use strict";

	const SDK_URL = 'https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js';
	const METHOD = 'applepay';

	/**
	 * @exports configbox/payments/applepaysession
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {
			cbj('.commerce2-card-form').on('submit', (event) => event.preventDefault());
			module.mount(page);
		},

		/**
		 * @param {Object} page configbox/commerce2payment
		 * @returns {Promise<boolean>} whether Apple Pay can be used in this browser
		 */
		mount: async function(page) {

			module.page = page;
			const slot = document.querySelector('[data-applepay-button]');

			let isAvailable = false;
			try {
				await module.loadSdk();
				isAvailable = window.ApplePaySession.canMakePayments();
			}
			catch (e) {
				// No script, or a page Apple does not take (no HTTPS): not available
			}
			if (!slot || !isAvailable || !page.data.payload?.applepay) {
				applepay.setState('unavailable');
				return false;
			}

			const button = document.createElement('apple-pay-button');
			const draw = () => {
				const options = module.getOptions(slot).button;
				button.setAttribute('buttonstyle', options.style);
				button.setAttribute('type', options.type);
				button.setAttribute('locale', options.locale);
			};
			draw();
			button.addEventListener('click', () => module.open(slot));
			slot.replaceChildren(button);
			stripeElements.followColorScheme(draw);

			applepay.setState('ready');
			return true;

		},

		/** Apple's script: the button in every browser, and the sheet (as a code to scan) outside Safari. */
		loadSdk: function() {
			return new Promise((resolve, reject) => {
				const script = document.createElement('script');
				script.src = SDK_URL;
				script.crossOrigin = 'anonymous';
				script.onload = resolve;
				script.onerror = reject;
				document.head.appendChild(script);
			});
		},

		/**
		 * @param {HTMLElement} slot
		 * @returns {{request: Object, button: Object}} after the store's scripts had their say
		 */
		getOptions: function(slot) {
			const options = {
				request: JSON.parse(JSON.stringify(module.page.data.payload.applepay)),
				button: { style: applepay.isDark(slot) ? 'white' : 'black', type: 'buy', locale: module.page.data.locale }
			};
			slot.dispatchEvent(new CustomEvent('cbx:applepay-options', { bubbles: true, detail: options }));
			return options;
		},

		/**
		 * Opens Apple's sheet. Apple wants it in the click itself, so nothing is waited for before begin().
		 *
		 * @param {HTMLElement} slot
		 */
		open: function(slot) {

			const page = module.page;
			if (page.isBusy) {
				return;
			}
			page.hideError();

			let session;
			try {
				const ApplePaySession = window.ApplePaySession;
				session = new ApplePaySession(ApplePaySession.supportsVersion(4) ? 4 : 3, module.getOptions(slot).request);
			}
			catch (e) {
				page.showError(page.data.texts.notStartedTitle, page.data.texts.notStartedText);
				return;
			}

			session.onvalidatemerchant = async (event) => {
				const answer = await page.send({ method: METHOD, data: JSON.stringify({ step: 'session', validationUrl: event.validationURL }) });
				if (answer?.payload?.session) {
					session.completeMerchantValidation(answer.payload.session);
					return;
				}
				// Paid in another window meanwhile
				if (answer?.status === 'paid') {
					page.leave(answer.redirect);
					return;
				}
				session.abort();
				page.showError(page.data.texts.notStartedTitle, page.data.texts.notStartedText);
			};

			session.onpaymentauthorized = async (event) => {

				applepay.setState('busy');
				page.setBusy(true);
				const answer = await page.send({ method: METHOD, token: JSON.stringify(event.payment.token) });

				const isTaken = ['paid', 'pending', 'requires_action'].includes(answer?.status);
				session.completePayment({ status: isTaken ? window.ApplePaySession.STATUS_SUCCESS : window.ApplePaySession.STATUS_FAILURE });

				page.handleAnswer(answer);
				if (page.isBusy === false || page.isPolling) {
					applepay.setState('ready');
				}

			};

			session.begin();

		}

	};

	return module;

});
