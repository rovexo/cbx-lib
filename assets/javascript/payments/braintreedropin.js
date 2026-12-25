/**
 * @module configbox/payments/braintreedropin
 *
 * Braintree on the Commerce payment page (views/commerce2payment/tmpl/braintree.php): Braintree's Drop-in, mounted with the
 * attempt's client token. The card's fields are Braintree's, each in a frame of its own, so the card's data never reaches
 * the shop. Pay asks the Drop-in for a nonce with 3-D Secure - the bank's check opens over the page where the bank wants
 * it - and sends the nonce to the page's /confirm, where the shop charges it. A bank that could not confirm the buyer
 * (liability not shifted) gets no charge at all. After a decline the card is cleared for another try.
 *
 * The fields take their colours from the page's tokens and are made anew when the page turns light or dark.
 *
 * Events, bubbling from [data-braintree-dropin]:
 *   - `cbx:braintree-options` before the Drop-in is made: a store's script changes `detail.options` (Braintree's
 *     dropin.create() options: card, paypal, googlePay, ...).
 *   - `cbx:braintree-request` before each Pay: `detail.options` are requestPaymentMethod()'s (threeDSecure: amount, email,
 *     billingAddress, additionalInformation).
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, elements) {

	"use strict";

	/**
	 * @exports configbox/payments/braintreedropin
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {Object} Braintree's dropin */
		sdk: null,
		/** @type {Object|null} the mounted Drop-in */
		dropin: null,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;

			cbj('.commerce2-card-form').on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});

			if (!page.data.payload?.clientToken || document.querySelector('[data-braintree-dropin]') === null) {
				page.showNotStarted();
				return;
			}

			// Not an async function: RequireJS does not take one for a function and never calls it
			window.cbrequire([page.data.config.sdk], function(sdk) {

				module.sdk = sdk;
				module.mount().then(function() {

					let drawn = JSON.stringify(module.getStyles());
					elements.followColorScheme(function() {
						const styles = JSON.stringify(module.getStyles());
						if (styles !== drawn && module.page.isBusy === false) {
							drawn = styles;
							module.mount().catch(module.page.showNotStarted);
						}
					});
					page.enablePayButton();

				}, page.showNotStarted);

			}, page.showNotStarted);

		},

		/** Makes the Drop-in, anew where there is one. */
		mount: async function() {

			if (module.dropin) {
				const old = module.dropin;
				module.dropin = null;
				await old.teardown().catch(() => null);
			}

			const container = document.querySelector('[data-braintree-dropin]');
			const detail = {
				options: {
					authorization: module.page.data.payload.clientToken,
					container: container,
					locale: module.page.data.config.locale,
					threeDSecure: true,
					vaultManager: false,
					card: {
						cardholderName: { required: false },
						overrides: { styles: module.getStyles() }
					}
				}
			};
			container.dispatchEvent(new CustomEvent('cbx:braintree-options', { bubbles: true, detail: detail }));

			module.dropin = await module.sdk.create(detail.options);

		},

		/** @returns {Object} the card fields' look as Braintree's hosted fields take it */
		getStyles: function() {

			const container = document.querySelector('[data-braintree-dropin]');
			const probe = document.createElement('span');
			probe.hidden = true;
			container.parentNode.appendChild(probe);
			const colour = function(token) {
				probe.style.color = 'var(' + token + ')';
				return elements.getPlainColour(getComputedStyle(probe).color);
			};
			const styles = {
				input: { color: colour('--cb-text'), 'font-size': '16px' },
				'::placeholder': { color: colour('--cb-text-muted') },
				':focus': { color: colour('--cb-text') },
				'.invalid': { color: colour('--cb-danger') }
			};
			probe.remove();
			return styles;

		},

		/** @returns {Object} requestPaymentMethod()'s options: 3-D Secure with the amount and what the bank may know of the buyer */
		getRequest: function() {
			const payload = module.page.data.payload;
			const threeDSecure = { amount: payload.amount, ...(payload.threeDSecure || {}) };
			const detail = { options: { threeDSecure: threeDSecure } };
			document.querySelector('[data-braintree-dropin]').dispatchEvent(new CustomEvent('cbx:braintree-request', { bubbles: true, detail: detail }));
			return detail.options;
		},

		pay: async function() {

			const page = module.page;
			if (page.isReady === false || page.isBusy || !module.dropin) {
				return;
			}

			page.hideError();
			page.setBusy(true);

			let method = null;
			try {
				method = await module.dropin.requestPaymentMethod(module.getRequest());
			}
			catch (e) {
				// An entry missing or wrong, or the bank's check closed: Braintree says it at its fields
				page.setBusy(false);
				return;
			}

			// The bank could have confirmed the buyer and did not: no charge
			if (method.liabilityShiftPossible && !method.liabilityShifted) {
				module.dropin.clearSelectedPaymentMethod();
				page.setBusy(false);
				page.showDeclined();
				return;
			}

			const answer = await page.send({ nonce: method.nonce });
			if (['failed', 'cancelled'].includes(answer?.status)) {
				// A nonce is good once: the card is entered again
				module.dropin.clearSelectedPaymentMethod();
			}
			page.handleAnswer(answer);

		}

	};

	return module;

});
