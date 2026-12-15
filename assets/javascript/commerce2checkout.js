/* global define */

/**
 * @module configbox/commerce2checkout
 *
 * Client-side convenience for the streamlined Commerce 2 checkout. The server (commerce2checkout::placeOrder)
 * re-validates everything, so this is pure progressive enhancement — the flow still works with JS disabled
 * (plain stepped form that posts). Handles: accordion step navigation, "same as billing" toggle, address-card
 * selection, inline validation before advancing / placing, review-section population, and a double-submit
 * guard on place-order.
 *
 * The order summary follows the addresses: the VAT of the order depends on where it goes and who buys
 * (ConfigboxTaxTreatment - a delivery outside the EU is VAT-free), so when the buyer picks another address
 * the summary is asked for again (commerce2checkout::summary, the form's data-summary-url) and put in
 * place. No amount is calculated here.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	var module = {

		initCheckoutPage: function() {

			var root = cbj('.commerce2-checkout-view');
			if (root.length === 0) {
				return;
			}

			// --- Step accordion --------------------------------------------------------------------

			function openStep(step) {
				root.find('.commerce2-step').removeClass('is-open');
				step.addClass('is-open');
			}

			// A completed step header can be clicked to re-open it (edit).
			root.on('click', '.commerce2-step.is-complete .commerce2-step-head, .commerce2-step-edit', function(e) {
				e.preventDefault();
				openStep(cbj(this).closest('.commerce2-step'));
			});

			// "Continue" advances to the next step, validating the current one first.
			root.on('click', '.commerce2-step-continue', function(e) {
				e.preventDefault();
				var step = cbj(this).closest('.commerce2-step');
				if (!module.validateStep(step)) {
					return;
				}
				step.addClass('is-complete');
				var next = step.nextAll('.commerce2-step').first();
				if (next.length) {
					openStep(next);
				}
				module.populateReview();
			});

			// --- Address-card selection ------------------------------------------------------------

			root.on('change', '.commerce2-address-card input[type="radio"]', function() {
				var group = cbj(this).closest('.commerce2-address-cards');
				group.find('.commerce2-address-card').removeClass('is-selected');
				cbj(this).closest('.commerce2-address-card').addClass('is-selected');
				module.populateReview();
				module.refreshSummary(root[0]);
			});

			// --- Same-as-billing toggle ------------------------------------------------------------

			var billingFields = root.find('.commerce2-billing-fields');
			root.on('change', '#same_as_billing', function() {
				if (this.checked) {
					billingFields.attr('hidden', 'hidden');
				} else {
					billingFields.removeAttr('hidden');
				}
				module.populateReview();
				module.refreshSummary(root[0]);
			});

			// --- Payment method selection ----------------------------------------------------------

			root.on('change', '.commerce2-payment-method input[type="radio"]', function() {
				root.find('.commerce2-payment-method').removeClass('is-selected');
				cbj(this).closest('.commerce2-payment-method').addClass('is-selected');
				module.populateReview();
			});

			// --- Inline validation reset on input --------------------------------------------------

			root.on('input change', '.commerce2-field.is-invalid input, .commerce2-field.is-invalid select', function() {
				cbj(this).closest('.commerce2-field').removeClass('is-invalid');
			});

			// --- Mobile summary toggle -------------------------------------------------------------

			root.on('click', '.commerce2-summary-toggle', function() {
				var rail = root.find('.commerce2-summary-rail');
				var open = rail.toggleClass('is-open').hasClass('is-open');
				cbj(this).attr('aria-expanded', open ? 'true' : 'false');
			});

			// --- Place-order submit: validate everything + double-submit guard ---------------------

			root.on('submit', '.commerce2-checkout-grid', function(e) {
				var form = cbj(this);
				var ok = true;

				// Validate every step; open the first invalid one.
				var firstInvalid = null;
				form.find('.commerce2-step').each(function() {
					var step = cbj(this);
					if (!module.validateStep(step)) {
						ok = false;
						if (!firstInvalid) { firstInvalid = step; }
					}
				});

				if (!ok) {
					e.preventDefault();
					if (firstInvalid) { openStep(firstInvalid); }
					return;
				}

				// Double-submit guard: disable the CTA + show the spinner. The controller freezes a fresh order
				// per submit, so a second click would create a duplicate.
				var btn = form.find('.commerce2-place-order');
				btn.addClass('is-loading').attr('disabled', 'disabled');
			});

			module.populateReview();

			// The handlers are bound: what a script or a test waits for before choosing anything
			root.attr('data-checkout-ready', '1');
		},

		/**
		 * Validate a single step's currently-relevant fields. Only fields that are visible + marked
		 * data-required (and, if data-validate="email", well-formed) are checked. Returns true when valid.
		 */
		validateStep: function(step) {
			var valid = true;

			step.find('input[data-required], select[data-required]').each(function() {
				var input = cbj(this);
				var field = input.closest('.commerce2-field');

				// Skip fields that are hidden (collapsed disclosure, same-as-billing off, etc.).
				if (input.is(':hidden') || field.is(':hidden')) {
					return;
				}
				// Skip the new-address block entirely when a saved address is chosen instead.
				if (module.usesSavedAddress(input)) {
					return;
				}

				var value = cbj.trim(input.val() || '');
				var bad = (value === '');

				if (!bad && input.attr('data-validate') === 'email') {
					bad = !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
				}

				if (bad) {
					field.addClass('is-invalid');
					valid = false;
				} else {
					field.removeClass('is-invalid');
				}
			});

			// Shipping/billing: require either a chosen saved-address card OR a filled new-address block.
			step.find('.commerce2-address-cards').each(function() {
				var group = cbj(this);
				var chosen = group.find('input[type="radio"]:checked').length > 0;
				var newAddr = group.siblings('.commerce2-newaddress');
				var newOpen = newAddr.length && newAddr.prop('open') &&
					cbj.trim(newAddr.find('[data-required]').filter(function() { return cbj.trim(cbj(this).val() || '') !== ''; }).length) > 0;
				if (!chosen && !newOpen) {
					// Leave it to the field-level validation above (the new-address fields flag themselves);
					// only flag here if there are no saved cards AND the new block is empty.
					if (group.find('.commerce2-address-card').length && !newAddr.prop('open')) {
						// A saved card exists but none selected — auto-select the first for convenience.
						group.find('.commerce2-address-card').first().find('input').prop('checked', true).trigger('change');
					}
				}
			});

			return valid;
		},

		/** Whether this input lives in a new-address block that should be skipped because a saved card is chosen. */
		usesSavedAddress: function(input) {
			var block = input.closest('.commerce2-newaddress');
			if (block.length === 0) {
				return false;
			}
			// If the disclosure is closed, its fields are inactive.
			if (!block.prop('open')) {
				return true;
			}
			// If a sibling saved-address card is selected, the (open but unused) new block is optional.
			var cards = block.siblings('.commerce2-address-cards');
			return cards.length > 0 && cards.find('input[type="radio"]:checked').length > 0 &&
				cbj.trim(block.find('[data-required]').filter(function() { return cbj.trim(cbj(this).val() || '') !== ''; }).length) === 0;
		},

		/** Counts summary requests, so the answer to an older one never replaces a newer one's. */
		summaryRequests: 0,

		/**
		 * Ask the server for the order summary priced for the addresses now chosen, and put it in place.
		 * The summary is marked busy meanwhile; if the request fails, the page keeps what it shows and the
		 * order is still priced by the server when it is placed.
		 *
		 * @param {HTMLElement} view the checkout view
		 * @returns {Promise<void>}
		 */
		refreshSummary: async function(view) {

			const form = view.querySelector('form.commerce2-checkout-grid');
			const figures = view.querySelector('.commerce2-summary-figures');
			if (!form?.dataset.summaryUrl || !figures) {
				return;
			}

			const checkedValue = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value ?? '';
			const params = {
				output_mode: 'view_only',
				shipping_address_id: checkedValue('shipping_address_id'),
				billing_address_id: checkedValue('billing_address_id'),
				same_as_billing: form.querySelector('#same_as_billing')?.checked ? '1' : '0',
			};

			const requestNumber = ++module.summaryRequests;
			figures.classList.add('is-updating');
			figures.setAttribute('aria-busy', 'true');

			let result = null;
			try {
				result = await server.requestUrl(form.dataset.summaryUrl, params);
			}
			catch (error) {
				result = null;
			}

			if (requestNumber !== module.summaryRequests) {
				return;
			}

			const current = view.querySelector('.commerce2-summary-figures');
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
			const toggleTotal = view.querySelector('.commerce2-summary-toggle-total');
			if (toggleTotal && typeof result.data.gross === 'string') {
				toggleTotal.textContent = result.data.gross;
			}
		},

		/** Reflect the current shipping/billing/payment choices into the review section. */
		populateReview: function() {
			var root = cbj('.commerce2-checkout-view');

			var ship = module.describeAddress(root.find('[data-address-group="shipping"]'), root.find('#ship_line1'));
			var sameAsBilling = root.find('#same_as_billing').prop('checked');
			var bill = sameAsBilling ? ship : module.describeAddress(root.find('[data-address-group="billing"]'), root.find('#bill_line1'));
			var payment = root.find('.commerce2-payment-method.is-selected .commerce2-payment-name').text() ||
				root.find('.commerce2-payment-method input:checked').closest('.commerce2-payment-method').find('.commerce2-payment-name').text();

			root.find('[data-review="shipping"]').text(ship || '—');
			root.find('[data-review="billing"]').text(bill || '—');
			if (cbj.trim(payment) !== '') {
				root.find('[data-review="payment"]').text(cbj.trim(payment));
			}
		},

		/** Build a one-line description of the chosen address (saved card title, or the typed line1/city). */
		describeAddress: function(cardsGroup, line1Input) {
			var selected = cardsGroup.find('.commerce2-address-card.is-selected .commerce2-address-card-title').first().text();
			if (cbj.trim(selected) !== '') {
				return cbj.trim(selected);
			}
			if (line1Input && line1Input.length) {
				var l1 = cbj.trim(line1Input.val() || '');
				var city = cbj.trim(line1Input.closest('.commerce2-newaddress-fields').find('input[name$="_city"]').val() || '');
				var parts = [];
				if (l1) { parts.push(l1); }
				if (city) { parts.push(city); }
				return parts.join(', ');
			}
			return '';
		}

	};

	return module;
});
