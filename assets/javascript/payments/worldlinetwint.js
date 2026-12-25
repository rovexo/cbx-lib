/**
 * @module configbox/payments/worldlinetwint
 *
 * TWINT through Worldline Direct on the Commerce payment page (views/commerce2payment/tmpl/worldlinetwint.php). Pay asks
 * the server for a TWINT payment (/confirm with method "twint"); its answer carries Worldline's QR code and pairing code,
 * which this module shows in the page. The customer scans the code with the TWINT app, or types the code in, and
 * confirms there; meanwhile the module asks /status until the payment is decided. The customer never leaves the shop -
 * unless Worldline names a page of its own to go to (the answer's redirect).
 *
 * After config.waitSeconds without an approval the code counts as expired: "Show a new code" presses Pay again, and the
 * server ends the old payment before it makes a new one.
 *
 * Events, bubbling from [data-twint-root] (see docs/customization/storefront/checkout-and-quotes.md):
 *   - cbx:twint-code-shown   detail {pairingToken, qrCode} - a code is on the page
 *   - cbx:twint-code-expired detail {}                      - the wait for the approval ran out
 */
define(['cbj'], function(cbj) {

	"use strict";

	const METHOD = 'twint';
	const POLL_EVERY_MS = 2000;
	const DEFAULT_WAIT_SECONDS = 300;

	/**
	 * @exports configbox/payments/worldlinetwint
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {HTMLElement} [data-twint-root] */
		root: null,
		/** @type {Object} the part's texts */
		texts: {},
		/** @type {number} which wait is the current one: a new code ends the old wait */
		round: 0,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			module.root = document.querySelector('[data-twint-root]');
			if (module.root === null) {
				page.showNotStarted();
				return;
			}

			const textsEl = document.querySelector('.commerce2-twint-texts');
			module.texts = textsEl ? JSON.parse(textsEl.textContent) : {};

			// No card here: the line about card details does not apply
			cbj('.commerce2-card-trust').prop('hidden', true);

			cbj('.commerce2-card-form').on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});
			cbj(module.root).on('click', '[data-twint-renew]', function() {
				module.pay();
			});

			// Pay is ready now; while a code is shown the button is hidden, and it is back as soon as the code is over
			page.enablePayButton();

			// A code from before a reload, still open: show it again and wait on
			const twint = page.data.payload?.twint;
			if (twint && module.secondsLeft(twint) > 0) {
				module.showCode(twint);
				module.wait(twint);
			}

		},

		/** @returns {number} How long the page waits for an approval */
		getWaitSeconds: function() {
			return Number(module.page.data.config?.waitSeconds) || DEFAULT_WAIT_SECONDS;
		},

		/**
		 * @param {Object} twint {qrCode, pairingToken, shownAt (unix seconds, the server's)}
		 * @returns {number} seconds the code is still waited for
		 */
		secondsLeft: function(twint) {
			const shownAt = Number(twint.shownAt) || Math.floor(Date.now() / 1000);
			return shownAt + module.getWaitSeconds() - Math.floor(Date.now() / 1000);
		},

		/** Pay, or "Show a new code": a payment at Worldline, its code on the page. */
		pay: async function() {

			const page = module.page;
			if (page.isBusy) {
				return;
			}
			page.hideError();
			page.setBusy(true);
			module.round++;

			let answer = null;
			try {
				answer = await cbj.ajax({
					url: page.data.urlConfirm,
					method: 'POST',
					data: { output_mode: 'view_only', method: METHOD },
					dataType: 'json'
				});
			}
			catch (e) {
				// Lost on the way: the payment may exist - the page asks
			}

			if (answer?.status === 'paid' || (answer?.status === 'requires_action' && answer.redirect)) {
				page.leave(answer.redirect);
				return;
			}

			const twint = answer?.payload?.twint;
			if (answer?.status === 'pending' && twint) {
				module.showCode(twint);
				module.wait(twint);
				return;
			}

			module.showStart();
			if (answer?.status === 'pending' || answer?.error === 'confirm_failed' || answer === null) {
				page.poll(page.data.texts.unknownTitle, page.data.texts.unknownText);
				return;
			}
			page.setBusy(false);
			page.showError(page.data.texts.notStartedTitle, page.data.texts.notStartedText);

		},

		/**
		 * @param {Object} twint {qrCode, pairingToken}
		 */
		showCode: function(twint) {

			const qr = module.root.querySelector('[data-twint-qr]');
			if (twint.qrCode) {
				qr.src = twint.qrCode;
				qr.hidden = false;
			}
			else {
				qr.hidden = true;
			}
			module.root.querySelector('[data-twint-token]').textContent = twint.pairingToken || '';
			module.root.querySelector('[data-twint-status]').textContent = module.texts.waiting || '';
			module.root.querySelector('[data-twint-renew]').hidden = true;
			module.root.classList.remove('is-expired');

			module.root.querySelector('[data-twint-step="start"]').hidden = true;
			module.root.querySelector('[data-twint-step="code"]').hidden = false;
			// Pay has done its part: the app is where the customer goes on
			cbj('.commerce2-pay-button').prop('hidden', true);

			module.root.dispatchEvent(new CustomEvent('cbx:twint-code-shown', { bubbles: true, detail: { pairingToken: twint.pairingToken || '', qrCode: twint.qrCode || '' } }));

		},

		/** Back to the panel before Pay, Pay open again. */
		showStart: function() {
			module.root.querySelector('[data-twint-step="code"]').hidden = true;
			module.root.querySelector('[data-twint-step="start"]').hidden = false;
			cbj('.commerce2-pay-button').prop('hidden', false);
		},

		/**
		 * Asks /status until the payment is decided or the code expired.
		 *
		 * @param {Object} twint
		 */
		wait: async function(twint) {

			const page = module.page;
			const round = module.round;
			const until = Date.now() + Math.max(0, module.secondsLeft(twint)) * 1000;

			while (Date.now() < until) {

				await new Promise((resolve) => { window.setTimeout(resolve, POLL_EVERY_MS); });
				if (round !== module.round) {
					return; // a new code took over
				}

				let answer = null;
				try {
					answer = await cbj.ajax({ url: page.data.urlStatus, method: 'GET', dataType: 'json' });
				}
				catch (e) {
					continue; // one lost answer says nothing, the next one may
				}

				if (answer?.status === 'paid') {
					page.leave(answer.redirect);
					return;
				}
				if ((answer?.status === 'failed' && !answer.error) || answer?.status === 'cancelled') {
					module.showStart();
					page.setBusy(false);
					page.showError(module.texts.declinedTitle, module.texts.declinedText);
					return;
				}

			}

			if (round !== module.round) {
				return;
			}
			module.expire();

		},

		/** The wait ran out: no money was taken; a new code is a press away. */
		expire: function() {
			module.page.setBusy(false);
			module.root.classList.add('is-expired');
			module.root.querySelector('[data-twint-status]').textContent = module.texts.expired || '';
			module.root.querySelector('[data-twint-renew]').hidden = false;
			module.root.dispatchEvent(new CustomEvent('cbx:twint-code-expired', { bubbles: true, detail: {} }));
		}

	};

	return module;

});
