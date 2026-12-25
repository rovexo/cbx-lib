/**
 * @module configbox/payments/authorizenetaccept
 *
 * Authorize.net on the Commerce payment page (views/commerce2payment/tmpl/authorizenetcard.php), with Accept.js: the card
 * fields are the page's own (configbox/cardfields formats and checks them), and Pay hands them to Accept.js, which sends
 * them straight to Authorize.net and gives back a payment nonce. The card never reaches the shop's server: the nonce goes
 * to /confirm with the billing postcode, and the shop charges it. A decline says why on the page and the fields stay for
 * another try. Accept.js has no 3-D Secure.
 *
 * The fields are the page's, so they take the page's tokens and follow its light or dark scheme by themselves.
 *
 * Events, bubbling from [data-authorizenet-card]:
 *   - `cbx:authorizenet-card` before each Pay: `detail.secureData` is what Accept.dispatchData() gets - authData
 *     {clientKey, apiLoginID} and cardData {cardNumber, month, year, cardCode, zip}. A store's script may add e.g.
 *     cardData.fullName, or call `event.preventDefault()` to stop the payment (its own check said no).
 *   - `cbx:authorizenet-nonce` after Accept.js answered: `detail.response` is Accept.js's answer (opaqueData or messages).
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/cardfields'], function(cbj, cardFields) {

	"use strict";

	/** Accept.js's error codes that name a field of ours */
	const FIELD_ERRORS = {
		E_WC_05: 'number',
		E_WC_06: 'exp',
		E_WC_07: 'exp',
		E_WC_08: 'exp',
		E_WC_15: 'cvc',
		E_WC_16: 'zip'
	};

	/**
	 * @exports configbox/payments/authorizenetaccept
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			const form = cbj('.commerce2-card-form');

			form.on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});

			const payload = page.data.payload || {};
			if (!payload.sdk || !payload.apiLoginId || !payload.clientKey || document.querySelector('[data-authorizenet-card]') === null) {
				page.showNotStarted();
				return;
			}

			cardFields.init(form);

			module.loadAccept(payload.sdk, function() {
				if (typeof window.Accept?.dispatchData !== 'function') {
					page.showNotStarted();
					return;
				}
				page.enablePayButton();
			}, page.showNotStarted);

		},

		/**
		 * Loads Accept.js by a plain script element. Accept.js refuses to work (E_WC_01, "Library is not coming from Accept
		 * CDN") unless a script element's src is exactly its CDN address - RequireJS would add the page's cache buster to it.
		 *
		 * @param {string} src Accept.js's address, sandbox or production
		 * @param {Function} done
		 * @param {Function} failed
		 */
		loadAccept: function(src, done, failed) {
			if (typeof window.Accept?.dispatchData === 'function') {
				done();
				return;
			}
			let script = document.querySelector('script[src="' + src + '"]');
			if (script === null) {
				script = document.createElement('script');
				script.src = src;
				script.charset = 'utf-8';
				document.head.appendChild(script);
			}
			script.addEventListener('load', done);
			script.addEventListener('error', failed);
		},

		/** @returns {jQuery} the card's panel */
		getRoot: function() {
			return cbj('[data-authorizenet-card]');
		},

		/** @returns {Object} what Accept.dispatchData() gets, read from the fields */
		getSecureData: function() {
			const root = module.getRoot();
			const value = (kind) => String(root.find('[data-card="' + kind + '"]').val() || '').trim();
			const expiry = cardFields.digits(value('exp'));
			const payload = module.page.data.payload;
			return {
				authData: { clientKey: payload.clientKey, apiLoginID: payload.apiLoginId },
				cardData: {
					cardNumber: cardFields.digits(value('number')),
					month: expiry.slice(0, 2),
					year: '20' + expiry.slice(2, 4),
					cardCode: cardFields.digits(value('cvc')),
					zip: value('zip')
				}
			};
		},

		/**
		 * @param {Object} secureData
		 * @returns {Promise<Object>} Accept.js's answer
		 */
		dispatch: function(secureData) {
			return new Promise(function(resolve) {
				try {
					window.Accept.dispatchData(secureData, resolve);
				}
				catch (e) {
					resolve({ messages: { resultCode: 'Error', message: [{ code: 'E_WC_14', text: String(e) }] } });
				}
			});
		},

		pay: async function() {

			const page = module.page;
			const form = cbj('.commerce2-card-form');
			if (page.isReady === false || page.isBusy || cardFields.validate(form) === false) {
				return;
			}

			const root = module.getRoot().get(0);
			const secureData = module.getSecureData();
			const before = new CustomEvent('cbx:authorizenet-card', { bubbles: true, cancelable: true, detail: { secureData: secureData } });
			if (root.dispatchEvent(before) === false) {
				return;
			}

			page.hideError();
			page.setBusy(true);

			const response = await module.dispatch(secureData);
			root.dispatchEvent(new CustomEvent('cbx:authorizenet-nonce', { bubbles: true, detail: { response: response } }));

			if (response?.messages?.resultCode !== 'Ok' || !response.opaqueData?.dataValue) {
				page.setBusy(false);
				module.showEntryError(response?.messages?.message || []);
				return;
			}

			const answer = await page.send({
				token: response.opaqueData.dataValue,
				data: JSON.stringify({ zip: secureData.cardData.zip })
			});
			page.handleAnswer(answer);

		},

		/**
		 * Accept.js refused the card's data: the field it names says what is wrong; anything else is the store's set-up
		 * (wrong keys, the other environment), not the customer's.
		 *
		 * @param {Array<{code: string, text: string}>} messages
		 */
		showEntryError: function(messages) {
			const root = module.getRoot();
			let named = false;
			messages.forEach(function(message) {
				const kind = FIELD_ERRORS[message.code];
				const input = kind ? root.find('[data-card="' + kind + '"]').get(0) : null;
				if (input) {
					cardFields.setMessage(input, input.dataset.messageInvalid || message.text);
					if (named === false) {
						input.focus();
					}
					named = true;
				}
			});
			if (named === false) {
				module.page.showError(module.page.data.texts.notStartedTitle, module.page.data.texts.notStartedText);
			}
		}

	};

	return module;

});
