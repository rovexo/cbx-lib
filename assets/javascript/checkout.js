/* global define, cbrequire: false */

/**
 * @module configbox/checkout
 *
 * The classic checkout's sections (views/checkout): the address, the delivery and payment choices, the
 * agreements and placing the order. Every action that waits on the server says so in place - the button
 * turns busy, a chosen method shows a spinner where its fee is - and nothing jumps while it waits: the parts
 * that are reloaded keep their place until the new ones arrive.
 */
define(['cbj', 'configbox/server', 'configbox/ga'], function(cbj, server, gaModule) {

	"use strict";

	/**
	 * Says what went wrong in the page's dialog (views/cart/tmpl/dialogs.php), in the browser's where a
	 * custom page has none.
	 *
	 * @param {string[]|string} errors
	 */
	function showErrors(errors) {
		const text = Array.isArray(errors) ? errors.join('\n') : String(errors);
		cbrequire(['configbox/dialog'], function(dialog) {
			dialog.open('cb-dialog-error', text).catch(function() {
				window.alert(text);
			});
		});
	}

	/**
	 * @param {jQuery} button
	 * @param {boolean} busy
	 */
	function setBusy(button, busy) {
		button.toggleClass('is-busy', busy);
		if (busy) {
			button.attr('aria-busy', 'true');
		}
		else {
			button.removeAttr('aria-busy');
		}
	}

	/** Settled when no choice is on its way to the server any more - false when the last one was not stored */
	let choiceStored = Promise.resolve(true);

	/** The method chosen last, per section id, how often one was chosen there and how many are still on their way */
	const lastChoice = {'subview-delivery': {value: '', count: 0, pending: 0}, 'subview-payment': {value: '', count: 0, pending: 0}};

	/**
	 * @param {Element} section #subview-delivery or #subview-payment
	 * @returns {string} The method the server has for the order: the one the section was rendered with, or the
	 *          one stored since. '' for none
	 */
	function getStoredChoice(section) {
		return section.dataset.storedChoice ?? section.querySelector('.option-control[checked]')?.value ?? '';
	}

	/**
	 * Reloads the delivery or payment section. A method chosen while it was on its way stays chosen: the new
	 * section may have been rendered before that choice arrived.
	 *
	 * @param {string} id subview-delivery or subview-payment
	 * @param {string} wrapper Selector of the element around the section
	 * @param {string} url
	 * @param {function=} callback
	 */
	function reloadChoices(id, wrapper, url, callback) {

		const countBefore = lastChoice[id].count;

		cbj(wrapper).load(url, {}, function() {

			// The new section shows what the server had when it was rendered. A method chosen while it was on its
			// way, or still being stored, is the customer's: show it, and store it if the server may not have it.
			if (lastChoice[id].count !== countBefore || lastChoice[id].pending > 0) {
				const chosen = Array.from(document.querySelectorAll(`#${id} .option-control`)).find((control) => control.value === lastChoice[id].value);
				if (chosen && !chosen.checked) {
					chosen.checked = true;
					if (lastChoice[id].pending === 0) {
						module.storeChoice(chosen);
					}
				}
			}

			cbj(document).trigger('cbViewInjected');
			if (callback) {
				callback();
			}
		});
	}

	/**
	 * @exports configbox/checkout
	 */
	const module = {

		/**
		 * Initializes the checkout page functionality.
		 *
		 * During the user's interactions, we emit a number of custom events that you can use for tracking checkout
		 * behavior. All events are triggered on window.document
		 *
		 * Events (the numbers are not funnel steps, just iterations):
		 *
		 * 1: cb.checkout.address_saved: When the user saved his billing/shipping address
		 * 2: cb.checkout.delivery_saved: Delivery method chosen
		 * 3: cb.checkout.payment_saved: Payment method chosen
		 * 4: cb.checkout.order_placed: When the user hits the 'buy' button
		 * 5: Mind that actual payment is tracked server-side using the Measurement Protocol. 'order_placed' should
		 *    NOT track a conversion or a transaction. For offline PSPs (like bank transfer) you can choose in the
		 *    settings if order placement makes a conversion (and it gets tracked with the Measurement Protocol as well)
		 *    See PHP: ObserverGoogleAnalytics class, that is where server-side tracking happens
		 *
		 * There is event data passed along (when you use jQuery's on method, you get them in the second parameter of
		 * your callback function). Best console.log them to see each key/value.
		 *
		 * Event data:
		 *
		 * 1: cb.checkout.address_saved: { orderData: {}, customerData: {} }
		 * 2: cb.checkout.delivery_saved: None
		 * 3: cb.checkout.payment_saved: None
		 * 4: cb.checkout.order_placed: { orderData: {}, customerData: {} }
		 *
		 * Example for making a listener for number 1:
		 *
		 * cbj(document).on('cb.checkout.address_saved', function(event, eventData) {
		 *   console.log(eventData);
		 * });
		 *
		 * Getting order data yourself at any time:
		 *
		 * Use this module's method getOrderMetaData() to get order information (e.g. when you want to track the start
		 * of checkout and send order data).
		 *
		 * Getting customer data:
		 *
		 * Use module configbox/customerform, method getCustomerFormData() to get billing/shipping address at any time
		 * in the checkout process. Use cbrequire() instead of require to get ConfigBox AMD modules.
		 *
		 */
		initCheckoutPage: function() {

			// Store the GA client ID
			gaModule.getClientId(function(clientId) {
				server.makeRequest('checkout', 'storeGaClientId', { gaClientId: clientId });
			});

			cbj(document).on('click', '.view-checkout .trigger-show-order-address-form', function() {
				const section = cbj(this).closest('.wrapper-order-address');
				section.find('.order-address-display').prop('hidden', true);
				section.find('.order-address-form').prop('hidden', false);
				section.find('.order-address-form').find('input, select').filter(':visible').first().trigger('focus');
			});

			cbj(document).on('click', '.view-checkout .trigger-save-order-address', function() {

				const button = cbj(this);

				if (button.hasClass('is-busy')) {
					return;
				}
				setBusy(button, true);

				cbrequire(['configbox/customerform'], function(customerform) {

					// What is missing says so at once, without asking the server
					if (!customerform.validate()) {
						setBusy(button, false);
						return;
					}

					// Get the customer data from the customer form
					const customerData = customerform.getCustomerFormData();

					server.storeOrderAddress(customerData)

						.done(function(response) {

							// Show validation issues (or errors)
							if (response.success === false) {

								setBusy(button, false);

								if (response.validationIssues.length !== 0) {
									// Field-level problems show inline, on the fields themselves -
									// and ONLY inline. The endpoint repeats each issue's sentence in
									// `errors`, so showing those said everything twice.
									customerform.displayValidationIssues(response.validationIssues);
								}
								else if (response.errors.length !== 0) {
									// Nothing field-level to point at (a system failure): the dialog
									// is the only channel left.
									showErrors(response.errors);
								}

								return;

							}

							// Remove all invalid classes from fields - including the customer form's
							// own marking (displayValidationIssues writes .invalid/.is-invalid on
							// .customer-field elements); without this, reopening the form via
							// "Change" after a successful save still showed the old red fields.
							cbj('.order-address-field').removeClass('invalid').removeClass('valid');
							customerform.removeValidationIssues();

							// Refresh the rest of the checkout sub-views
							module.refreshOrderAddress(function() {
								setBusy(button, false);
							});
							module.refreshCartSummary();
							module.refreshDeliveryOptions();
							module.refreshPaymentOptions();

							// After order record data refreshed, fire the event for 'address saved'
							// (callback because the taxes can change in the order record data)
							module.refreshOrderRecord(function() {

								const eventData = {
									customerData: customerData,
									orderData: module.getOrderMetaData()
								};

								cbj(document).trigger('cb.checkout.address_saved', eventData);

							});

						})
						.fail(function() {
							setBusy(button, false);
						});

				});

			});

			// Store the delivery or payment method
			cbj(document).on('change', '#subview-delivery .option-control, #subview-payment .option-control', function() {
				module.storeChoice(this);
			});

			// Chosen before this script listened (a slow connection), or put back by the browser on the way back
			// to the page: what the page shows as chosen is what the order gets.
			document.querySelectorAll('#subview-delivery, #subview-payment').forEach((section) => {
				const chosen = section.querySelector('.option-control:checked');
				if (chosen && chosen.value !== getStoredChoice(section)) {
					module.storeChoice(chosen);
				}
			});

			cbj(document).on('click', '.view-checkout .trigger-show-terms', function() {
				module.showModal('modal-terms');
			});

			cbj(document).on('click', '.view-checkout .trigger-show-refund-policy', function() {
				module.showModal('modal-refund-policy');
			});

			cbj(document).on('click', '.view-checkout .trigger-place-order', function() {

				const button = cbj(this);
				const view = button.closest('.view-checkout');

				// Don't process if clicked already
				if (button.hasClass('is-busy') === true) {
					return;
				}

				const termsAgreementMissing = Boolean(view.data('agree-to-terms')) && cbj('#agreement-terms').prop('checked') === false;
				const refundsAgreementMissing = Boolean(view.data('agree-to-rp')) && cbj('#agreement-refund-policy').prop('checked') === false;

				let agreementsMissingMessage = '';

				if (termsAgreementMissing && refundsAgreementMissing) {
					agreementsMissingMessage = view.data('text-agree-both');
				}
				else if (termsAgreementMissing) {
					agreementsMissingMessage = view.data('text-agree-terms');
				}
				else if (refundsAgreementMissing) {
					agreementsMissingMessage = view.data('text-agree-rp');
				}

				// Show and bounce if agreements are missing
				if (agreementsMissingMessage) {
					showErrors(agreementsMissingMessage);
					return;
				}

				setBusy(button, true);

				// A method chosen a moment ago belongs to this order: wait for it only if one is still on its way. The
				// callback is not an async function - RequireJS calls only what Object.prototype.toString calls a
				// Function, and skips an AsyncFunction without a word.
				const pending = lastChoice['subview-delivery'].pending + lastChoice['subview-payment'].pending;
				const choicesStored = (pending > 0) ? choiceStored : Promise.resolve(true);

				cbrequire(['configbox/customerform'], function(customerForm) { choicesStored.then(function(stored) {

					// If it could not be stored, the page says so
					if (stored === false) {
						setBusy(button, false);
						return;
					}

					// Place the order. It goes to AWAITING PAYMENT — never straight to 'ordered';
					// the payments subsystem (or an admin) moves it on once money actually arrived.
					server.placeOrder()
						.done(function(response) {

							if (response.success === false) {
								setBusy(button, false);
								showErrors(response.errors);
								return;
							}

							// Prepare  data for the tracking event
							const eventData = {
								customerData: customerForm.getCustomerFormData(),
								orderData: module.getOrderMetaData()
							};

							// Fire the event for 'order placed'. Mind: this means PLACED, not paid —
							// the purchase/conversion event is the payment-result page's
							// #cbx-purchase-data blob, which fires once and only on settled payment.
							cbj(document).trigger('cb.checkout.order_placed', eventData);

							// New-style payment methods answer where to go (the PSP, or the
							// payment-result page for on-site and bank-transfer flows). The button
							// stays busy until the browser has left.
							if (response.nextUrl) {
								window.location = response.nextUrl;
								return;
							}

							// Legacy connector methods: load the old PSP bridge exactly as before. It stays hidden
							// until it has content - an on-page card form (classic Stripe) is filled in right there.
							const url = view.data('url-psp-view');
							cbj('.wrapper-psp-bridge').load(url, function() {
								this.hidden = false;
								cbj('.trigger-redirect-to-psp').trigger('click');
							});

						})
						.fail(function() {
							setBusy(button, false);
						});

				}); });

			});

			// Make sure firing click events on the .trigger-redirect-to-psp link redirect (apparently there are cases where
			// it's not the case). After order placement the system triggers that click.
			cbj(document).on('click', '.trigger-redirect-to-psp', function() {
				if (typeof (cbj(this).attr('href')) !== 'undefined') {
					window.location = cbj(this).attr('href');
				}
				else {
					cbj(this).closest('form').submit();
				}
			});

		},

		/**
		 * Stores a chosen delivery or payment method, one after the other, so the last one chosen is the one
		 * the order has. What could not be stored is not shown as chosen: the page goes back to the method the
		 * server has and says why.
		 *
		 * @param {HTMLInputElement} control
		 */
		storeChoice: function(control) {

			const id = control.closest('#subview-delivery, #subview-payment').id;
			const option = cbj(control).closest('.cb-option');
			const value = control.value;

			lastChoice[id].value = value;
			lastChoice[id].count++;
			const count = lastChoice[id].count;
			lastChoice[id].pending++;

			option.addClass('is-busy');

			choiceStored = choiceStored.then(async function() {

				let response;

				try {
					response = await ((id === 'subview-delivery') ? server.setDeliveryOption(value) : server.setPaymentOption(value));
				}
				catch (error) {
					response = {success: false, errors: []};
				}

				lastChoice[id].pending--;
				option.removeClass('is-busy');
				const section = document.getElementById(id);

				if (response?.success !== true) {

					if (section && lastChoice[id].count === count) {
						const stored = getStoredChoice(section);
						lastChoice[id].value = stored;
						section.querySelectorAll('.option-control').forEach((other) => {
							other.checked = (other.value === stored);
						});
					}

					showErrors(response?.errors?.length ? response.errors : String(cbj('.kenedo-view.view-checkout').data('text-choice-failed') ?? ''));
					return false;
				}

				if (section) {
					section.dataset.storedChoice = value;
				}

				// Refresh the sub views
				if (id === 'subview-delivery') {
					module.refreshPaymentOptions();
				}
				module.refreshOrderRecord();
				module.refreshCartSummary();

				// Trigger the event for 'delivery saved' or 'payment saved'
				cbj(document).trigger((id === 'subview-delivery') ? 'cb.checkout.delivery_saved' : 'cb.checkout.payment_saved');

				return true;
			});

		},

		/**
		 * Opens the terms or the refund policy (views/checkout/tmpl/modals.php). Bootstrap from AMD: there is
		 * no window.bootstrap where the host template does not load its own.
		 *
		 * @param {string} id the modal's id
		 */
		showModal: function(id) {
			cbrequire(['bootstrap'], function(bootstrap) {
				bootstrap.Modal.getOrCreateInstance(document.getElementById(id)).show();
			});
		},

		refreshOrderAddress: function(callback) {

			const url = cbj('.kenedo-view.view-checkout').data('url-address-view');
			const section = cbj('.view-checkout .wrapper-order-address');

			// Refresh the order address display, then show it in the form's place
			section.find('.order-address-display').load(url, function() {
				section.find('.order-address-display').prop('hidden', false);
				section.find('.order-address-form').prop('hidden', true);
				if (callback) {
					callback();
				}
			});
		},

		/**
		 * The cart's summary card beside the checkout: its figures follow the address, the delivery and the
		 * payment. Dimmed while they are priced again.
		 *
		 * @param {function=} callback
		 */
		refreshCartSummary: function(callback) {

			const wrapper = cbj('.kenedo-view.view-cart .wrapper-cart-summary');

			if (wrapper.length === 0) {
				return;
			}

			wrapper.attr('aria-busy', 'true');

			server.injectHtml(wrapper, 'cart', 'reloadCartSummary', {}, function() {
				wrapper.removeAttr('aria-busy');
				if (callback) {
					callback();
				}
			});
		},

		refreshDeliveryOptions: function(callback) {
			reloadChoices('subview-delivery', '.wrapper-delivery-options', cbj('.kenedo-view.view-checkout').data('url-delivery-view'), callback);
		},

		refreshPaymentOptions: function(callback) {
			reloadChoices('subview-payment', '.wrapper-payment-options', cbj('.kenedo-view.view-checkout').data('url-payment-view'), callback);
		},

		refreshOrderRecord: function(callback) {

			const url = cbj('.kenedo-view.view-checkout').data('url-order-view');
			cbj('.wrapper-order-record').load(url, {}, function() {
				cbj(document).trigger('cbViewInjected');
				if (callback) {
					callback();
				}
			});
		},

		/**
		 * Returns metadata about the order and positions. Intended for use in tracking code. See
		 * ConfigboxViewRecord::$orderMetaData
		 * @returns {object}
		 */
		getOrderMetaData: function() {

			const tag = cbj('.kenedo-view.view-record #order-meta-data');

			// Let it be in case there is none
			if (tag.length === 0) {
				throw('Cannot find order meta data script tag in view record. The template may need an update, compare with original template of view \'record\'.');
			}

			// Get the data as array of objects
			return JSON.parse(tag.text());

		}

	};

	return module;

});
