/**
 * @module configbox/payments/stripe
 *
 * Stripe's ONSITE presentment — the real form factor F2 (docs §3): the Payment Element renders
 * Stripe's OWN iframes into our page (the PAN never exists in our DOM — SAQ A by construction),
 * and confirmation goes through stripe.confirmPayment, whose redirect lands on the nonce-gated
 * return URL where verifyReturn retrieves the PaymentIntent server-side. Per §11: the SDK loads
 * from Stripe, on demand, only when this module mounts.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, stripeElements) {

	"use strict";

	/**
	 * @exports configbox/payments/stripe
	 */
	const module = {

		/**
		 * §11 mount.
		 *
		 * @param {HTMLElement} container
		 * @param {Object} clientConfig  {provider, clientSecret, publishableKey, returnUrl}
		 * @param {Object} hooks         {returnUrl, texts, billingDetails, onSettled, onFailed}
		 */
		mount: function(container, clientConfig, hooks) {

			const texts = hooks.texts;

			if (!clientConfig || !clientConfig.clientSecret || !clientConfig.publishableKey) {
				hooks.onFailed(texts.notStarted);
				return;
			}

			module.loadSdk(function(loaded) {

				if (!loaded) {
					hooks.onFailed(texts.notStarted);
					return;
				}

				const slot = cbj('<div>', { 'class': 'stripe-element-slot cb-payment-provider-fields' });
				// Opens once Stripe's fields are there
				const button = cbj('<button>', { 'class': 'cb-btn cb-btn-primary cb-btn-lg cb-btn-block stripe-element-pay is-waiting', type: 'button', disabled: 'disabled' }).append(
					cbj('<span>', { 'class': 'cb-btn-label-idle', text: texts.pay }),
					cbj('<span>', { 'class': 'cb-btn-label-busy', 'data-label': texts.paying })
				);
				cbj(container).empty().append(slot, button);

				const stripe = window.Stripe(clientConfig.publishableKey);
				const { elements, paymentElement } = stripeElements.mount(stripe, clientConfig.clientSecret, slot.get(0), undefined, hooks.billingDetails);

				paymentElement.on('ready', () => { button.prop('disabled', false).removeClass('is-waiting'); });
				paymentElement.on('loaderror', function() {
					button.removeClass('is-waiting');
					slot.remove();
					hooks.onFailed(texts.notStarted);
				});

				button.on('click', async function() {

					button.prop('disabled', true).addClass('is-busy');

					// On success this REDIRECTS to the return URL — the server, not this callback,
					// decides the money state. Only failures come back here.
					let error = null;
					try {
						const result = await stripe.confirmPayment({
							elements: elements,
							confirmParams: { return_url: hooks.returnUrl }
						});
						error = result.error;
					}
					catch (e) {
						// No answer: the server asks Stripe
					}

					// A wrong entry and a declined card are said at Stripe's field, once: not in the page's box as well
					if (error?.type === 'validation_error' || error?.type === 'card_error') {
						button.prop('disabled', false).removeClass('is-busy');
						return;
					}

					// Nobody knows yet what became of it: the return address finds out
					window.location = hooks.returnUrl;

				});

			});

		},

		/**
		 * Stripe.js, from Stripe, once. Their terms require loading from js.stripe.com — the SDK is
		 * their compliance surface; we never bundle or proxy it.
		 *
		 * @param {function(boolean)} done
		 */
		loadSdk: function(done) {

			if (window.Stripe) {
				done(true);
				return;
			}

			const script = document.createElement('script');
			script.src = 'https://js.stripe.com/v3/';
			script.onload = function() { done(typeof window.Stripe === 'function'); };
			script.onerror = function() { done(false); };
			document.head.appendChild(script);

		}

	};

	return module;

});
