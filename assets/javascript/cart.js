/* global alert, console, define, cbrequire: false */
/* jshint -W116 */

/**
 * @module configbox/cart
 */
define(['cbj', 'bootstrap'], function(cbj, bootstrap) {

	"use strict";

	// noinspection UnnecessaryLocalVariableJS
	/**
	 * @exports configbox/cart
	 */
	let module = {

		/** Guard so the document-delegated link handlers bind once, however many views call in. */
		linkTasksInitialized: false,

		/**
		 * Intercepts the cart LINK tasks - the Buy link and the cart's Remove/Change/Copy links -
		 * and drives them over the envelope endpoints instead of the legacy redirect flow
		 * (contract §8: the endpoint answers data, the client navigates). Links are matched by the
		 * task name in their href, not by CSS class, so customization templates carrying their own
		 * markup keep working as long as the link still names the task. The legacy redirect tasks
		 * stay reachable for JS-off browsers and log a deprecation when hit.
		 */
		initLinkTasks: function() {

			if (module.linkTasksInitialized) {
				return;
			}
			module.linkTasksInitialized = true;

			const idFromHref = function(href, name) {
				const match = new RegExp('[?&]' + name + '=(\\d+)').exec(href || '');
				return match ? parseInt(match[1], 10) : 0;
			};

			const handle = function(event, task, data, navigate) {
				event.preventDefault();
				cbrequire(['configbox/server'], function(server) {
					server.request('cart', task, data).then(function(response) {
						if (!response.ok) {
							window.alert(response.errors.join('\n'));
							return;
						}
						navigate(response);
					});
				});
			};

			cbj(document).on('click', 'a[href*="task=addProductToCart"]', function(event) {
				handle(event, 'addProductToCart',
					{ prod_id: idFromHref(cbj(this).attr('href'), 'prod_id') },
					function(response) { window.location.href = response.data.redirectUrl; });
			});

			cbj(document).on('click', 'a[href*="task=removeCartPosition"]', function(event) {
				handle(event, 'removePosition',
					{ cart_position_id: idFromHref(cbj(this).attr('href'), 'cart_position_id') },
					function() { window.location.reload(); });
			});

			cbj(document).on('click', 'a[href*="task=editCartPosition"]', function(event) {
				handle(event, 'editPosition',
					{ cart_position_id: idFromHref(cbj(this).attr('href'), 'cart_position_id') },
					function(response) { window.location.href = response.data.configuratorUrl; });
			});

			cbj(document).on('click', 'a[href*="task=copyCartPosition"]', function(event) {
				handle(event, 'copyPosition',
					{ cart_position_id: idFromHref(cbj(this).attr('href'), 'cart_position_id') },
					function(response) { window.location.href = response.data.configuratorUrl; });
			});

		},

		initCartPage: function() {

			module.initLinkTasks();

			cbj(document).on('click', '.view-cart .trigger-edit-quantity', function() {
				const row = cbj(this).closest('.position-row');
				row.find('.trigger-edit-quantity').hide();
				row.find('.trigger-remove-position').hide();
				row.find('.position-quantity').hide();
				row.find('.quantity-edit-wrapper').show();
				row.find('.quantity-edit-box').focus().select();
			});

			cbj(document).on('click', '.view-cart .trigger-cancel-quantity-edit', function() {
				const row = cbj(this).closest('.position-row');
				row.find('.trigger-edit-quantity').show();
				row.find('.trigger-remove-position').show();
				row.find('.position-quantity').show();
				row.find('.quantity-edit-wrapper').hide();
			});

			cbj(document).on('keyup', '.view-cart .quantity-edit-box', function(event) {
				if (event.which === 13) {
					cbj(this).closest('.position-row').find('.trigger-store-quantity').click();
				}
			});

			cbj(document).on('click', '.view-cart .trigger-store-quantity', function() {

				let btn = cbj(this);

				let row = btn.closest('.position-row');
				let qtyNew = row.find('.quantity-edit-box').val();
				let positionId = row.data('position-id');

				// NOTE: a plain callback, NOT an async one. RequireJS never invokes an `async function`
				// passed as the module callback — it just silently does nothing, no error anywhere, and
				// the control looks broken for no visible reason. Verified on this very handler: with
				// `async` the callback never ran; the same call with a plain function ran immediately.
				// Do the awaiting inside, never in the callback's own signature.
				cbrequire(['configbox/server'], function(server) {
					module.storeQuantity(server, btn, positionId, qtyNew);
				});

			});

			cbj(document).on('click', '.view-cart .trigger-show-position-details', function() {
				let row = cbj(this).closest('.position-row');
				let positionId = row.data('position-id');
				let modal = new bootstrap.Modal(cbj('#cart-position-' + positionId + ' .modal').get(0));
				if (modal) {
					modal.show();
				}
			});

			cbj(document).on('click', '.view-cart .trigger-close-modal', function() {
				let btn = cbj(this);
				let modal = bootstrap.Modal.getInstance(btn.closest('.modal').get(0));
				if (modal) {
					modal.hide();
				}
			});

			cbj(document).on('click', '.trigger-checkout-cart', function(event) {

				event.preventDefault();

				cbj('.cart-buttons').slideUp();

				cbj('.button-copy-product, .button-edit-product, .button-remove-product, .trigger-edit-quantity, .trigger-remove-position').hide();


				let cartId = cbj(this).closest('.view-cart').data('cart-id');

				cbrequire(['configbox/server'], function(server) {

					server.checkoutCart(cartId)

						.done(function(response) {

							if (response.errors.length !== 0) {
								alert(response.errors.join("\n"));
								return;
							}

							cbj('.wrapper-checkout-view').load(response.checkoutViewUrl + ' .kenedo-view.view-checkout', function() {

								cbj(document).trigger('cbViewInjected');

								cbj('html, body').animate({
									scrollTop: cbj('.wrapper-checkout-view').offset().top - 50
								}, 1000);

							});

						});

				});

			});

		},

		/**
		 * Stores a cart line's new quantity, then refreshes the summary.
		 *
		 * A method rather than an inline callback so the awaiting happens somewhere RequireJS is not
		 * looking — see the note at the call site about async module callbacks never running.
		 *
		 * @param {Object} server      the configbox/server module
		 * @param {Object} btn         the clicked jQuery element, for locating the view to refresh
		 * @param {number} positionId
		 * @param {string|number} quantity
		 * @returns {Promise<void>}
		 */
		storeQuantity: async function(server, btn, positionId, quantity) {

			const response = await server.updateCartPositionQuantity(positionId, quantity);

			if (!response.ok) {
				alert(response.errors.join("\n"));
				return;
			}

			// The endpoint answers with the new totals, but the summary block is server-rendered
			// markup with its own layout, so re-fetching it stays the cheapest way to show them.
			const urlSummary = btn.closest('.view-cart').data('url-cart-summary');

			// commerce_figures: the cart page's own figures (with Commerce on, taxed for the customer's
			// default address), not the classic checkout's
			const summaryUrl = `${urlSummary}${urlSummary.includes('?') ? '&' : '?'}commerce_figures=1`;
			btn.closest('.view-cart').find('.wrapper-cart-summary').load(summaryUrl, function() {
				cbj(document).trigger('cbViewInjected');
			});

		},

		initCartPageEach: function() {

			// The post-payment resume (payments docs §15): the server stamped the checkout fragment
			// URL because the session's order awaits a fresh payment after a dead attempt. Reopen
			// the checkout exactly where the customer left it — address saved, selections stored —
			// so retrying or switching the payment method is the same one screen it always was.
			const cartView = cbj('.view-cart[data-resume-checkout-url]').first();
			if (cartView.length && !cartView.data('resume-checkout-loaded')) {
				cartView.data('resume-checkout-loaded', true);
				cbj('.wrapper-checkout-view').load(cartView.data('resume-checkout-url') + ' .kenedo-view.view-checkout', function() {
					cbj(document).trigger('cbViewInjected');
				});
			}

			const options = {
				trigger 	: 'focus',
				delay		: 200,
				html		: true,
				customClass	: 'cb-popover'
			};
			const popoverTriggerList = document.querySelectorAll('*[data-toggle=popover]');
			popoverTriggerList.forEach(function(trigger) {
				if (!trigger.dataset.bsContent) {
					options.content = trigger.dataset.content;
				}
				new bootstrap.Popover(trigger, options);
			});
		}

	};

	return module;

});