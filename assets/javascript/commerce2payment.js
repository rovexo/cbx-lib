/* global define, window, document, Stripe */

/**
 * @module configbox/commerce2payment
 *
 * The client-side payment bridge dispatcher. Reads #commerce2-payment-bridge-data and runs the handler for
 * the order's flow, so ONE bridge view serves every on-page shape without a per-provider template:
 *
 *   - 'tokenize' — card fields on our page → tokenize on the client → POST the token to /confirm → the SERVER
 *                  charges the token (Braintree / Authorize.Net Accept.js shape). The sandbox mock uses this.
 *   - 'element'  — card fields → the client "confirms" (a simulated 3DS step for the mock) → POST an intent id
 *                  to /confirm → the server verifies. (Stripe's real Payment Element uses the 'stripe' flow.)
 *   - 'stripe'   — mount the real Stripe Payment Element (Stripe.js), confirm client-side (3DS pops inline),
 *                  then POST the PaymentIntent id to /confirm for the server to re-verify.
 *   - 'poll'     — no card entry; show "processing…" and poll /status until the webhook settles the order.
 *
 * Every path ends the same way: the server settles through Commerce2PaymentService::applyOutcome and returns
 * {status, redirect}; on 'paid' we navigate to the confirmation page. The client is NEVER trusted for the
 * outcome — the server re-checks with the processor.
 */
define(['cbj'], function(cbj) {

	"use strict";

	var module = {

		initBridge: function() {

			var dataEl = document.getElementById('commerce2-payment-bridge-data');
			if (!dataEl) {
				return;
			}

			var data;
			try {
				data = JSON.parse(dataEl.textContent || dataEl.innerText || '{}');
			} catch (e) {
				return;
			}

			module.data = data;

			switch (data.flow) {
				case 'stripe':   module.initStripe(data); break;
				case 'poll':     module.initPoll(data); break;
				case 'tokenize':
				case 'element':
				default:         module.initCardForm(data); break;
			}
		},

		// -------------------------------------------------------------------------------------------
		// Card form (tokenize / element) — the sandbox + generic on-page card flow.
		// -------------------------------------------------------------------------------------------

		initCardForm: function(data) {

			var form = cbj('.commerce2-card-form');
			if (form.length === 0) {
				return;
			}

			form.on('submit', function(e) {
				e.preventDefault();

				if (!module.validateCard(form)) {
					return;
				}

				module.setBusy(true);

				var pan = module.digits(form.find('[data-card="number"]').val());
				// Client-side "tokenization": encode the card outcome into an opaque credential the server
				// re-checks. A real integration would call the provider SDK here and get back a token/nonce.
				var declined = /0002$/.test(pan);
				var credential = (data.flow === 'element' ? 'sbx_intent_' : 'sbx_tok_') + pan.slice(-4) + (declined ? '_decline' : '_ok');

				var post = { output_mode: 'view_only' };
				if (data.flow === 'element') { post.intent_id = credential; } else { post.token = credential; }

				module.postConfirm(data.urlConfirm, post);
			});
		},

		// -------------------------------------------------------------------------------------------
		// Stripe Payment Element (real SDK) — client-confirm + inline 3DS.
		// -------------------------------------------------------------------------------------------

		initStripe: function(data) {

			var pubKey = data.config && data.config.publishableKey;
			var clientSecret = data.payload && data.payload.clientSecret;
			if (typeof Stripe === 'undefined' || !pubKey || !clientSecret) {
				module.showError(module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment could not be started.'));
				return;
			}

			// Hide the plain fallback fields; Stripe mounts its own into #commerce2-stripe-element.
			cbj('.commerce2-card-fields').attr('hidden', 'hidden');
			var mount = cbj('#commerce2-stripe-element').removeAttr('hidden');

			var stripe = Stripe(pubKey);
			var elements = stripe.elements({ clientSecret: clientSecret });
			var paymentElement = elements.create('payment');
			paymentElement.mount(mount.get(0));

			cbj('.commerce2-card-form').on('submit', function(e) {
				e.preventDefault();
				module.setBusy(true);

				// confirmPayment runs 3DS inline (a modal/iframe) when the card requires it; redirect:'if_required'
				// keeps us on-page unless the bank forces a full redirect.
				stripe.confirmPayment({ elements: elements, redirect: 'if_required' }).then(function(result) {
					if (result.error) {
						module.setBusy(false);
						module.showError(result.error.message || module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment failed.'));
						return;
					}
					// Success (or requires server confirmation) — hand the intent id to the server to re-verify.
					var intentId = result.paymentIntent ? result.paymentIntent.id : (data.payload.intentId || '');
					module.postConfirm(data.urlConfirm, { output_mode: 'view_only', intent_id: intentId });
				}).catch(function() {
					module.setBusy(false);
					module.showError(module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment failed.'));
				});
			});
		},

		// -------------------------------------------------------------------------------------------
		// Async poll — show processing, poll /status until settled.
		// -------------------------------------------------------------------------------------------

		initPoll: function(data) {
			var attempts = 0;
			var maxAttempts = 40; // ~2 min at 3s
			var tick = function() {
				attempts++;
				cbj.ajax({ url: data.urlStatus, method: 'GET', dataType: 'json' }).done(function(res) {
					if (res && res.status === 'paid') {
						window.location = res.redirect || data.returnUrl;
						return;
					}
					if (res && res.status === 'failed') {
						module.showError(module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment failed.'));
						return;
					}
					if (attempts < maxAttempts) {
						window.setTimeout(tick, 3000);
					} else {
						module.showError(module.text('COMMERCE2_PAYMENT_TIMEOUT', 'Still processing — we\'ll email you when it completes.'));
					}
				}).fail(function() {
					if (attempts < maxAttempts) { window.setTimeout(tick, 3000); }
				});
			};
			window.setTimeout(tick, 1500);
		},

		// -------------------------------------------------------------------------------------------
		// Shared
		// -------------------------------------------------------------------------------------------

		/** POST the confirm credential; on 'paid' redirect to confirmation, else show the error. */
		postConfirm: function(url, post) {
			cbj.ajax({ url: url, method: 'POST', data: post, dataType: 'json' }).done(function(res) {
				if (res && res.status === 'paid') {
					window.location = res.redirect || module.data.returnUrl;
					return;
				}
				if (res && res.status === 'pending') {
					// e.g. a 3DS that resolves via webhook — fall back to polling.
					module.initPoll(module.data);
					return;
				}
				module.setBusy(false);
				module.showError((res && res.error === 'confirm_failed') ? module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment failed.') : module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment declined.'));
			}).fail(function() {
				module.setBusy(false);
				module.showError(module.text('COMMERCE2_PAYMENT_CARD_ERROR', 'Payment failed.'));
			});
		},

		validateCard: function(form) {
			var ok = true;
			var number = form.find('[data-card="number"]');
			var exp = form.find('[data-card="exp"]');
			var cvc = form.find('[data-card="cvc"]');

			var pan = module.digits(number.val());
			module.fieldValid(number, pan.length >= 12 && pan.length <= 19);
			if (pan.length < 12) { ok = false; }

			module.fieldValid(exp, /^\d{2}\s*\/?\s*\d{2}$/.test(cbj.trim(exp.val() || '')));
			if (!/^\d{2}\s*\/?\s*\d{2}$/.test(cbj.trim(exp.val() || ''))) { ok = false; }

			var cvcOk = /^\d{3,4}$/.test(cbj.trim(cvc.val() || ''));
			module.fieldValid(cvc, cvcOk);
			if (!cvcOk) { ok = false; }

			return ok;
		},

		fieldValid: function(input, valid) {
			var field = input.closest('.commerce2-field');
			if (valid) { field.removeClass('is-invalid'); } else { field.addClass('is-invalid'); }
		},

		digits: function(v) { return (v || '').toString().replace(/\D/g, ''); },

		setBusy: function(busy) {
			var btn = cbj('.commerce2-pay-button');
			if (busy) { btn.addClass('is-loading').attr('disabled', 'disabled'); }
			else { btn.removeClass('is-loading').removeAttr('disabled'); }
		},

		showError: function(msg) {
			cbj('.commerce2-bridge-error').text(msg).removeAttr('hidden');
			cbj('.commerce2-bridge-processing').attr('hidden', 'hidden');
		},

		/** Read a localized string from the page's CB string cache, or a fallback. */
		text: function(key, fallback) {
			try {
				if (window.cbStrings && window.cbStrings[key]) { return window.cbStrings[key]; }
			} catch (e) { /* ignore */ }
			return fallback;
		}

	};

	return module;
});
