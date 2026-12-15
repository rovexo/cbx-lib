/* global define */

/**
 * @module configbox/commerce2exit
 *
 * The cart-exit screen's figures follow its address selects. The quote or order made here is taxed by its
 * own address (ConfigboxTaxTreatment - a delivery outside the EU is VAT-free), so when the buyer picks
 * another billing or delivery address the figures are asked for again (commerce2checkout::summary, the
 * block's data-summary-url) and put in place. No amount is calculated here. Its forms show a busy button
 * while they are sent.
 */
define(['configbox/server'], function(server) {

	"use strict";

	const module = {

		/** Counts summary requests, so the answer to an older one never replaces a newer one's. */
		summaryRequests: 0,

		initExitPage: function() {

			const view = document.querySelector('.commerce2-exit-view');
			if (!view) {
				return;
			}

			module.initBusyButtons(view);

			const holder = view.querySelector('.commerce2-exit-summary');
			const form = view.querySelector('.commerce2-exit-self form.commerce2-exit-form');
			if (holder && form) {
				form.addEventListener('change', (event) => {
					if (event.target.matches('select[name="billing_address_id"], select[name="shipping_address_id"]')) {
						module.refreshSummary(holder, form);
					}
				});
			}

			view.dataset.exitReady = '1';
		},

		/**
		 * Every form on the page is a plain POST that takes a moment (a quote or an order is made, a customer
		 * bound or added). While it is sent, the button that sent it shows a spinner and every button on the
		 * page is disabled, so nothing is sent twice.
		 *
		 * @param {HTMLElement} view
		 */
		initBusyButtons: function(view) {
			view.addEventListener('submit', (event) => {
				const form = event.target;
				if (!(form instanceof HTMLFormElement) || event.defaultPrevented) {
					return;
				}
				const button = event.submitter ?? form.querySelector('button[type="submit"]');
				button?.classList.add('is-busy');
				button?.setAttribute('aria-busy', 'true');
				// Disabled after the submit has started, so the form still sends.
				window.setTimeout(() => {
					view.querySelectorAll('button[type="submit"]').forEach((other) => { other.disabled = true; });
				}, 0);
			});
			// Back from the next page (bfcache): the buttons work again.
			window.addEventListener('pageshow', (event) => {
				if (event.persisted) {
					view.querySelectorAll('button[type="submit"]').forEach((button) => {
						button.disabled = false;
						button.classList.remove('is-busy');
						button.removeAttribute('aria-busy');
					});
				}
			});
		},

		/**
		 * Ask the server for the figures priced for the addresses now chosen, and put them in place. The
		 * figures are marked busy meanwhile; if the request fails, the page keeps what it shows.
		 *
		 * @param {HTMLElement} holder the block that holds the figures
		 * @param {HTMLFormElement} form the self-quote form with the address selects
		 * @returns {Promise<void>}
		 */
		refreshSummary: async function(holder, form) {

			const value = (name) => form.querySelector(`select[name="${name}"]`)?.value ?? '';
			const params = {
				output_mode: 'view_only',
				shipping_address_id: value('shipping_address_id'),
				billing_address_id: value('billing_address_id'),
				same_as_billing: '0',
			};

			const requestNumber = ++module.summaryRequests;
			const figures = holder.querySelector('.commerce2-summary-figures');
			figures?.classList.add('is-updating');
			figures?.setAttribute('aria-busy', 'true');

			let result = null;
			try {
				result = await server.requestUrl(holder.dataset.summaryUrl, params);
			}
			catch (error) {
				result = null;
			}

			if (requestNumber !== module.summaryRequests) {
				return;
			}

			const current = holder.querySelector('.commerce2-summary-figures');
			if (!result?.ok || typeof result.data?.html !== 'string') {
				current?.classList.remove('is-updating');
				current?.removeAttribute('aria-busy');
				return;
			}

			const fresh = document.createElement('div');
			fresh.innerHTML = result.data.html.trim();
			const replacement = fresh.querySelector('.commerce2-summary-figures');
			if (current && replacement) {
				current.replaceWith(replacement);
			}
		},
	};

	return module;

});
