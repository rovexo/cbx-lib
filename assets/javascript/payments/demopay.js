/**
 * @module configbox/payments/demopay
 *
 * DemoPay's ONSITE presentment — the fake PSP's stand-in for a Stripe-Element-style form factor
 * (docs §3 F2), holding the same §11 contract a real one must: the fields render into the shop's
 * page, and confirmation resolves SERVER-SIDE — this module's submit is a plain form POST to
 * DemoPay's charge endpoint, which records the decision and redirects to the nonce-gated return.
 * A real PSP's module would mount iframes and confirm through its SDK; the shape of the contract
 * is identical, which is the point.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/payments/demopay
	 */
	const module = {

		/**
		 * §11: render the payment UI into `container` from `clientConfig`, resolve at the return.
		 *
		 * @param {HTMLElement} container
		 * @param {Object} clientConfig  {provider, paymentId, submitUrl, confirmUrl, clientToken}
		 * @param {Object} hooks         {returnUrl, onSettled, onFailed}
		 */
		mount: function(container, clientConfig, hooks) {

			if (!clientConfig || !clientConfig.submitUrl || !clientConfig.paymentId) {
				hooks.onFailed('DemoPay: incomplete client configuration.');
				return;
			}

			// A plain form post on purpose: the charge endpoint answers with the redirect to the
			// return URL, exactly like the hosted page's flow — one server path, two presentments.
			const form = cbj('<form>', { 'class': 'demopay-onsite', method: 'post', action: clientConfig.submitUrl });

			form.append(cbj('<input>', { type: 'hidden', name: 'payment_id', value: String(clientConfig.paymentId) }));
			form.append(cbj('<input>', { 'class': 'demopay-onsite-number', name: 'card_number', placeholder: 'Card number', autocomplete: 'off', required: 'required' }));
			form.append(cbj('<input>', { 'class': 'demopay-onsite-expiry', name: 'card_expiry', placeholder: 'MM / YY', autocomplete: 'off' }));
			form.append(cbj('<input>', { 'class': 'demopay-onsite-cvc', name: 'card_cvc', placeholder: 'CVC', autocomplete: 'off' }));
			form.append(cbj('<button>', { 'class': 'btn demopay-onsite-pay', type: 'submit', text: 'Pay now' }));

			cbj(container).empty();

			// F3, the wallet presentment: a one-touch button ABOVE the fields, like every real
			// wallet. Its "authorisation" is a separate form post carrying the wallet token — same
			// charge endpoint, same server-side decision, no fields touched.
			if (Array.isArray(clientConfig.wallets) && clientConfig.wallets.indexOf('demowallet') !== -1) {
				const walletForm = cbj('<form>', { 'class': 'demopay-wallet', method: 'post', action: clientConfig.submitUrl });
				walletForm.append(cbj('<input>', { type: 'hidden', name: 'payment_id', value: String(clientConfig.paymentId) }));
				walletForm.append(cbj('<input>', { type: 'hidden', name: 'card_number', value: 'demowallet' }));
				walletForm.append(cbj('<button>', { 'class': 'btn demopay-wallet-pay', type: 'submit', text: 'Demo Wallet — one-touch pay' }));
				cbj(container).append(walletForm);
			}

			cbj(container).append(form);

		}

	};

	return module;

});
