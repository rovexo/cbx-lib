/* global define, cbrequire: false */

/**
 * @module configbox/cart
 *
 * The cart page: the cart tasks of links and buttons (Buy, Change, Copy, Remove), the quantity stepper of each
 * line, the phone's bottom bar and the classic checkout, which opens under the lines while the summary card
 * stays beside it.
 *
 * Nothing moves on interaction: a quantity change keeps every box where it is - the figures are dimmed
 * while they are priced again and then exchanged in place (the parts marked data-cart-swap, and the
 * summary's figures); an opened list of selections stays open. Opening the checkout hides the cart's
 * controls with visibility, not by taking them out, so the lines keep their height.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/** How long the stepper waits for more clicks before it stores the quantity (ms) */
	const STEP_SETTLE = 450;

	/** Where the total is kept across the reload after a sign-in over the cart (this tab only) */
	const TOTAL_KEY = 'cbx-cart-total-before-sign-in';

	/** How long a removed line can be brought back with Undo before the removal is sent (ms) */
	const UNDO_WINDOW = 5000;

	/**
	 * Says what went wrong in the page's dialog (views/cart/tmpl/dialogs.php); where the page has none - the
	 * link tasks also serve product lists - in the browser's.
	 *
	 * @param {string[]} errors
	 */
	function showErrors(errors) {
		const text = errors.join('\n');
		cbrequire(['configbox/dialog'], function(dialog) {
			dialog.open('cb-dialog-error', text).catch(function() {
				window.alert(text);
			});
		});
	}

	/**
	 * @param {string} href
	 * @param {string} name
	 * @returns {number} The id the link names in its query string
	 */
	function idFromHref(href, name) {
		const match = new RegExp('[?&]' + name + '=(\\d+)').exec(href || '');
		return match ? parseInt(match[1], 10) : 0;
	}

	/**
	 * The answer of a cart task, also where the request never reached the server (no connection).
	 *
	 * @param {Promise<CbResponse>} request
	 * @param {HTMLElement} view the cart view
	 * @returns {Promise<CbResponse|{ok: boolean, errors: string[]}>}
	 */
	async function answerOf(request, view) {
		try {
			return await request;
		}
		catch (error) {
			return { ok: false, errors: [view.dataset.textFailed] };
		}
	}

	/**
	 * @exports configbox/cart
	 */
	const module = {

		/** Guard so the document-delegated link handlers bind once, however many views call in. */
		linkTasksInitialized: false,

		/** @type {?HTMLElement} The Buy button or link whose product is on its way to the cart */
		busyBuyControl: null,

		/** Per cart line: the timer that stores a stepped quantity, and the number of the latest request */
		quantityTimers: {},
		quantityRequests: {},

		/**
		 * Lines removed and still waiting for their Undo moment to pass, by position id: {timer, line}.
		 * @type {Object<number, {timer: number, line: HTMLElement, undo: HTMLElement}>}
		 */
		pendingRemovals: {},

		/**
		 * Removals on their way to the server, by position id.
		 * @type {Object<number, Promise<boolean>>}
		 */
		removalsInFlight: {},

		/** The number of the latest request for the cart's figures (refreshFigures) */
		figuresRequest: 0,

		/** The tab's title as the page came, for the way back from the checkout */
		cartTitle: '',

		/**
		 * Intercepts the cart tasks of links and forms - the Buy button, the cart's Change link and its Copy
		 * and Remove buttons - and drives them over the envelope endpoints instead of the page flow
		 * (contract §8: the endpoint answers data, the client navigates). They are matched by the task name
		 * in their href or form action, not by CSS class, so customization templates carrying their own markup
		 * keep working as long as they still name the task. Without JavaScript the forms post as they are.
		 *
		 * The link or button is busy (dimmed, not pressable) until the page moves on.
		 */
		initLinkTasks: function() {

			if (module.linkTasksInitialized) {
				return;
			}
			module.linkTasksInitialized = true;

			const handle = async function(event, control, task, data, navigate) {
				event.preventDefault();
				if (control.classList.contains('is-busy')) {
					return;
				}
				control.classList.add('is-busy');
				control.setAttribute('aria-busy', 'true');

				const response = await server.request('cart', task, data);

				if (!response.ok) {
					control.classList.remove('is-busy');
					control.removeAttribute('aria-busy');
					showErrors(response.errors);
					return;
				}
				navigate(response);
			};

			const toConfigurator = function(response) {
				window.location.href = response.data.configuratorUrl;
			};

			// "Buy" is a POST form with the form token, so it works without JavaScript too (the task then
			// redirects). Here it goes the envelope's way, the button busy until the next page is there -
			// it cannot put the product in the cart twice. The button may stand outside its form (the
			// description's Buy on the product page), so it is asked of the event.
			cbj(document).on('submit', 'form[action*="task=addProductToCart"]', function(event) {
				event.preventDefault();
				module.buy(event.originalEvent?.submitter ?? this.querySelector('[type="submit"]') ?? this, this.getAttribute('action'));
			});

			// A link a customization still has: the task refuses a GET, so it only works from here
			cbj(document).on('click', 'a[href*="task=addProductToCart"]', function(event) {
				event.preventDefault();
				module.buy(this, this.getAttribute('href'));
			});

			// Back from the cart, the browser may show this page as it was left: busy.
			window.addEventListener('pageshow', function(event) {
				if (event.persisted && module.busyBuyControl) {
					module.setBuyBusy(module.busyBuyControl, false);
				}
			});

			// Remove: the line gives way to "<Product> removed. Undo" (removeLine)
			cbj(document).on('submit', 'form[action*="task=removeCartPosition"]', function(event) {
				event.preventDefault();
				module.removeLine(this.closest('.cb-cart-line'), idFromHref(this.getAttribute('action'), 'cart_position_id'));
			});

			cbj(document).on('click', 'a[href*="task=removeCartPosition"]', function(event) {
				event.preventDefault();
				module.removeLine(this.closest('.cb-cart-line'), idFromHref(this.getAttribute('href'), 'cart_position_id'));
			});

			cbj(document).on('click', 'a[href*="task=editCartPosition"]', function(event) {
				handle(event, this, 'editPosition',
					{ cart_position_id: idFromHref(this.getAttribute('href'), 'cart_position_id'), page_id: idFromHref(this.getAttribute('href'), 'page_id') }, toConfigurator);
			});

			cbj(document).on('submit', 'form[action*="task=copyCartPosition"]', function(event) {
				handle(event, this.querySelector('[type="submit"]') ?? this, 'copyPosition',
					{ cart_position_id: idFromHref(this.getAttribute('action'), 'cart_position_id') }, toConfigurator);
			});

			cbj(document).on('click', 'a[href*="task=copyCartPosition"]', function(event) {
				handle(event, this, 'copyPosition',
					{ cart_position_id: idFromHref(this.getAttribute('href'), 'cart_position_id') }, toConfigurator);
			});

		},

		/**
		 * Puts a product in the cart and goes where the answer says: the cart, or the configurator when a
		 * choice is missing.
		 *
		 * @param {HTMLElement} control The button or link, busy until the next page is there
		 * @param {string} url The address it names; the product's id is taken from it
		 * @returns {Promise<void>}
		 */
		buy: async function(control, url) {

			if (control.classList.contains('is-busy')) {
				return;
			}

			module.setBuyBusy(control, true);

			try {
				const response = await server.request('cart', 'addProductToCart', { prod_id: idFromHref(url, 'prod_id') });

				if (response.ok) {
					window.location.href = response.data.redirectUrl;
					return;
				}

				module.setBuyBusy(control, false);
				showErrors(response.errors);
			}
			catch (error) {
				module.setBuyBusy(control, false);
				throw error;
			}
		},

		/**
		 * @param {HTMLElement} control
		 * @param {boolean} busy
		 */
		setBuyBusy: function(control, busy) {
			control.classList.toggle('is-busy', busy);
			control.setAttribute('aria-disabled', busy ? 'true' : 'false');
			module.busyBuyControl = busy ? control : null;
		},

		initCartPage: function() {

			module.initLinkTasks();

			// The component's view (the host's body carries view-cart too)
			const view = document.querySelector('.cb-content.view-cart');
			module.cartTitle = document.title;

			// The stepper: − and + change the number at once and store it once the clicks settle
			cbj(document).on('click', '.view-cart .cb-cart-stepper .trigger-step-down, .view-cart .cb-cart-stepper .trigger-step-up', function() {
				const input = this.closest('.cb-cart-stepper').querySelector('.cb-cart-quantity');
				module.stepQuantity(input, this.classList.contains('trigger-step-up') ? 1 : -1);
			});

			// Typed: stored when the field is left or Enter is pressed - if it is a quantity the line can take
			cbj(document).on('change', '.view-cart .cb-cart-quantity', function() {
				module.takeTypedQuantity(this);
			});

			cbj(document).on('keydown', '.view-cart .cb-cart-quantity', function(event) {
				if (event.key === 'Enter') {
					event.preventDefault();
					module.takeTypedQuantity(this);
				}
				else if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
					event.preventDefault();
					module.stepQuantity(this, event.key === 'ArrowUp' ? 1 : -1);
				}
			});

			cbj(document).on('click', '.view-cart .trigger-checkout-cart', function(event) {
				event.preventDefault();
				module.openCheckout(this);
			});

			cbj(document).on('click', '.view-cart .trigger-undo-remove', function() {
				module.undoRemoval(parseInt(this.closest('.cb-cart-line').dataset.positionId, 10));
			});

			// While a removal waits for its Undo moment or is on its way, the cart on the server still has the line:
			// anything that leaves the page or reads the cart waits until the removals are in (the click is repeated
			// then) - and is dropped where one was refused: the line is back, and the dialog says why.
			document.addEventListener('click', function(event) {
				const control = event.target.closest?.('.cb-content.view-cart a[href], .cb-content.view-cart button[type="submit"]');
				if (!control || !module.hasPendingRemovals() || control.closest('form[action*="task=removeCartPosition"]')) {
					return;
				}
				event.preventDefault();
				event.stopImmediatePropagation();
				module.flushRemovals().then(function(removed) {
					if (removed) {
						control.click();
					}
				});
			}, true);

			// Leaving the page some other way (closing it, the address bar): the removals go with the last request
			window.addEventListener('pagehide', function() {
				module.sendRemovalsOnLeave();
			});

			// Back and Forward between the cart and its classic checkout (openCheckout adds the entry). Back
			// reloads the cart: the checkout's order record holds the cart until the cart page lets it go.
			window.addEventListener('popstate', function(event) {
				const opened = view?.classList.contains('is-checking-out');
				if (event.state?.cbCartCheckout && !opened) {
					const button = view?.querySelector('.cb-cart-summary-card .trigger-checkout-cart');
					if (button) {
						module.openCheckout(button, true);
					}
				}
				else if (!event.state?.cbCartCheckout && opened) {
					// After the event: a reload from inside it reloads the entry being left, which opens the
					// checkout again
					window.setTimeout(function() { window.location.reload(); }, 0);
				}
			});

			// A reload in the checkout, or Back and Forward to it: the checkout opens again. Not for a click on a
			// link to the cart (the site's "Cart", the same address): the browser may keep the entry's state there.
			const arrival = window.performance.getEntriesByType?.('navigation')[0]?.type;
			if (window.history.state?.cbCartCheckout && arrival !== 'reload' && arrival !== 'back_forward') {
				window.history.replaceState(null, '');
			}
			if (window.history.state?.cbCartCheckout) {
				const button = view?.querySelector('.cb-cart-summary-card .trigger-checkout-cart');
				if (button) {
					module.openCheckout(button, true);
				}
			}

			if (view) {
				module.initPhoneBar(view);
				module.sayTotalChanged(view);
			}

			// "Already have an account? Sign in": over the cart, which then opens again as the customer's
			cbj(document).on('click', '.view-cart [data-cb-cart-sign-in]', function(event) {
				module.onSignIn(event, this, function() {
					module.keepTotal(view);
					window.location.reload();
				});
			});

			// Signed in inside the dialog "Save your cart" (configbox/saveorder), which is closed now
			document.addEventListener('cbCartSignedIn', () => {
				const view = document.querySelector('.view-cart');
				if (view) {
					module.keepTotal(view);
					window.location.reload();
				}
			});

			// A way out the store wants a sign-in before: sign in, then on to where the button leads
			cbj(document).on('click', '.view-cart [data-cb-sign-in-first]', function(event) {
				module.onSignIn(event, this, () => {
					window.location.assign(this.href);
				});
			});

		},

		/**
		 * Opens the sign-in over the cart; the link is busy until it is there. A click with a modifier key goes to the
		 * link's own page.
		 * @param {Event} event
		 * @param {HTMLElement} link
		 * @param {function(): void} onSignedIn
		 */
		onSignIn: function(event, link, onSignedIn) {

			if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
				return;
			}

			event.preventDefault();

			if (link.getAttribute('aria-busy') === 'true') {
				return;
			}

			const setBusy = (busy) => {
				link.classList.toggle('is-busy', busy);
				link.setAttribute('aria-busy', busy ? 'true' : 'false');
			};

			setBusy(true);

			const signIn = async (loginModal) => {

				// The dialog has the attention once it is open
				if (await loginModal.ensureLoggedIn({onOpen: () => setBusy(false)})) {
					setBusy(true);
					onSignedIn();
					return;
				}

				setBusy(false);
				link.focus();
			};

			// RequireJS never calls an async function: it takes plain ones for callbacks only
			cbrequire(['configbox/loginModal'], (loginModal) => {
				signIn(loginModal);
			}, () => {
				window.location.assign(link.href);
			});
		},

		/**
		 * Remembers the total across the reload after a sign-in.
		 * @param {HTMLElement} view
		 */
		keepTotal: function(view) {
			try {
				window.sessionStorage.setItem(TOTAL_KEY, view.querySelector('.grand-total .item-price:last-child')?.textContent.trim() ?? '');
			}
			catch (error) {
				// No storage, no sentence
			}
		},

		/**
		 * After a sign-in over the cart: says so where the account has another total than the visitor had.
		 * @param {HTMLElement} view
		 */
		sayTotalChanged: function(view) {

			let before = '';

			try {
				before = window.sessionStorage.getItem(TOTAL_KEY) ?? '';
				window.sessionStorage.removeItem(TOTAL_KEY);
			}
			catch (error) {
				return;
			}

			const total = view.querySelector('.grand-total .item-price:last-child')?.textContent.trim() ?? '';
			const card = view.querySelector('.wrapper-cart-summary');

			if (before === '' || total === before || !card || !view.dataset.textPricesChanged) {
				return;
			}

			const notice = document.createElement('p');
			notice.className = 'cb-notice cb-cart-prices-changed';
			notice.setAttribute('role', 'status');
			card.before(notice);
			notice.textContent = view.dataset.textPricesChanged;
		},

		/**
		 * @param {HTMLInputElement} input a line's quantity field
		 * @returns {number} The largest quantity the line takes (views/cart/tmpl/positions.php, data-max)
		 */
		getMaximum: function(input) {
			return parseInt(input.dataset.max, 10) || 1;
		},

		/**
		 * @param {HTMLInputElement} input
		 * @returns {number|null} The typed quantity, or null when it is no whole number from 1 to the maximum
		 */
		readQuantity: function(input) {
			const value = input.value.trim();
			if (!/^\d{1,10}$/.test(value)) {
				return null;
			}
			const quantity = parseInt(value, 10);
			return (quantity >= 1 && quantity <= module.getMaximum(input)) ? quantity : null;
		},

		/**
		 * One more or one fewer (the buttons, ArrowUp and ArrowDown), within 1 and the maximum; stored once the
		 * steps settle.
		 *
		 * @param {HTMLInputElement} input
		 * @param {number} step 1 or -1
		 */
		stepQuantity: function(input, step) {
			const current = module.readQuantity(input) ?? parseInt(input.dataset.storedQuantity, 10);
			const next = Math.min(module.getMaximum(input), Math.max(1, current + step));
			input.value = String(next);
			module.setQuantityError(input, '');
			module.syncStepper(input);
			module.scheduleQuantity(input, STEP_SETTLE);
		},

		/**
		 * A typed quantity: stored if the line can take it; otherwise the field says the range, goes back to
		 * the stored quantity, and nothing is sent.
		 *
		 * @param {HTMLInputElement} input
		 */
		takeTypedQuantity: function(input) {
			if (module.readQuantity(input) === null) {
				window.clearTimeout(module.quantityTimers[parseInt(input.closest('.cb-cart-line').dataset.positionId, 10)]);
				input.value = input.dataset.storedQuantity;
				module.syncStepper(input);
				module.setQuantityError(input, input.dataset.rangeMessage);
				return;
			}
			// The stored quantity once more (the field left after a refused one): the message stays
			if (module.readQuantity(input) !== parseInt(input.dataset.storedQuantity, 10)) {
				module.setQuantityError(input, '');
				module.scheduleQuantity(input, 0);
			}
		},

		/**
		 * Shows or clears the message under a line's stepper (its place is kept: cb-error-text; a live region, so it
		 * is read out). The field is not marked invalid: it has its valid quantity back already, the message says
		 * why the typed one was not taken.
		 *
		 * @param {HTMLInputElement} input
		 * @param {string} message '' to clear it
		 */
		setQuantityError: function(input, message) {
			const error = document.getElementById(input.id + '-error');
			if (!error) {
				return;
			}
			error.textContent = message;
			if (message !== '') {
				input.setAttribute('aria-describedby', error.id);
			}
			else {
				input.removeAttribute('aria-describedby');
			}
		},

		/**
		 * @param {HTMLInputElement} input a line's quantity field
		 */
		syncStepper: function(input) {
			const stepper = input.closest('.cb-cart-stepper');
			const quantity = module.readQuantity(input) ?? parseInt(input.dataset.storedQuantity, 10);
			stepper.querySelector('.trigger-step-down').disabled = quantity <= 1;
			stepper.querySelector('.trigger-step-up').disabled = quantity >= module.getMaximum(input);
		},

		/**
		 * Stores a line's quantity after the given delay, unless another change comes first.
		 *
		 * @param {HTMLInputElement} input
		 * @param {number} delay ms
		 */
		scheduleQuantity: function(input, delay) {
			const line = input.closest('.cb-cart-line');
			const positionId = parseInt(line.dataset.positionId, 10);

			window.clearTimeout(module.quantityTimers[positionId]);
			module.quantityTimers[positionId] = window.setTimeout(function() {
				module.storeQuantity(input, positionId);
			}, delay);
		},

		/**
		 * Stores a cart line's new quantity, then puts the new figures in place.
		 *
		 * While it is stored, the line's figures and the summary are dimmed (aria-busy) and the stepper stays
		 * usable: a newer change simply overtakes this one, and only the latest answer is shown. A refused
		 * quantity goes back to the stored one and the line says why.
		 *
		 * NOTE: called from a timer, never as a RequireJS module callback - RequireJS never invokes an `async
		 * function` passed as the module callback (it silently does nothing).
		 *
		 * @param {HTMLInputElement} input
		 * @param {number} positionId
		 * @returns {Promise<void>}
		 */
		storeQuantity: async function(input, positionId) {

			const view = input.closest('.view-cart');
			const line = input.closest('.cb-cart-line');
			const quantity = module.readQuantity(input);
			const stored = parseInt(input.dataset.storedQuantity, 10);

			if (quantity === null || quantity === stored) {
				return;
			}

			const requestNumber = (module.quantityRequests[positionId] || 0) + 1;
			module.quantityRequests[positionId] = requestNumber;

			const busy = [line.querySelector('.cb-cart-line-head'), view.querySelector('.wrapper-cart-summary')].filter(Boolean);
			busy.forEach((element) => element.setAttribute('aria-busy', 'true'));

			// The figures that come back must not still count a line removed a moment ago
			await module.flushRemovals();

			const response = await answerOf(server.updateCartPositionQuantity(positionId, quantity), view);

			if (requestNumber !== module.quantityRequests[positionId]) {
				return;
			}

			if (!response.ok) {
				busy.forEach((element) => element.removeAttribute('aria-busy'));
				input.value = String(stored);
				module.syncStepper(input);
				module.setQuantityError(input, response.errors.join(' '));
				return;
			}

			input.dataset.storedQuantity = String(response.data.quantity ?? quantity);

			await module.refreshFigures(view);

			if (requestNumber !== module.quantityRequests[positionId]) {
				return;
			}

			busy.forEach((element) => element.removeAttribute('aria-busy'));
		},

		/**
		 * Asks for the cart's figures rendered and puts them in place (swapFigures). The endpoint answers with
		 * the new totals, but the figures are server-rendered markup (price formatting, tax rows, the Commerce
		 * preview). commerce_figures: the cart page's own figures (with Commerce on, taxed for the customer's
		 * default address), not the classic checkout's.
		 *
		 * Only the latest request's answer is shown: an earlier one, answered later, would bring old figures back.
		 *
		 * @param {HTMLElement} view
		 * @returns {Promise<void>}
		 */
		refreshFigures: async function(view) {
			const requestNumber = ++module.figuresRequest;
			let html = '';
			try {
				html = await server.fetchHtml('cart', 'reloadCartSummary', { commerce_figures: 1, part: 'lines' });
			}
			catch (error) {
				html = '';
			}
			if (requestNumber === module.figuresRequest) {
				module.swapFigures(view, String(html));
			}
		},

		/**
		 * Puts the freshly rendered figures in place: every [data-cart-swap] part, the summary and the phone
		 * bar's total. The quantity fields stay as they are (the visitor may be in one) and take the range the
		 * server now gives. Nothing else of the page is touched.
		 *
		 * @param {HTMLElement} view the cart view
		 * @param {string} html cart::reloadCartSummary's answer (template refresh)
		 */
		swapFigures: function(view, html) {

			if (html.trim() === '') {
				return;
			}

			const fresh = document.createElement('div');
			fresh.innerHTML = html;

			fresh.querySelectorAll('[data-cart-swap]').forEach(function(part) {
				const current = view.querySelector(`[data-cart-swap="${part.dataset.cartSwap}"]`);
				current?.replaceWith(part);
			});

			fresh.querySelectorAll('.cb-cart-quantity').forEach(function(field) {
				const current = document.getElementById(field.id);
				if (current) {
					current.dataset.max = field.dataset.max;
					current.dataset.rangeMessage = field.dataset.rangeMessage;
					module.syncStepper(current);
				}
			});

			const summary = fresh.querySelector('.wrapper-cart-summary');
			const currentSummary = view.querySelector('.wrapper-cart-summary');
			if (summary && currentSummary) {
				currentSummary.innerHTML = summary.innerHTML;
			}

			const total = summary?.querySelector('tr.grand-total .item-price:last-child');
			const barTotal = view.querySelector('.cb-cart-phonebar-total');
			if (total && barTotal) {
				barTotal.textContent = total.textContent.trim();
			}

			module.swapExits(view, fresh);

			cbj(document).trigger('cbViewInjected');
		},

		/**
		 * The cart's ways out where the change made them others - the line whose prices are hidden is gone, so the
		 * cart can be ordered now. Left alone where nothing changed: a button keeps its focus and its state.
		 *
		 * @param {HTMLElement} view
		 * @param {ParentNode} fresh The answer of cart::reloadCartSummary (views/cart/tmpl/refresh.php)
		 */
		swapExits: function(view, fresh) {

			const exits = fresh.querySelector('.cb-cart-actions');
			const current = view.querySelector('.cb-cart-actions');
			const words = (element) => element.textContent.replace(/\s+/g, ' ').trim();

			if (!exits || !current || words(exits) === words(current)) {
				return;
			}

			current.replaceWith(exits);

			const bar = fresh.querySelector('.cb-cart-phonebar');
			view.querySelector('.cb-cart-phonebar')?.remove();
			if (bar) {
				view.append(bar);
				module.initPhoneBar(view);
			}
		},

		/**
		 * Removes a line - after a moment for Undo. The line gives way to "<Product> removed. Undo" at once; the
		 * removal is sent when the moment has passed, or sooner when the visitor goes on (flushRemovals,
		 * sendRemovalsOnLeave). It is kept on this side meanwhile because removing on the server cannot be taken
		 * back cleanly (the configuration's files go with the line). The summary stays dimmed until the figures
		 * without the line are in.
		 *
		 * The moment does not pass while Undo has the focus or the pointer (startUndoTimer). Remove pressed with the
		 * keyboard hands the focus to Undo, so nobody has to race for it; pressed with a pointer, the message takes
		 * the focus and the moment runs.
		 *
		 * @param {HTMLElement|null} line the line's card
		 * @param {number} positionId
		 */
		removeLine: function(line, positionId) {

			if (!line || !positionId || module.pendingRemovals[positionId] || line.classList.contains('is-removed')) {
				return;
			}

			const view = line.closest('.view-cart');
			const title = line.querySelector('.cb-cart-line-title')?.textContent.trim() ?? '';
			const byKeyboard = line.contains(document.activeElement) && document.activeElement.matches(':focus-visible');

			const notice = document.createElement('p');
			notice.className = 'cb-cart-line-removed';
			notice.setAttribute('role', 'status');
			notice.tabIndex = -1;
			notice.append(view.dataset.textLineRemoved.replace('%s', title) + ' ');

			const undo = document.createElement('button');
			undo.type = 'button';
			undo.className = 'cb-link trigger-undo-remove';
			undo.textContent = view.dataset.textUndo;
			notice.append(undo);

			line.classList.add('is-removed');
			line.append(notice);
			view.querySelector('.wrapper-cart-summary')?.setAttribute('aria-busy', 'true');

			module.pendingRemovals[positionId] = { line: line, undo: undo, timer: 0 };
			['focus', 'blur', 'pointerenter', 'pointerleave'].forEach(function(type) {
				undo.addEventListener(type, () => module.startUndoTimer(positionId));
			});

			(byKeyboard ? undo : notice).focus();
			module.startUndoTimer(positionId);
		},

		/**
		 * (Re)starts a removal's Undo moment - or holds it while Undo has the focus or the pointer. Let go, the
		 * whole moment runs again.
		 *
		 * @param {number} positionId
		 */
		startUndoTimer: function(positionId) {

			const pending = module.pendingRemovals[positionId];
			if (!pending) {
				return;
			}

			window.clearTimeout(pending.timer);
			if (!pending.undo.matches(':focus, :hover')) {
				pending.timer = window.setTimeout(() => module.flushRemoval(positionId), UNDO_WINDOW);
			}
		},

		/**
		 * Brings a removed line back while its removal waits.
		 *
		 * @param {number} positionId
		 */
		undoRemoval: function(positionId) {

			const pending = module.pendingRemovals[positionId];
			if (!pending) {
				return;
			}

			window.clearTimeout(pending.timer);
			delete module.pendingRemovals[positionId];

			pending.line.querySelector('.cb-cart-line-removed')?.remove();
			pending.line.classList.remove('is-removed');
			pending.line.querySelector('.button-remove-product')?.focus();

			if (!module.hasPendingRemovals()) {
				pending.line.closest('.view-cart').querySelector('.wrapper-cart-summary')?.removeAttribute('aria-busy');
			}
		},

		/**
		 * @returns {boolean} Whether a removal waits for its Undo moment or is on its way to the server
		 */
		hasPendingRemovals: function() {
			return Object.keys(module.pendingRemovals).length > 0 || Object.keys(module.removalsInFlight).length > 0;
		},

		/**
		 * Sends a waiting removal now: the line keeps "<Product> removed." without Undo.
		 *
		 * @param {number} positionId
		 * @returns {Promise<boolean>} Whether the line is gone (its figures are in place then)
		 */
		flushRemoval: function(positionId) {

			const pending = module.pendingRemovals[positionId];
			if (!pending) {
				return Promise.resolve(true);
			}

			window.clearTimeout(pending.timer);
			delete module.pendingRemovals[positionId];
			// Undo goes: its focus stays in place, on the message
			if (pending.undo === document.activeElement) {
				pending.undo.closest('.cb-cart-line-removed')?.focus();
			}
			pending.undo.remove();

			module.removalsInFlight[positionId] = module.commitRemoval(positionId, pending.line);
			return module.removalsInFlight[positionId];
		},

		/**
		 * Removes a line on the server, then fetches the figures again - or, when that was the last line, shows
		 * the empty cart. Called through flushRemoval.
		 *
		 * @param {number} positionId
		 * @param {HTMLElement} line
		 * @returns {Promise<boolean>} Whether the line is gone
		 */
		commitRemoval: async function(positionId, line) {

			const view = line.closest('.view-cart');

			const response = await answerOf(server.request('cart', 'removePosition', { cart_position_id: positionId }), view);

			delete module.removalsInFlight[positionId];

			if (!response.ok) {
				const hadFocus = line.contains(document.activeElement);
				line.querySelector('.cb-cart-line-removed')?.remove();
				line.classList.remove('is-removed');
				if (hadFocus) {
					line.querySelector('.button-remove-product')?.focus();
				}
				showErrors(response.errors);
			}
			else if (!view.querySelector('.cb-cart-line:not(.is-removed)') && !module.hasPendingRemovals()) {
				window.location.reload();
				return true;
			}
			else {
				await module.refreshFigures(view);
			}

			if (!module.hasPendingRemovals()) {
				view.querySelector('.wrapper-cart-summary')?.removeAttribute('aria-busy');
			}

			return response.ok;
		},

		/**
		 * Sends every waiting removal now and waits for them and for those already on their way.
		 *
		 * @returns {Promise<boolean>} Whether all of them went through
		 */
		flushRemovals: async function() {
			Object.keys(module.pendingRemovals).forEach((positionId) => module.flushRemoval(parseInt(positionId, 10)));
			return (await Promise.all(Object.values(module.removalsInFlight))).every((removed) => removed);
		},

		/**
		 * The page goes away with removals still waiting: they go with requests that outlive the page
		 * (keepalive), with the form token in the body.
		 */
		sendRemovalsOnLeave: function() {
			Object.keys(module.pendingRemovals).forEach(function(key) {
				const positionId = parseInt(key, 10);
				const pending = module.pendingRemovals[positionId];
				window.clearTimeout(pending.timer);
				delete module.pendingRemovals[positionId];
				pending.line.querySelector('.trigger-undo-remove')?.remove();

				const body = new URLSearchParams({
					option: 'com_configbox',
					controller: 'cart',
					task: 'removePosition',
					output_mode: 'view_only',
					lang: server.config.languageCode,
					cart_position_id: String(positionId),
					cb_form_token: server.config.formToken,
				});
				window.fetch(server.endpointUrl('cart', 'removePosition'), { method: 'POST', body: body, keepalive: true, credentials: 'same-origin' });
			});
		},

		/**
		 * A phone's bottom bar (views/cart/tmpl/phonebar.php): shown while the summary card's first exit is out
		 * of view; its button presses that exit.
		 *
		 * @param {HTMLElement} view
		 */
		initPhoneBar: function(view) {

			module.phoneBarObserver?.disconnect();

			const bar = view.querySelector('.cb-cart-phonebar');
			const button = bar?.querySelector('.cb-cart-phonebar-exit');
			const exit = button ? view.querySelector(`.cb-cart-summary-card .${button.dataset.exit}`) : null;

			if (!exit || typeof window.IntersectionObserver !== 'function') {
				return;
			}

			button.addEventListener('click', function(event) {
				event.preventDefault();
				exit.click();
			});

			const observer = module.phoneBarObserver = new IntersectionObserver(function(entries) {
				const shown = !entries[entries.length - 1].isIntersecting;
				bar.classList.toggle('is-shown', shown);
				bar.setAttribute('aria-hidden', shown ? 'false' : 'true');
				if (shown) {
					button.removeAttribute('tabindex');
				}
				else {
					button.setAttribute('tabindex', '-1');
				}
				// As the configurator's price bar: a host's corner buttons (back to top) stand above the bar
				if (shown && bar.offsetHeight) {
					document.documentElement.style.setProperty('--cb-pricebar-height', `${bar.offsetHeight}px`);
				}
				else {
					document.documentElement.style.removeProperty('--cb-pricebar-height');
				}
			});
			observer.observe(exit);
		},

		/**
		 * Opens the classic checkout under the cart's lines. The cart's own controls go out of use (the order
		 * record the checkout writes makes the cart read-only); a skeleton holds the checkout's place until it
		 * arrives, then the page scrolls to it and its heading takes the focus. The tab says "Checkout", and the
		 * browser's Back leads to the cart (a history entry; fromHistory: the entry is there already).
		 *
		 * @param {HTMLElement} button the Checkout button
		 * @param {boolean=} fromHistory
		 * @returns {Promise<void>}
		 */
		openCheckout: async function(button, fromHistory) {

			if (button.classList.contains('is-busy')) {
				return;
			}

			const view = button.closest('.view-cart');

			// The last line has just been removed: the page is about to show the empty cart
			if (!view.querySelector('.cb-cart-line:not(.is-removed)')) {
				return;
			}

			const wrapper = view.querySelector('.wrapper-checkout-view');
			const cartId = view.dataset.cartId;

			// At once, not when the answer is in: the cart's exits and line controls go out of use (and out of
			// sight, keeping their room) and the skeleton takes the checkout's place.
			button.classList.add('is-busy');
			button.setAttribute('aria-busy', 'true');
			view.classList.add('is-checking-out');
			view.querySelectorAll('.cb-cart-line-foot').forEach((foot) => { foot.inert = true; });
			// A refused quantity went back to the stored one; its message asks for nothing any more
			view.querySelectorAll('.cb-cart-quantity').forEach((input) => module.setQuantityError(input, ''));
			wrapper.innerHTML = '<div class="cb-skeleton" aria-hidden="true"><span></span><span></span><span></span></div>';
			module.scrollTo(wrapper);

			const fail = function(errors) {
				button.classList.remove('is-busy');
				button.removeAttribute('aria-busy');
				view.classList.remove('is-checking-out');
				view.querySelectorAll('.cb-cart-line-foot').forEach((foot) => { foot.inert = false; });
				wrapper.innerHTML = '';
				if (fromHistory) {
					window.history.replaceState(null, '');
				}
				showErrors(errors);
			};

			// The checkout's order record is made from the cart as it is on the server
			await module.flushRemovals();

			server.checkoutCart(cartId)
				.done(function(response) {

					if (response.errors.length !== 0) {
						fail(response.errors);
						return;
					}

					cbj(wrapper).load(response.checkoutViewUrl + ' .kenedo-view.view-checkout', function(html, status) {
						if (status === 'error') {
							fail([view.dataset.textCheckoutFailed]);
							return;
						}
						if (!fromHistory) {
							window.history.pushState({ cbCartCheckout: true }, '');
						}
						module.setCheckoutTitle(view);
						cbj(document).trigger('cbViewInjected');
						module.revealCheckout(wrapper);
					});

				})
				.fail(function() {
					fail([view.dataset.textCheckoutFailed]);
				});
		},

		/**
		 * The tab's title while the checkout is open: "Checkout" in the page heading's place (a host's own
		 * title around it stays).
		 *
		 * @param {HTMLElement} view
		 */
		setCheckoutTitle: function(view) {
			const heading = view.querySelector('.cb-cart-title')?.textContent.trim() ?? '';
			const checkout = view.dataset.titleCheckout;
			document.title = (heading !== '' && module.cartTitle.includes(heading)) ? module.cartTitle.replace(heading, checkout) : checkout;
		},

		/**
		 * @param {HTMLElement} element
		 */
		scrollTo: function(element) {
			const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			element.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
		},

		/**
		 * Brings the loaded checkout into view and moves the focus to its first heading.
		 *
		 * @param {HTMLElement} wrapper
		 */
		revealCheckout: function(wrapper) {
			const heading = wrapper.querySelector('.view-checkout .cb-section-title');
			module.scrollTo(wrapper);
			if (heading) {
				heading.setAttribute('tabindex', '-1');
				heading.focus({ preventScroll: true });
			}
		},

		initCartPageEach: function() {

			// The post-payment resume (payments docs §15): the server stamped the checkout fragment
			// URL because the session's order awaits a fresh payment after a dead attempt. Reopen
			// the checkout exactly where the customer left it — address saved, selections stored —
			// so retrying or switching the payment method is the same one screen it always was.
			const cartView = cbj('.view-cart[data-resume-checkout-url]').first();
			if (cartView.length && !cartView.data('resume-checkout-loaded')) {
				cartView.data('resume-checkout-loaded', true);
				cartView.find('.wrapper-checkout-view').load(cartView.data('resume-checkout-url') + ' .kenedo-view.view-checkout', function() {
					cbj(document).trigger('cbViewInjected');
				});
			}

		}

	};

	return module;

});
