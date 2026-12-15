/**
 * @module configbox/payments/stripe
 *
 * Stripe's ONSITE presentment — the real form factor F2 (docs §3): the Payment Element renders
 * Stripe's OWN iframes into our page (the PAN never exists in our DOM — SAQ A by construction),
 * and confirmation goes through stripe.confirmPayment, whose redirect lands on the nonce-gated
 * return URL where verifyReturn retrieves the PaymentIntent server-side. Per §11: the SDK loads
 * from Stripe, on demand, only when this module mounts.
 */
define(['cbj'], function(cbj) {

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
		 * @param {Object} hooks         {returnUrl, onSettled, onFailed}
		 */
		mount: function(container, clientConfig, hooks) {

			if (!clientConfig || !clientConfig.clientSecret || !clientConfig.publishableKey) {
				hooks.onFailed('Stripe: incomplete client configuration.');
				return;
			}

			module.loadSdk(function(loaded) {

				if (!loaded) {
					hooks.onFailed('Stripe.js could not be loaded.');
					return;
				}

				const stripe = window.Stripe(clientConfig.publishableKey);
				const elements = stripe.elements({ clientSecret: clientConfig.clientSecret });

				const slot = cbj('<div>', { 'class': 'stripe-element-slot' });
				const button = cbj('<button>', { 'class': 'btn stripe-element-pay', type: 'button', text: 'Pay now' });
				cbj(container).empty().append(slot).append(button);

				elements.create('payment').mount(slot.get(0));

				button.on('click', async function() {

					button.prop('disabled', true);

					// On success this REDIRECTS to the return URL — the server, not this callback,
					// decides the money state. Only failures come back here.
					const result = await stripe.confirmPayment({
						elements: elements,
						confirmParams: { return_url: hooks.returnUrl }
					});

					if (result && result.error) {
						hooks.onFailed(result.error.message || 'The payment could not be confirmed.');
						button.prop('disabled', false);
					}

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
