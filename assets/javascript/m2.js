/**
 * @module configbox/m2
 */
define(['cbj', 'configbox/configurator', 'configbox/server', 'configbox/pageloader'], function(cbj, configurator, server, pageloader) {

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

	/** How long a submit waits for the questions' script, as a held click does on the other platforms. */
	const SCRIPT_LIMIT_MS = 10000;

	/** When the held submit began to wait for the questions' script. */
	let waitingSince = 0;

	/** Whether the press of the button being handled has already sent the unsaved answers again. */
	let resentForSubmit = false;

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

			// After a sign-in on the page (configbox/commerce2quotedialog): the person's own buying options
			document.addEventListener('cbFinishButtonsUpdated', privateMethods.onFinishButtonsUpdated);
			// jQuery event of configbox/loginModal
			cbj(document).on('cbLogin', privateMethods.renewFormKeys);

		}

	};

	var privateMethods = {

		/**
		 * Magento gives the session a new form key at every sign-in, so that the one in the forms on the page may be
		 * refused by Magento's own "Add to Cart". Which key counts is what the cookie says: Magento makes the cookie's
		 * key the session's at every request. That can be the old one - Magento's script sets a cookie for the host,
		 * the server one for the domain, and only the latter is replaced at a sign-in; the browser sends both and the
		 * first one wins. So the forms get the first one, as from Magento_PageCache/js/form-key-provider.
		 *
		 * @param {Event} event cbLogin
		 * @param {?Object} data The sign-in's answer, with csrfToken (name, value)
		 */
		renewFormKeys: function(event, data) {

			const token = data?.csrfToken;
			const cookie = document.cookie.split(';').map((pair) => pair.trim()).find((pair) => pair.startsWith('form_key='));
			const formKey = cookie?.slice('form_key='.length) || (token?.name === 'form_key' ? token.value : '');

			if (formKey) {
				document.querySelectorAll('input[name="form_key"]').forEach((input) => {
					input.value = formKey;
				});
			}

		},

		/**
		 * Brings ConfigBox's buying block of the product page (layout block cbx.product.buying, Rovexo_Cbx's
		 * product/view/buying.phtml) in line with the person signed in now: Magento's "Add to Cart" (shown for
		 * data-may-order="1", see configurator.css), "Add to a quote" and the sentence for somebody who may do
		 * neither. Found by data-cb-m2-buying, wherever a store placed it. The server refuses what does not apply
		 * anyway.
		 *
		 * @param {CustomEvent} event detail: mayOrder, mayQuote, needsLogin, blockedMessage
		 */
		onFinishButtonsUpdated: function(event) {

			const options = event.detail;
			const block = document.querySelector('[data-cb-m2-buying]');

			if (!options || !block) {
				return;
			}

			block.dataset.mayOrder = options.mayOrder ? '1' : '0';

			// Taken away by configbox/commerce2quotedialog where no quote applies; else shown, secondary beside
			// "Add to Cart" and the main button where there is no cart
			const quoteButton = block.querySelector('[data-cb-add-to-quote]');
			if (quoteButton) {
				const isBusy = quoteButton.classList.contains('is-busy');
				quoteButton.hidden = !options.mayQuote;
				quoteButton.className = options.mayOrder ? quoteButton.dataset.besideClass : quoteButton.dataset.aloneClass;
				quoteButton.classList.toggle('is-busy', isBusy);
			}

			const sentence = block.querySelector('.cb-m2-buying-blocked');
			if (sentence) {
				sentence.hidden = Boolean(options.mayOrder || options.mayQuote);
				sentence.firstElementChild.textContent = options.blockedMessage ?? '';
			}

		},

		onConfiguratorLoaded: function() {

			// A question of this product is the quantity ordered: Magento's own field would contradict it. Done
			// here, not in the page Magento renders - that one may come from its page cache.
			if (configurator.getConfiguratorData('hasQuantityQuestion')) {
				cbj('.box-tocart .field.qty').hide();
			}

			// Updates the M2 price box on selection changes
			cbj(document).on('cbPricingChange', privateMethods.updateMagento2Total);

			// A link opened another configuration (configbox/configurationlinks): its price, which no selection announced
			cbj(document).on('cbConfigurationLinkOpened', privateMethods.setMagento2Total);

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
		 * because a request does not exist yet at the moment of the change - and, before the questions' script has
		 * loaded, a fourth (earlyAnswersAreWaiting()):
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

			// cbSelectionRequestFailed: the round-trip ended without an answer
			cbj(document).on('serverResponseReceived cbSelectionRequestFailed', function() {
				requestsInFlight = Math.max(0, requestsInFlight - 1);
			});

			// Floor: when ConfigBox's jQuery reports no activity at all, nothing can be in flight —
			// this is what keeps a failed request from holding a submit forever.
			cbj(document).on('ajaxStop', function() {
				requestsInFlight = 0;
			});

			privateMethods.initEnterGuard();

		},

		/**
		 * Enter in a configurator field confirms the answer, as on the other platforms; it does not add the product to the cart.
		 *
		 * On Magento the configurator sits inside the add-to-cart form, so the browser takes Enter in a text field as a submit of
		 * that form (implicit submission) - a customer who confirms a note or an own value with Enter found the product in the cart,
		 * and the configuration closed with it. The browser still fires the field's change (the answer is saved); only the submit
		 * that comes from the same key press is stopped. It arrives within that key event, as a click on the form's first submit
		 * button or as a submit of the form, so a mark set on keydown and cleared after the event is enough.
		 */
		initEnterGuard: function() {

			let enterInField = false;

			document.addEventListener('keydown', function(event) {
				const field = event.target;
				if (event.key !== 'Enter' || event.isComposing || !(field instanceof HTMLInputElement)) {
					return;
				}
				if (!field.form || !field.closest('.view-configuratorpage') || ['submit', 'button', 'image', 'reset'].indexOf(field.type) !== -1) {
					return;
				}
				enterInField = true;
				window.setTimeout(function() {
					enterInField = false;
				}, 0);
			}, true);

			const stopImplicitSubmit = function(event) {
				if (!enterInField) {
					return;
				}
				const target = event.target;
				const isSubmit = (event.type === 'submit') || (target instanceof Element && target.closest('[type="submit"]') !== null);
				if (isSubmit) {
					enterInField = false;
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			};

			document.addEventListener('click', stopImplicitSubmit, true);
			document.addEventListener('submit', stopImplicitSubmit, true);

		},

		/**
		 * True while an answer given before the questions had bound their handlers still waits to be handed
		 * to them (configurator.replayEarlyEntries()). Where their script does not come nothing is carted -
		 * it would be the configuration without that answer - and the customer is told (releaseHeldSubmit()).
		 */
		earlyAnswersAreWaiting: function() {
			return (window.cbEarlyEntries || []).length > 0 && document.querySelector('.view-configuratorpage.questions-init-done') === null;
		},

		/** True while a configurator change is unsent or its round-trip is unanswered. */
		configboxIsSettling: function() {
			return (privateMethods.earlyAnswersAreWaiting() || requestsInFlight > 0 || Date.now() < changedUntil || configurator.isSettled() === false);
		},

		/** Hold this submit and repeat it as soon as ConfigBox has settled. */
		holdSubmit: function(form) {

			if (heldSubmitForm === null) {
				waitingSince = Date.now();
			}
			heldSubmitForm = form;
			privateMethods.showSubmitHeld(form, privateMethods.earlyAnswersAreWaiting());

			window.clearTimeout(retryTimeout);
			retryTimeout = window.setTimeout(privateMethods.releaseHeldSubmit, RETRY_MS);

		},

		/** The button shows that the press was taken; a note about an earlier one goes. */
		showSubmitHeld: function(form, held) {
			const button = form.querySelector('[type="submit"]');
			button?.classList.toggle('cb-is-waiting', held);
			button?.setAttribute('aria-busy', String(held));
			form.querySelector('.cb-not-carted')?.remove();
		},

		/** The questions' script did not come: the button is usable again and a note says nothing was carted. */
		giveSubmitBack: function(form) {
			privateMethods.showSubmitHeld(form, false);
			const text = document.querySelector('.view-m2configurator')?.dataset.notLoadedText;
			if (!text) {
				return;
			}
			const note = document.createElement('div');
			note.className = 'message error cb-not-carted';
			note.setAttribute('role', 'alert');
			const inner = document.createElement('div');
			inner.textContent = text;
			note.append(inner);
			const button = form.querySelector('[type="submit"]');
			(button?.closest('.actions') ?? button ?? form.lastElementChild).after(note);
		},

		releaseHeldSubmit: function() {

			if (!heldSubmitForm) {
				return;
			}

			if (privateMethods.earlyAnswersAreWaiting() && Date.now() - waitingSince > SCRIPT_LIMIT_MS) {
				const unsentForm = heldSubmitForm;
				heldSubmitForm = null;
				privateMethods.giveSubmitBack(unsentForm);
				return;
			}

			if (privateMethods.configboxIsSettling()) {
				retryTimeout = window.setTimeout(privateMethods.releaseHeldSubmit, RETRY_MS);
				return;
			}

			const form = heldSubmitForm;
			heldSubmitForm = null;
			privateMethods.showSubmitHeld(form, false);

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

						// The server does not have what the screen shows: Magento would cart another
						// configuration, at another price. One more try, then the customer is told.
						if (configurator.hasUnsavedSelections()) {
							if (resentForSubmit === false) {
								resentForSubmit = true;
								configurator.resendUnsavedSelections();
								privateMethods.holdSubmit(element.form);
								return false;
							}
							resentForSubmit = false;
							configurator.reportUnsavedSelections();
							return false;
						}
						resentForSubmit = false;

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

			// Selections of a customer who may not see prices carry no pricing block, those of a product that
			// shows its recurring price only a total without the regular one
			if (!pricing || !pricing.total || pricing.total.price === undefined) {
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

				// A choice changed the total: say it, as the price bar does on the other platforms (WCAG 4.1.3).
				// Magento's price box is no live region. Not on loading the page (no event).
				if (event) {
					window.setTimeout(privateMethods.announceMagento2Total, 0);
				}

			});

		},

		/** The total last announced, so that an unchanged one is not said again */
		announcedTotal: null,

		/**
		 * Tells a screen reader the total that Magento's price box now shows. The sentence is the view's
		 * data-total-announcement (KText PRICEBAR_TOTAL_ANNOUNCEMENT, %s is the amount).
		 */
		announceMagento2Total: function() {
			const view = document.querySelector('.view-m2configurator[data-total-announcement]');
			const total = document.querySelector('.product-info-main .price-box .price')?.textContent.trim() ?? '';
			if (!view || !total || total === privateMethods.announcedTotal) {
				return;
			}
			privateMethods.announcedTotal = total;
			pageloader.announce(view.dataset.totalAnnouncement.replace('%s', () => total));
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