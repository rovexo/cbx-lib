/**
 * @module configbox/payments/authorizenethosted
 *
 * Authorize.net on the Commerce payment page (views/commerce2payment/tmpl/authorizenet.php): the customer pays on
 * Authorize.net's payment form (Accept Hosted), which takes its form token by POST only. The page posts the attempt's token
 * there at once - once per token, so that the browser's Back button leads to this page and not to Authorize.net again.
 * Pay then asks the server for a new token (/confirm) and posts that one; a token is good for 15 minutes only.
 *
 * Event, bubbling from [data-authorizenet-form]:
 *   - `cbx:authorizenet-form` before the form is sent: `detail.action` is Authorize.net's address, `detail.fields` the
 *     posted fields ({token}). A store's script may add a `target` to `detail` (e.g. a frame of its own) or call
 *     `event.preventDefault()` to send the form itself.
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/** A token older than this is not posted any more (Authorize.net's limit is 15 minutes) */
	const TOKEN_SECONDS = 13 * 60;

	/**
	 * @exports configbox/payments/authorizenethosted
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			const root = document.querySelector('[data-authorizenet-form]');

			cbj('.commerce2-card-form').on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});

			if (!root) {
				page.showNotStarted();
				return;
			}

			// Back from Authorize.net with the browser's button: the page as it was left, with Pay at work
			window.addEventListener('pageshow', function(event) {
				if (event.persisted) {
					page.enablePayButton();
					page.setBusy(false);
				}
			});

			const payload = page.data.payload || {};
			if (module.isFresh(payload) && !module.wasSent(payload.fields.token)) {
				page.setBusy(true);
				module.send(payload);
				return;
			}

			page.enablePayButton();

		},

		/** Pay: a new token from the server, then Authorize.net's form. */
		pay: async function() {

			const page = module.page;
			if (page.isReady === false || page.isBusy) {
				return;
			}
			page.hideError();
			page.setBusy(true);

			const answer = await page.send({ method: 'page' });
			if (answer?.payload?.step === 'redirect' && answer.status === 'pending') {
				page.data.payload = answer.payload;
				module.send(answer.payload);
				return;
			}
			page.handleAnswer(answer);

		},

		/**
		 * @param {Object} payload {action, fields: {token}, issuedAt}
		 * @returns {boolean} The token can still be posted
		 */
		isFresh: function(payload) {
			return Boolean(payload?.action && payload.fields?.token) && (Date.now() / 1000 - Number(payload.issuedAt || 0)) < TOKEN_SECONDS;
		},

		/**
		 * @param {string} token
		 * @returns {boolean} This browser sent the token to Authorize.net already
		 */
		wasSent: function(token) {
			try {
				return window.sessionStorage.getItem('cbx-anet-sent') === token.slice(0, 40);
			}
			catch (e) {
				return false;
			}
		},

		/**
		 * Posts the token to Authorize.net's form.
		 *
		 * @param {Object} payload {action, fields}
		 */
		send: function(payload) {

			const root = document.querySelector('[data-authorizenet-form]');
			const detail = { action: payload.action, fields: { ...payload.fields }, target: '_self' };
			const event = new CustomEvent('cbx:authorizenet-form', { bubbles: true, cancelable: true, detail: detail });
			if (root.dispatchEvent(event) === false) {
				return;
			}

			try {
				window.sessionStorage.setItem('cbx-anet-sent', String(payload.fields.token).slice(0, 40));
			}
			catch (e) {
				// Without storage the page posts again after Back; Authorize.net shows the same form
			}

			const form = document.createElement('form');
			form.method = 'POST';
			form.action = detail.action;
			form.target = detail.target;
			form.hidden = true;
			Object.keys(detail.fields).forEach(function(name) {
				const input = document.createElement('input');
				input.type = 'hidden';
				input.name = name;
				input.value = detail.fields[name];
				form.appendChild(input);
			});
			root.appendChild(form);
			form.submit();

		}

	};

	return module;

});
