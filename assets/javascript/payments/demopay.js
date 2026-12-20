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
define(['cbj', 'configbox/cardfields'], function(cbj, cardFields) {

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
		 * @param {Object} hooks         {returnUrl, texts, onSettled, onFailed}
		 */
		mount: function(container, clientConfig, hooks) {

			if (!clientConfig || !clientConfig.submitUrl || !clientConfig.paymentId) {
				hooks.onFailed('DemoPay: incomplete client configuration.');
				return;
			}

			const texts = hooks.texts;

			// A plain form post on purpose: the charge endpoint answers with the redirect to the
			// return URL, exactly like the hosted page's flow — one server path, two presentments.
			const form = module.getForm('demopay-onsite', clientConfig);

			form.append(cbj('<div>', { 'class': 'cb-card-fields' }).append(
				module.getField('number', texts.number, { name: 'card_number', required: 'required', 'data-message-invalid': texts.numberInvalid }),
				module.getField('expiry', texts.expiry, { name: 'card_expiry', placeholder: texts.expiryHint, 'data-card': 'exp', 'data-message-invalid': texts.expiryInvalid, 'data-message-past': texts.expiryPast }),
				module.getField('cvc', texts.cvc, { name: 'card_cvc', 'data-message-invalid': texts.cvcInvalid })
			));
			form.append(module.getButton('demopay-onsite-pay cb-btn-primary', texts.pay, texts.paying));

			cardFields.init(form);
			form.on('submit', function(event) {
				const button = form.find('.demopay-onsite-pay');
				if (button.hasClass('is-busy') || cardFields.validate(form) === false) {
					event.preventDefault();
					return;
				}
				button.addClass('is-busy');
			});

			cbj(container).empty();

			// F3, the wallet presentment: a one-touch button ABOVE the fields, like every real
			// wallet. Its "authorisation" is a separate form post carrying the wallet token — same
			// charge endpoint, same server-side decision, no fields touched.
			if (Array.isArray(clientConfig.wallets) && clientConfig.wallets.includes('demowallet')) {
				const walletForm = module.getForm('demopay-wallet', clientConfig);
				walletForm.append(cbj('<input>', { type: 'hidden', name: 'card_number', value: 'demowallet' }));
				walletForm.append(module.getButton('demopay-wallet-pay cb-btn-outline', 'Demo Wallet', texts.paying));
				walletForm.on('submit', () => { walletForm.find('.demopay-wallet-pay').addClass('is-busy'); });
				cbj(container).append(walletForm);
			}

			cbj(container).append(form);

		},

		getForm: function(cssClass, clientConfig) {
			return cbj('<form>', { 'class': cssClass + ' cb-payment-form', method: 'post', action: clientConfig.submitUrl, novalidate: 'novalidate' })
				.append(cbj('<input>', { type: 'hidden', name: 'payment_id', value: String(clientConfig.paymentId) }));
		},

		/**
		 * @param {string} name number, expiry or cvc
		 * @param {string} label
		 * @param {Object} attributes of the input, over the defaults
		 * @returns {jQuery}
		 */
		getField: function(name, label, attributes) {
			const id = 'demopay-' + name;
			return cbj('<div>', { 'class': 'cb-card-field' + (name === 'number' ? '' : ' cb-card-field-half') }).append(
				cbj('<div>', { 'class': 'cb-float' }).append(
					cbj('<label>', { 'class': 'cb-label', 'for': id, text: label }),
					cbj('<input>', {
						'class': 'cb-field demopay-onsite-' + name, type: 'text', id: id, inputmode: 'numeric', autocomplete: 'off',
						placeholder: ' ', 'data-card': name, 'aria-describedby': id + '-error', ...attributes
					})
				),
				cbj('<p>', { 'class': 'cb-error-text', id: id + '-error' })
			);
		},

		getButton: function(cssClass, label, busyLabel) {
			return cbj('<button>', { 'class': 'cb-btn cb-btn-lg cb-btn-block ' + cssClass, type: 'submit' }).append(
				cbj('<span>', { 'class': 'cb-btn-label-idle', text: label }),
				cbj('<span>', { 'class': 'cb-btn-label-busy', 'data-label': busyLabel })
			);
		}

	};

	return module;

});
