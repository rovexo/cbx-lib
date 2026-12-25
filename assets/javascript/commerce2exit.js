/* global define */

/**
 * @module configbox/commerce2exit
 *
 * The cart-exit screen (views/commerce2exit and its customer picker). It handles:
 *
 * - The figures follow the address selects. The quote or order made here is taxed by its own address
 *   (ConfigboxTaxTreatment - a delivery outside the EU is VAT-free), so when the buyer picks another billing or
 *   delivery address the figures are asked for again (commerce2checkout::summary, the block's data-summary-url)
 *   and put in place. No amount is calculated here.
 * - On a phone the cart folds into one line with its total; that total follows too.
 * - "Who is this for?" (a sales partner's person, staff): the stylesheet shows the chosen part; here the reference and
 *   the note follow from one part to the other, so what was typed survives switching, and the choice is kept while
 *   the person adds an address and comes back.
 * - The customer picker: one searchable select. Choosing a customer binds it at once (the bind form is sent, busy
 *   meanwhile); without the script "Use this customer" sends it.
 * - A new customer's fields say what is missing or wrong under themselves (data-message-missing / -invalid), with
 *   configbox/fielderrors like the checkout's and the customer form's fields.
 * - "I'm buying as" (configbox/buyertype) in the quote request: required before the request is sent; a new choice asks
 *   for the figures again (a private person sees prices with VAT).
 * - What was pressed is busy until the next page opens, and nothing can be sent twice.
 * - "Add an address" / "Manage addresses" (.commerce2-add-address-link) lead to the customer area and back: what was
 *   typed into the reference and the note (data-keep-typed) is kept for the way (sessionStorage) and put back.
 */
define(['configbox/server', 'configbox/tomselect', 'configbox/disclosure', 'configbox/fielderrors', 'configbox/guestdetails', 'configbox/buyertype'], function(server, tomselect, disclosure, fielderrors, guestDetails, buyerType) {

	"use strict";

	const ADDRESS_SELECTS = 'select[name="billing_address_id"], select[name="shipping_address_id"]';

	/** The fields whose text is kept while the buyer adds an address in the customer area */
	const KEPT_FIELDS = '[data-keep-typed]';

	/** Where the page keeps what was typed while it reloads (a customer chosen or added) */
	const RELOAD_KEY = 'cbx-exit-typed-reload:' + window.location.pathname;

	/** Where the page keeps "Who is this for?" while the person adds an address */
	const CHOICE_KEY = 'cbx-exit-for:' + window.location.pathname;

	const module = {

		/** Counts summary requests, so the answer to an older one never replaces a newer one's. */
		summaryRequests: 0,

		initExitPage: function() {

			const view = document.querySelector('.commerce2-exit-view');
			if (!view) {
				return;
			}

			module.initGuest(view);
			module.initBusyButtons(view);
			module.initWhoFor(view);
			module.initKeepTyped(view);
			module.initCart(view);
			module.initCustomerPicker(view);
			module.initNewCustomer(view);
			disclosure.initOnce();

			view.dataset.exitReady = '1';
		},

		/**
		 * A visitor's quote request: their details are checked, then the form is sent. Bound to the form itself, before
		 * the page's own listener makes a sent form's button busy.
		 *
		 * @param {HTMLElement} view
		 */
		initGuest: function(view) {

			const form = view.querySelector('.commerce2-guest-details')?.closest('form');
			if (!form) {
				// Signed in meanwhile: what was typed before goes into the request's fields
				const own = view.querySelector('.commerce2-exit-self form.commerce2-exit-form');
				if (own && guestDetails.restore(own)) {
					guestDetails.sayPricesChanged(view, own);
				}
				return;
			}

			guestDetails.init(view, form);
			guestDetails.restore(form);

			form.addEventListener('submit', async (event) => {

				// The sign-in under the e-mail field is a form of its own (configbox/loginForm)
				if (event.target !== form) {
					return;
				}

				event.preventDefault();

				const button = form.querySelector('.button-commerce2-self-quote');
				if (button.classList.contains('is-busy')) {
					return;
				}

				if (guestDetails.checkFields(form)) {
					button.classList.add('is-busy');
					button.setAttribute('aria-busy', 'true');
					if (await guestDetails.check(form)) {
						form.submit();
						return;
					}
					button.classList.remove('is-busy');
					button.removeAttribute('aria-busy');
				}

				fielderrors.focusFirstInvalid(form);
			});
		},

		/**
		 * "Who is this for?": which part is shown follows the checked radio by the stylesheet alone (:has()); the class
		 * is-chosen does it for a browser without. The reference and the note are on the screen once: typing in one
		 * part fills the other's, so the text goes along when the person switches.
		 *
		 * @param {HTMLElement} view
		 */
		initWhoFor: function(view) {

			const whoFor = view.querySelector('.commerce2-exit-whofor');
			if (!whoFor) {
				return;
			}

			const show = (choice) => {
				whoFor.dataset.exitChoice = choice;
				whoFor.querySelectorAll('[data-exit-for]').forEach((part) => {
					part.classList.toggle('is-chosen', part.dataset.exitFor === choice);
				});
			};

			// Back from adding an address with "Yourself" chosen
			let kept = null;
			try {
				kept = window.sessionStorage.getItem(CHOICE_KEY);
				window.sessionStorage.removeItem(CHOICE_KEY);
			}
			catch (e) {
				kept = null;
			}
			const keptRadio = kept ? whoFor.querySelector(`input[name="commerce2_exit_for"][value="${kept}"]`) : null;
			if (keptRadio) {
				keptRadio.checked = true;
			}
			show(whoFor.querySelector('input[name="commerce2_exit_for"]:checked')?.value ?? whoFor.dataset.exitChoice);

			whoFor.addEventListener('change', (event) => {
				if (event.target.matches('input[name="commerce2_exit_for"]')) {
					show(event.target.value);
				}
			});

			whoFor.addEventListener('input', (event) => {
				const field = event.target;
				if (!field.matches(KEPT_FIELDS) || !field.name) {
					return;
				}
				whoFor.querySelectorAll(`[data-keep-typed][name="${field.name}"]`).forEach((other) => {
					if (other !== field) {
						other.value = field.value;
					}
				});
			});

			view.addEventListener('click', (event) => {
				if (event.target.closest('.commerce2-add-address-link')) {
					try {
						window.sessionStorage.setItem(CHOICE_KEY, whoFor.dataset.exitChoice);
					}
					catch (e) {
						// storage off: the page opens with its first choice
					}
				}
			});
		},

		/**
		 * What was typed into the reference and the note, kept while the page reloads.
		 *
		 * @param {HTMLElement} view
		 * @param {string} key
		 */
		keepTyped: function(view, key) {
			const typed = {};
			view.querySelectorAll(KEPT_FIELDS).forEach((field) => {
				if (field.id && field.value.trim() !== '') {
					typed[field.id] = field.value;
				}
			});
			try {
				window.sessionStorage.setItem(key, JSON.stringify(typed));
			}
			catch (e) {
				// storage off or full: the fields start empty again
			}
		},

		/**
		 * @param {HTMLElement} view
		 * @param {string} key
		 */
		putBackTyped: function(view, key) {
			let kept = null;
			try {
				kept = JSON.parse(window.sessionStorage.getItem(key) || 'null');
				window.sessionStorage.removeItem(key);
			}
			catch (e) {
				kept = null;
			}
			view.querySelectorAll(KEPT_FIELDS).forEach((field) => {
				if (kept?.[field.id] && field.value === '') {
					field.value = kept[field.id];
				}
			});
		},

		/**
		 * The reference and the note survive the way to the customer area's Addresses tab and back: kept under the
		 * link's address when it is followed (the same link is on the page again on the way back), put back and
		 * forgotten on the next visit.
		 *
		 * @param {HTMLElement} view
		 */
		initKeepTyped: function(view) {

			// A customer chosen or added reloads the page
			module.putBackTyped(view, RELOAD_KEY);
			view.querySelectorAll('.commerce2-bind-customer-form, .commerce2-add-customer-form').forEach((form) => {
				form.addEventListener('submit', (event) => {
					// After every handler had its say: a form the checks refused is not sent
					window.setTimeout(() => {
						if (!event.defaultPrevented) {
							module.keepTyped(view, RELOAD_KEY);
						}
					}, 0);
				});
			});

			const link = view.querySelector('.commerce2-add-address-link');
			if (!link) {
				return;
			}

			const key = 'cbx-exit-typed:' + link.getAttribute('href');
			let kept = null;
			try {
				kept = JSON.parse(window.sessionStorage.getItem(key) || 'null');
				window.sessionStorage.removeItem(key);
			}
			catch (e) {
				kept = null; // storage off: nothing kept
			}

			view.querySelectorAll(KEPT_FIELDS).forEach((field) => {
				if (kept?.[field.id] && field.value === '') {
					field.value = kept[field.id];
				}
			});

			view.addEventListener('click', (event) => {
				if (!event.target.closest('.commerce2-add-address-link')) {
					return;
				}
				const typed = {};
				view.querySelectorAll(KEPT_FIELDS).forEach((field) => {
					if (field.id && field.value.trim() !== '') {
						typed[field.id] = field.value;
					}
				});
				try {
					window.sessionStorage.setItem(key, JSON.stringify(typed));
				}
				catch (e) {
					// storage off or full: the fields start empty again
				}
			});
		},

		/**
		 * The cart beside the cards: its fold on a phone, and its figures for the addresses chosen.
		 *
		 * @param {HTMLElement} view
		 */
		initCart: function(view) {

			view.querySelector('.commerce2-summary-toggle')?.addEventListener('click', function() {
				const open = this.getAttribute('aria-expanded') !== 'true';
				this.setAttribute('aria-expanded', open ? 'true' : 'false');
				view.querySelector('.commerce2-exit-cart').classList.toggle('is-open', open);
			});

			const form = view.querySelector('.commerce2-exit-self form.commerce2-exit-form');
			const selects = Array.from(form?.querySelectorAll(ADDRESS_SELECTS) ?? []);

			// "I'm buying as": checked when the request is sent; the figures follow the choice
			if (form) {
				buyerType.initBlocks(form);
				buyerType.bindForm(form);
				form.addEventListener('cbBuyerTypeChanged', () => module.refreshSummary(view, form));
			}

			if (selects.length === 0) {
				return;
			}

			form.addEventListener('change', (event) => {
				if (event.target.matches(ADDRESS_SELECTS)) {
					module.refreshSummary(view, form);
				}
			});

			// Back on the page, the browser may have put an earlier choice into the selects
			const isChanged = (select) => select.value !== (select.querySelector('option[selected]')?.value ?? select.options[0].value);
			if (selects.some(isChanged)) {
				module.refreshSummary(view, form);
			}

			selects.filter(tomselect.wantsSearch).forEach((select) => tomselect.enhance(select));
		},

		/**
		 * One searchable select (the quote dialog's). Choosing a customer applies it at once: the bind form is sent
		 * (the server binds the customer to the cart and opens the page again), the select busy meanwhile. Its button
		 * stays for a browser without the script.
		 *
		 * @param {HTMLElement} view
		 */
		initCustomerPicker: function(view) {

			const form = view.querySelector('.commerce2-bind-customer-form');
			if (!form) {
				return;
			}

			const select = form.querySelector('select');
			select.dataset.alwaysSearch = '1';
			tomselect.enhance(select);
			form.classList.add('is-auto');

			select.addEventListener('change', () => {
				if (select.value === '' || select.value === form.dataset.boundCustomerId || form.classList.contains('is-busy')) {
					return;
				}
				form.classList.add('is-busy');
				form.setAttribute('aria-busy', 'true');
				const state = form.querySelector('.commerce2-bind-customer-state');
				if (state) {
					state.textContent = state.dataset.textBusy;
				}
				form.requestSubmit(form.querySelector('button[type="submit"]'));
			});

			// "Change" opened: straight into the select
			form.closest('details')?.addEventListener('toggle', function() {
				if (this.open) {
					select.tomselect?.focus();
				}
			});
		},

		/**
		 * "Add a customer": the fields are checked before the form is sent, and a marked field loses its mark as
		 * soon as it is changed.
		 *
		 * @param {HTMLElement} view
		 */
		initNewCustomer: function(view) {

			const form = view.querySelector('.commerce2-add-customer-form');
			if (!form) {
				return;
			}

			const fields = Array.from(form.querySelectorAll('[data-required], [data-validate]'));

			// Before the busy state (bound to the view): a form that is refused here is not sent
			form.addEventListener('submit', (event) => {
				fields.forEach((field) => fielderrors.setMark(field, fielderrors.getProblem(field)));
				if (fielderrors.focusFirstInvalid(form)) {
					event.preventDefault();
				}
			});

			form.addEventListener('input', (event) => {
				fielderrors.clearMark(event.target);
			});

			// Opened: straight into the first field
			view.querySelector('.commerce2-add-customer-toggle')?.addEventListener('cbx:disclosure', (event) => {
				if (event.detail.open) {
					fields[0].focus();
				}
			});
		},

		/**
		 * Every form on the page is a plain POST that takes a moment (a quote or an order is made, a customer
		 * bound or added), and the checkout takes a moment to open. What was pressed shows it, and no other
		 * button can be pressed meanwhile.
		 *
		 * @param {HTMLElement} view
		 */
		initBusyButtons: function(view) {

			const setBusy = (button) => {
				button.classList.add('is-busy');
				button.setAttribute('aria-busy', 'true');
				// After the submit has started, so the form still sends (with the name and value of its button)
				window.setTimeout(() => {
					view.querySelectorAll('button[type="submit"]').forEach((other) => { other.disabled = true; });
				}, 0);
			};

			view.addEventListener('submit', (event) => {
				// The sign-in under a visitor's e-mail field says itself that it is busy
				if (event.target.closest('.cb-login')) {
					return;
				}
				if (!event.defaultPrevented) {
					setBusy(event.submitter ?? event.target.querySelector('button[type="submit"]'));
				}
			});

			view.querySelector('.button-commerce2-checkout')?.addEventListener('click', function(event) {
				// Opened in a new tab or window: this page stays as it is
				if (!event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
					setBusy(this);
				}
			});

			// Back from the next page (the browser's cache): the buttons work again
			window.addEventListener('pageshow', (event) => {
				if (!event.persisted) {
					return;
				}
				view.querySelectorAll('button[type="submit"]').forEach((button) => { button.disabled = false; });
				view.querySelectorAll('.cb-btn.is-busy, .commerce2-bind-customer-form.is-busy').forEach((element) => {
					element.classList.remove('is-busy');
					element.removeAttribute('aria-busy');
				});
				view.querySelectorAll('.commerce2-exit-agent-form button[type="submit"]').forEach((button) => {
					button.disabled = view.querySelector('.commerce2-bind-customer-form')?.dataset.boundCustomerId === '0';
				});
			});
		},

		/**
		 * Ask the server for the figures priced for the addresses now chosen, and put them in place. The
		 * figures are marked busy meanwhile; if the request fails, the page keeps what it shows.
		 *
		 * @param {HTMLElement} view
		 * @param {HTMLFormElement} form the self-quote form with the address selects
		 * @returns {Promise<void>}
		 */
		refreshSummary: async function(view, form) {

			// Not there where this customer sees no prices
			const holder = view.querySelector('.commerce2-exit-summary');
			if (!holder) {
				return;
			}

			const params = {
				output_mode: 'view_only',
				shipping_address_id: form.querySelector('select[name="shipping_address_id"]')?.value ?? '0',
				billing_address_id: form.querySelector('select[name="billing_address_id"]')?.value ?? '0',
				same_as_billing: '0',
				...buyerType.getParams(form),
			};

			const requestNumber = ++module.summaryRequests;
			const current = holder.querySelector('.commerce2-summary-figures');
			current.classList.add('is-updating');
			current.setAttribute('aria-busy', 'true');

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

			const fresh = document.createElement('div');
			fresh.innerHTML = result?.ok && typeof result.data?.html === 'string' ? result.data.html.trim() : '';
			const replacement = fresh.querySelector('.commerce2-summary-figures');

			if (!replacement) {
				current.classList.remove('is-updating');
				current.removeAttribute('aria-busy');
				return;
			}

			// The lines are the same ones: their pictures stay, so none of them flickers
			const pictures = current.querySelectorAll('.commerce2-summary-item-picture');
			replacement.querySelectorAll('.commerce2-summary-item-picture').forEach((picture, index) => {
				if (pictures[index]) {
					picture.replaceWith(pictures[index]);
				}
			});
			current.replaceWith(replacement);

			const toggleTotal = view.querySelector('.commerce2-summary-toggle-total');
			if (toggleTotal && typeof result.data.gross === 'string') {
				toggleTotal.textContent = result.data.gross;
			}
		},
	};

	return module;

});
