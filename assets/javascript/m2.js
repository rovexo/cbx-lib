/**
 * @module configbox/m2
 */
define(['cbj', 'configbox/configurator', 'configbox/server'], function(cbj, configurator, server) {

	"use strict";

	/**
	 * How long after a change in the configurator ConfigBox may still be about to send it. Covers
	 * the text-box/textarea debounce (400 ms in configbox/questions) plus a little slack, so a
	 * customer who types and submits immediately is not overtaken by their own submit.
	 */
	const SETTLE_MS = 600;

	/** How often a held submit re-checks whether ConfigBox has settled. */
	const RETRY_MS = 100;

	/** Selection round-trips started but not yet answered (serverRequestSent/serverResponseReceived). */
	let requestsInFlight = 0;

	/** Timestamp until which an observed change may still turn into a request that has not started yet. */
	let changedUntil = 0;

	/** The add-to-cart form whose submit is being held until ConfigBox settles. */
	let heldSubmitForm = null;

	let retryTimeout = null;

	/**
	 * @exports configbox/m2
	 */
	var module = {

		loadConfigurator: function() {

			var view = cbj('.view-m2configurator');

			var data = {
				"configInfo": view.data('config-info'),
				"taxRate": view.data('tax-rate'),
			};

			// We hide the price box and make it visible again when privateMethods.setMagento2Total() is done
			cbj('.price-box').css('visibility', 'hidden'); 

			server.injectHtml(view, 'm2configurator', 'getConfiguratorHtml', data, privateMethods.onConfiguratorLoaded);

		}

	};

	var privateMethods = {

		onConfiguratorLoaded: function() {

			// A question of this product is the quantity ordered: Magento's own field would contradict it. Done
			// here, not in the page Magento renders - that one may come from its page cache.
			if (configurator.getConfiguratorData('hasQuantityQuestion')) {
				cbj('.box-tocart .field.qty').hide();
			}

			// Updates the M2 price box on selection changes
			cbj(document).on('cbPricingChange', privateMethods.updateMagento2Total);

			// Sets the m2 price box pricing on load
			privateMethods.setMagento2Total();

			// This event indicates that the configurator page is ready to go
			cbj(document).trigger('cbConfiguratorInjected');

			privateMethods.initMagento2Validation();
			privateMethods.initSubmitGuard();
			privateMethods.loadVisualization();
		},

		/**
		 * Keeps Magento's add-to-cart from overtaking ConfigBox.
		 *
		 * A selection reaches the cart position through a server round-trip, while the widget shows it
		 * as chosen straight away. Magento's add-to-cart handler builds the cart option from the
		 * STORED position (see the M2 module's Plugin\Quote::beforeAddProduct), so a customer who picks
		 * an answer and submits at once would cart the PREVIOUS configuration — wrong line text, wrong
		 * price — and one who types into a text question and submits within the debounce would be told
		 * the question is unanswered.
		 *
		 * So ConfigBox is treated as "not settled" from the moment something changes in the
		 * configurator until its round-trip has been answered, and an add-to-cart submitted in that
		 * window is held (see initMagento2Validation) and repeated once it settles. Three signals,
		 * because a request does not exist yet at the moment of the change:
		 *
		 *   - a change in the configurator opens a SETTLE_MS window (covers the text debounce and the
		 *     module-load gap before the request is even sent),
		 *   - serverRequestSent / serverResponseReceived bracket the round-trip itself,
		 *   - ajaxStop resets the counter, so a failed or aborted request cannot hold a submit forever.
		 */
		initSubmitGuard: function() {

			// Any change inside the configurator may still become a request that has not started yet.
			cbj(document).on('input change', '.view-configuratorpage :input', function() {
				changedUntil = Date.now() + SETTLE_MS;
			});

			cbj(document).on('serverRequestSent', function() {
				requestsInFlight += 1;
				changedUntil = 0;
			});

			cbj(document).on('serverResponseReceived', function() {
				requestsInFlight = Math.max(0, requestsInFlight - 1);
			});

			// Floor: when ConfigBox's jQuery reports no activity at all, nothing can be in flight —
			// this is what keeps a failed request from holding a submit forever.
			cbj(document).on('ajaxStop', function() {
				requestsInFlight = 0;
			});

		},

		/** True while a configurator change is unsent or its round-trip is unanswered. */
		configboxIsSettling: function() {
			return (requestsInFlight > 0 || Date.now() < changedUntil || configurator.isSettled() === false);
		},

		/** Hold this submit and repeat it as soon as ConfigBox has settled. */
		holdSubmit: function(form) {

			heldSubmitForm = form;

			window.clearTimeout(retryTimeout);
			retryTimeout = window.setTimeout(privateMethods.releaseHeldSubmit, RETRY_MS);

		},

		releaseHeldSubmit: function() {

			if (!heldSubmitForm) {
				return;
			}

			if (privateMethods.configboxIsSettling()) {
				retryTimeout = window.setTimeout(privateMethods.releaseHeldSubmit, RETRY_MS);
				return;
			}

			const form = heldSubmitForm;
			heldSubmitForm = null;

			// configurator.js holds the same submit too (initDeferredPageNav clicks the button again on
			// ajaxStop). ajaxStop comes in the same turn as the last response, so that click always lands
			// before this timer, and Magento's add-to-cart widget then marks the button with its 'disabled'
			// class (catalog-add-to-cart.js disableAddToCartButton() - a class, not the property) while its
			// request runs. Repeating the submit here carted the configuration twice: two lines, two "You
			// added" messages. So a button already marked means the submit is on its way: stand down.
			const button = form.querySelector('[type="submit"]');
			if (button && (button.disabled || button.classList.contains('disabled'))) {
				return;
			}

			// Through Magento's jQuery, so its validation and add-to-cart handlers run as usual.
			window.require(['jquery'], function($) {
				$(form).trigger('submit');
			});

		},

		initMagento2Validation: function() {

			window.require(['jquery', 'mage/validation'], function($) {

				$.validator.addMethod(
					'configbox_m2_validation',
					function (value, element) {

						// A text answer still waiting for its typing delay goes out now, not after it:
						// the add-to-cart waits for it either way, this only makes the wait shorter.
						configurator.flushScheduledSelectionSends();

						// ConfigBox has not settled — hold this submit and repeat it when it has
						// (see initSubmitGuard), rather than carting a stale configuration.
						if (privateMethods.configboxIsSettling()) {
							privateMethods.holdSubmit(element.form);
							return false;
						}

						var missingSelections = configurator.getConfiguratorData('missingProductSelections');

						if (missingSelections.length === 0) {

							var questions = configurator.getConfiguratorData('questions');

							cbj.each(questions, function() {
								configurator.clearValidationError(this.id);
							});

							return true;
						}
						else {

							var shouldPageId = parseInt(missingSelections[0].pageId);

							if (shouldPageId !== configurator.getPageId()) {
								configurator.switchPage(shouldPageId, function() {
									// Timeout as workaround (questions may not have finished registration)
									window.setTimeout(function() {
										configurator.addValidationErrors(missingSelections);
									}, 100);

								});
							}
							else {
								configurator.addValidationErrors(missingSelections);
							}

							return false;
						}

					},
					'' // Empty validation response (for not showing M2's validation message)
				);

			});

		},

		/**
		 * For setting the price in the M2 price box (original price box does not include any CB prices)
		 */
		setMagento2Total: function() {

			let cartPositionId = configurator.getCartPositionId();
			server.makeRequest('m2configurator', 'getPricing', {"cartPositionId": cartPositionId})

				.done(function(pricing) {
					// No figure for a customer who may not see prices: the note (if any) where the price
					// box was. Magento renders the note itself in place of a ConfigBox product's price box
					// (Plugin\Pricing\PricesOnRequestRender), so usually there is no box left to fill.
					if (pricing && pricing.pricesHidden) {
						const box = cbj('.product-info-main .price-box');
						if (box.length) {
							box.replaceWith(cbj('<span class="cb-prices-on-request"></span>').text(pricing.note || ''));
						}
						return;
					}
					privateMethods.updateMagento2Total(null, pricing);
					cbj('.price-box').css('visibility', 'visible');
				});

		},

		/**
		 * @listens Event:cbPricingChange
		 * @param {Event} event
		 * @param {JsonResponses.configuratorUpdates.pricing} pricing
		 */
		updateMagento2Total: function(event, pricing) {

			// Selections of a customer who may not see prices carry no pricing block
			if (!pricing || !pricing.total) {
				return;
			}

			// Magento's price box shows the price of one. The component's totals cover the quantity, which a
			// question can set (drives_cart_quantity).
			const quantity = pricing.quantity > 1 ? pricing.quantity : 1;
			const price = pricing.total.price / quantity;
			const priceNet = pricing.total.priceNet / quantity;
			var optionId = cbj('.view-m2configurator').data('magento-option-id');
			var selectorPriceBox = '.price-box';

			window.require(['jquery'], function($)
			{

				var key = 'options[' + optionId + ']';

				var newPrice = {};

				newPrice[key] = {
					'oldPrice': {
						'amount': priceNet,
						'adjustments': []
					},
					'basePrice': {
						'amount': priceNet
					},
					'finalPrice': {
						'amount': price
					}
				};

				$(selectorPriceBox).trigger('updatePrice', newPrice);

			});

		},

		loadVisualization: function() {

			var configuratorView = cbj('.view-configuratorpage');
			var visView = cbj('.view-m2visualization');

			var data = {
				positionId: configuratorView.data('cart-position-id'),
				productId: configuratorView.data('product-id'),
				pageId: configuratorView.data('page-id')
			};

			server.injectHtml(visView, 'm2configurator', 'getVisualizationHtml', data, privateMethods.onVisualizationLoaded);

		}

	};

	return module;
});