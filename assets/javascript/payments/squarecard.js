/**
 * @module configbox/payments/squarecard
 *
 * Square on the Commerce payment page (views/commerce2payment/tmpl/square.php): Square's card form from its Web Payments
 * SDK, attached with the attempt's application id and location. The card's fields are Square's, in a frame of its own, so
 * the card's data never reaches the shop. Pay tokenizes the card with the verification details - amount, currency and
 * what the bank may know of the buyer - so that Square runs the bank's check (3-D Secure) over the page where it is
 * wanted, and sends the token to the page's /confirm, where the shop charges it. After a decline the card form stays, for
 * another try.
 *
 * The form takes its colours from the page's tokens and is made anew when the page turns light or dark.
 *
 * Events, bubbling from [data-square-card]:
 *   - `cbx:square-options` before the card form is made: a store's script changes `detail.options` (Square's
 *     payments.card() options: style, postalCode, ...).
 *   - `cbx:square-verification` before each Pay: `detail.details` are tokenize()'s verification details (amount,
 *     currencyCode, intent, billingContact, customerInitiated, sellerKeyedIn).
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, elements) {

	"use strict";

	/**
	 * @exports configbox/payments/squarecard
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {Object|null} Square.payments() */
		payments: null,
		/** @type {Object|null} the attached card form */
		card: null,
		/** @type {Promise} the last making of the form: a new one waits for it */
		drawing: Promise.resolve(),
		/** @type {number} how often the form was made; [data-square-card] carries it in data-square-drawn when it stands */
		drawn: 0,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;

			cbj('.commerce2-card-form').on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});

			const payload = page.data.payload;
			if (!payload?.applicationId || !payload.locationId || !payload.sdk || document.querySelector('[data-square-card]') === null) {
				page.showNotStarted();
				return;
			}

			// Square's script is no module: it sets window.Square. Not an async function: RequireJS does not take one.
			window.cbrequire([payload.sdk], function() {

				if (typeof window.Square?.payments !== 'function') {
					page.showNotStarted();
					return;
				}

				module.start().then(function() {

					let shown = JSON.stringify(module.getStyle());
					elements.followColorScheme(function() {
						const style = JSON.stringify(module.getStyle());
						if (style !== shown && module.page.isBusy === false) {
							shown = style;
							module.attach().catch(module.page.showNotStarted);
						}
					});
					page.enablePayButton();

				}, page.showNotStarted);

			}, page.showNotStarted);

		},

		start: async function() {
			const payload = module.page.data.payload;
			module.payments = window.Square.payments(payload.applicationId, payload.locationId);
			if (module.page.data.config?.locale && typeof module.payments.setLocale === 'function') {
				await module.payments.setLocale(module.page.data.config.locale).catch(() => null);
			}
			await module.attach();
		},

		/** Makes the card form, anew where there is one; one after the other when the page changes its colours quickly. */
		attach: function() {
			const next = module.drawing.catch(() => null).then(module.draw);
			module.drawing = next;
			return next;
		},

		draw: async function() {

			const container = document.querySelector('[data-square-card]');
			container.removeAttribute('data-square-drawn');

			if (module.card) {
				const old = module.card;
				module.card = null;
				await old.destroy().catch(() => null);
			}

			const detail = { options: { style: module.getStyle() } };
			const postalCode = module.page.data.payload.billingContact?.postalCode;
			if (postalCode) {
				detail.options.postalCode = postalCode;
			}
			container.dispatchEvent(new CustomEvent('cbx:square-options', { bubbles: true, detail: detail }));

			const card = await module.payments.card(detail.options);
			await card.attach(container);
			module.card = card;
			module.drawn++;
			container.setAttribute('data-square-drawn', String(module.drawn));

		},

		/** @returns {Object} the card form's look as Square's card() takes it */
		getStyle: function() {

			const container = document.querySelector('[data-square-card]');
			const probe = document.createElement('span');
			probe.hidden = true;
			container.parentNode.appendChild(probe);
			const colour = function(token) {
				probe.style.color = 'var(' + token + ')';
				return elements.getPlainColour(getComputedStyle(probe).color);
			};
			const style = {
				input: { color: colour('--cb-text'), backgroundColor: colour('--cb-surface'), fontSize: '16px' },
				'input::placeholder': { color: colour('--cb-text-muted') },
				'.input-container': { borderColor: colour('--cb-field-border') },
				'.input-container.is-focus': { borderColor: colour('--cb-field-focus-border') },
				'.input-container.is-error': { borderColor: colour('--cb-danger') },
				'.message-text': { color: colour('--cb-text-muted') },
				'.message-icon': { color: colour('--cb-text-muted') },
				'.message-text.is-error': { color: colour('--cb-danger') },
				'.message-icon.is-error': { color: colour('--cb-danger') }
			};
			probe.remove();
			return style;

		},

		/** @returns {Object} tokenize()'s verification details: the bank's check with the amount and what the bank may know of the buyer */
		getVerification: function() {
			const payload = module.page.data.payload;
			const detail = {
				details: {
					amount: String(payload.amount),
					currencyCode: payload.currency,
					intent: 'CHARGE',
					billingContact: payload.billingContact || {},
					customerInitiated: true,
					sellerKeyedIn: false
				}
			};
			document.querySelector('[data-square-card]').dispatchEvent(new CustomEvent('cbx:square-verification', { bubbles: true, detail: detail }));
			return detail.details;
		},

		pay: async function() {

			const page = module.page;
			if (page.isReady === false || page.isBusy || !module.card) {
				return;
			}

			page.hideError();
			page.setBusy(true);

			let result = null;
			try {
				result = await module.card.tokenize(module.getVerification());
			}
			catch (e) {
				result = null;
			}

			if (result?.status !== 'OK' || !result.token) {
				page.setBusy(false);
				// A field missing or wrong: Square says it at its fields. The bank's check failed or was closed: no charge.
				const isEntry = (result?.errors || []).some((error) => error.type === 'VALIDATION_ERROR');
				if (!isEntry) {
					page.showDeclined();
				}
				return;
			}

			page.handleAnswer(await page.send({ token: result.token }));

		}

	};

	return module;

});
