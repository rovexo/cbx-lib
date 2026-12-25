/* global define */

/**
 * @module configbox/chatcheckout
 *
 * The assistant's hands in the Commerce checkout (views/commerce2checkout) and on the quote request (views/commerce2exit).
 * Both are forms: what was chosen or typed is in the browser until it is sent. So this module
 *
 *  - reads the form's state for the server (getState()): WHICH fields are filled, empty or wrong and what is chosen, never
 *    what somebody typed. What the server alone uses: the country and the state of a new address (the lists follow them)
 *    and whether "a private person" or "a company" is chosen (the company's fields follow it). The total goes as it
 *    stands on the page.
 *  - carries out what the server's tools answered (apply()), with the page's own controls: it sets the value and fires the
 *    native `input` and `change` events, so configbox/commerce2checkout, commerce2exit and guestdetails check, price and
 *    summarise as after a person's own typing.
 *
 * It never ticks the box that accepts the terms and never presses the order button; there is no command for either. A quote
 * request is sent with the page's own form (submitQuote), after the server had the visitor's yes.
 *
 * It registers itself as chatadvisor.pageForm; chatadvisor.send() asks it for the state and hands it the commands.
 *
 * Hooks: the event `cbChatCheckoutState` bubbles from the form with `detail.state` before the state is sent (change it to
 * add a field of your own; the server knows it through onConfigboxGetChatCheckoutPage), `cbChatCheckoutApplied` with
 * `detail.commands` after commands were carried out.
 */
define(['configbox/chatadvisor', 'configbox/fielderrors', 'configbox/buyertype'], function(chatadvisor, fieldErrors, buyerType) {

	"use strict";

	const HIGHLIGHT_CLASS = 'chatadvisor-question-highlight';

	/** How long to wait for the next page before saying what keeps the request here */
	const SUBMIT_CHECK_MS = 6000;

	/** Where show_on_page points: the first of these that is on the page and visible */
	const TARGETS = {
		details: ['.commerce2-guest-details'],
		buying_as: ['[data-cb-buyer-type]'],
		sign_in: ['.commerce2-guest-signin-card:not([hidden])', '.commerce2-guest-signin'],
		delivery_address: ['.commerce2-section[data-section="shipping"]'],
		billing_address: ['.commerce2-section[data-section="billing"]'],
		payment: ['.commerce2-section[data-section="payment"]'],
		review: ['.commerce2-section[data-section="review"]'],
		addresses: ['.commerce2-address-fields'],
		reference_and_note: ['[name="customer_reference"]'],
		summary: ['.commerce2-summary-figures', '.commerce2-summary-toggle'],
		button: ['.commerce2-legal-accept', '.commerce2-place-order', '.button-commerce2-self-quote', '.button-commerce2-agent-quote', '.button-commerce2-checkout'],
	};

	const isVisible = (element) => Boolean(element) && element.getClientRects().length > 0;

	const module = {

		init: function() {
			chatadvisor.pageForm = module;
		},

		/**
		 * @returns {HTMLElement|null} The checkout, or the quote request
		 */
		getView: function() {
			return document.querySelector('.view-commerce2checkout, .commerce2-exit-view');
		},

		/**
		 * The form the assistant fills: the checkout's; on the quote request the one of the part that is shown.
		 *
		 * @returns {HTMLFormElement|null}
		 */
		getForm: function() {
			const forms = Array.from(module.getView()?.querySelectorAll('form.commerce2-checkout-grid, form.commerce2-exit-form') ?? []);
			return forms.find(isVisible) ?? null;
		},

		/**
		 * A form's fields by name - what a person types into or chooses from.
		 *
		 * @param {HTMLFormElement} form
		 * @returns {Map<string, HTMLElement>}
		 */
		getFields: function(form) {
			const fields = new Map();
			Array.from(form.elements).forEach((field) => {
				// A phone field posts through a hidden input that takes its name (configbox/phonefield)
				const isPhone = field.type === 'hidden' && field.closest('[data-cb-phone]') !== null;
				const isTyped = field.matches('input, select, textarea') && !['hidden', 'radio', 'password', 'submit', 'button', 'file'].includes(field.type);
				if (field.name && (isTyped || isPhone) && !field.closest('.cb-login') && !['same_as_billing', 'legal_accept', 'shipping_address_id', 'billing_address_id'].includes(field.name)) {
					fields.set(field.name, field);
				}
			});
			return fields;
		},

		/**
		 * @param {HTMLElement} field
		 * @returns {boolean} Whether the form asks for it now: not in a closed new address, not a list without entries
		 */
		isInUse: function(field) {
			if (field.disabled || field.closest('[hidden]') || field.closest('.is-unused')) {
				return false;
			}
			const details = field.closest('details');
			return !details || details.open;
		},

		/**
		 * @param {HTMLFormElement} form
		 * @param {string} group 'shipping' or 'billing'
		 * @returns {{mode: string, addressId: number}}
		 */
		getAddressChoice: function(form, group) {
			if (form.querySelector(`input[name="${group}_address_new"]`)?.value === '1') {
				return { mode: 'new', addressId: 0 };
			}
			const chosen = form.querySelector(`input[name="${group}_address_id"]:checked, select[name="${group}_address_id"]`);
			const addressId = parseInt(chosen?.value ?? '', 10) || 0;
			return { mode: addressId ? 'saved' : 'none', addressId: addressId };
		},

		/**
		 * The state of the page for the server.
		 *
		 * @returns {Object}
		 */
		getState: function() {

			const view = module.getView();
			if (!view) {
				return {};
			}

			// A page without a form (a sales partner's step before the checkout) still has its choices
			const form = module.getForm() ?? view;

			const fields = {};
			(form === view ? new Map() : module.getFields(form)).forEach((field, name) => {
				const filled = field.type === 'checkbox' ? field.checked : (field.value.trim() !== '' && !(field.tagName === 'SELECT' && field.value === '0'));
				const phoneNumber = field.closest('[data-cb-phone]')?.querySelector('.cb-phone-number');
				fields[name] = {
					filled: filled,
					wrong: filled && (field.getAttribute('aria-invalid') === 'true' || fieldErrors.getProblem(field) !== ''),
					required: Boolean(field.dataset.required ?? phoneNumber?.dataset.required) || field.required,
					inUse: module.isInUse(field),
				};
			});

			// "I'm buying as": two radios, one field. Where the account or the store decides it there is nothing to choose
			const buyerBlock = form.querySelector('[data-cb-buyer-type]');
			const chosenBuyerType = buyerBlock ? buyerType.getChosen(buyerBlock) : '';
			if (form !== view && buyerBlock?.querySelector('input[type="radio"][name="buyer_type"]')) {
				fields.buyer_type = { filled: chosenBuyerType !== '', wrong: false, required: true, inUse: true };
			}

			const place = (prefix) => ({
				country: form.querySelector(`[name="${prefix}_country_code"]`)?.value ?? '',
				subdivision: form.querySelector(`[name="${prefix}_subdivision_code"]`)?.value ?? '',
			});
			const bindForm = view.querySelector('.commerce2-bind-customer-form');

			const state = {
				fields: fields,
				shipping: module.getAddressChoice(form, 'shipping'),
				billing: module.getAddressChoice(form, 'billing'),
				sameAsShipping: form.querySelector('#same_as_billing')?.checked ?? null,
				paymentMethodId: parseInt(form.querySelector('input[name="payment_provider_id"]:checked')?.value ?? '', 10) || 0,
				whoFor: view.querySelector('input[name="commerce2_exit_for"]:checked')?.value ?? '',
				buyerType: chosenBuyerType,
				customerChosen: Boolean(bindForm) && (bindForm.dataset.boundCustomerId ?? '0') !== '0',
				termsAccepted: form.querySelector('[name="legal_accept"]')?.checked ?? null,
				total: view.querySelector('.commerce2-summary-grand dd')?.textContent.trim() ?? '',
				places: { ship: place('ship'), bill: place('bill') },
			};

			form.dispatchEvent(new CustomEvent('cbChatCheckoutState', { bubbles: true, detail: { state: state } }));

			return state;
		},

		/**
		 * Carries out what the assistant did, in its order.
		 *
		 * @param {Array<Object>} commands
		 * @returns {void}
		 */
		apply: function(commands) {

			const handlers = {
				fillFields: module.fillFields,
				chooseAddress: module.chooseAddress,
				sameAddress: module.setSameAddress,
				choosePayment: module.choosePayment,
				chooseWhoFor: module.chooseWhoFor,
			};

			let touched = null;
			commands.forEach((command) => {
				touched = handlers[command.command]?.(command) ?? touched;
			});

			const submits = commands.some((command) => command.command === 'submitQuote');
			const show = commands.filter((command) => command.command === 'showOnPage').pop();

			if (submits) {
				module.submitQuote();
			}
			else if (show) {
				module.showOnPage(show.target);
			}
			else if (touched) {
				// Where the page has no room beside the chat it stays open: the conversation goes on, field by field
				module.pointAt(touched, false);
			}

			if (commands.length) {
				module.getView()?.dispatchEvent(new CustomEvent('cbChatCheckoutApplied', { bubbles: true, detail: { commands: commands } }));
			}
		},

		/**
		 * Sets a control as a person would, so the page's scripts follow.
		 *
		 * @param {HTMLElement} field
		 * @param {string} value
		 */
		setValue: function(field, value) {

			if (field.type === 'checkbox') {
				field.checked = value === '1';
			}
			else if (field.tomselect) {
				// Silently, for the events below are fired for every kind of field
				field.tomselect.setValue(value, true);
				field.value = value;
			}
			else {
				field.value = value;
			}

			field.dispatchEvent(new Event('input', { bubbles: true }));
			field.dispatchEvent(new Event('change', { bubbles: true }));
		},

		/**
		 * @param {{fields: Array<{name: string, value: string}>}} command
		 * @returns {HTMLElement|null} The last field filled
		 */
		fillFields: function(command) {

			const form = module.getForm();
			let last = null;

			command.fields.forEach((entry) => {
				if (entry.name === 'buyer_type') {
					last = module.chooseBuyerType(form, entry.value) ?? last;
					return;
				}
				// Looked up one by one: the list of states is built anew when the country changes
				const field = form ? module.getFields(form).get(entry.name) : null;
				if (!field) {
					return;
				}
				module.openFor(form, field);
				module.setValue(field, entry.value);
				last = field;
			});

			return last;
		},

		/**
		 * "I'm buying as". A returning customer's choice is folded behind "Change": it opens, so they see what changed.
		 *
		 * @param {HTMLFormElement|null} form
		 * @param {string} type 'private' or 'company'
		 * @returns {HTMLElement|null}
		 */
		chooseBuyerType: function(form, type) {
			const radio = form?.querySelector(`[data-cb-buyer-type] input[type="radio"][name="buyer_type"][value="${type}"]`);
			if (radio) {
				module.openBuyerType(radio);
			}
			return module.check(radio);
		},

		/**
		 * @param {HTMLElement} field A field of the block "I'm buying as"
		 */
		openBuyerType: function(field) {
			const edit = field.closest('.cb-buyer-type-edit');
			if (edit?.hidden) {
				edit.hidden = false;
				field.closest('[data-cb-buyer-type]').querySelector('[data-cb-buyer-change]')?.setAttribute('aria-expanded', 'true');
			}
		},

		/**
		 * Opens what a field is in: "Add a new address", the billing address behind "Same as shipping", and "I'm buying as"
		 * behind "Change".
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLElement} field
		 */
		openFor: function(form, field) {
			module.openBuyerType(field);
			if (field.closest('.commerce2-billing-fields')) {
				module.setSameAddress({ same: false });
			}
			const details = field.closest('details.commerce2-newaddress');
			if (details && !details.open) {
				details.open = true;
			}
		},

		/**
		 * @param {{same: boolean}} command
		 * @returns {HTMLElement|null}
		 */
		setSameAddress: function(command) {
			const box = module.getForm()?.querySelector('#same_as_billing');
			if (box && box.checked !== command.same) {
				box.checked = command.same;
				box.dispatchEvent(new Event('change', { bubbles: true }));
			}
			return box ?? null;
		},

		/**
		 * @param {{group: string, addressId: number}} command
		 * @returns {HTMLElement|null}
		 */
		chooseAddress: function(command) {
			const form = module.getForm();
			const select = form?.querySelector(`select[name="${command.group}_address_id"]`);
			if (select) {
				module.setValue(select, String(command.addressId));
				return select;
			}
			return module.check(form?.querySelector(`input[name="${command.group}_address_id"][value="${command.addressId}"]`));
		},

		/**
		 * @param {{paymentMethodId: number}} command
		 * @returns {HTMLElement|null}
		 */
		choosePayment: function(command) {
			return module.check(module.getForm()?.querySelector(`input[name="payment_provider_id"][value="${command.paymentMethodId}"]`));
		},

		/**
		 * @param {{who: string}} command
		 * @returns {HTMLElement|null}
		 */
		chooseWhoFor: function(command) {
			return module.check(module.getView()?.querySelector(`input[name="commerce2_exit_for"][value="${command.who}"]`));
		},

		/**
		 * @param {HTMLInputElement|null|undefined} radio
		 * @returns {HTMLInputElement|null}
		 */
		check: function(radio) {
			if (!radio) {
				return null;
			}
			radio.checked = true;
			radio.dispatchEvent(new Event('change', { bubbles: true }));
			return radio;
		},

		/**
		 * @param {string} target a key of TARGETS
		 */
		showOnPage: function(target) {
			const element = (TARGETS[target] ?? [])
				.map((selector) => Array.from(module.getView()?.querySelectorAll(selector) ?? []).find(isVisible))
				.find(Boolean);
			if (element) {
				module.pointAt(element, true);
			}
		},

		/**
		 * Scrolls to an element and lets it light up, as the assistant does with a question of the configurator.
		 *
		 * @param {HTMLElement} element
		 * @param {boolean} stepsAside Whether the chat closes to its button where it would cover the element
		 */
		pointAt: function(element, stepsAside) {

			const hasRoom = document.documentElement.classList.contains('chatadvisor-makes-room');
			const box = element.closest('.commerce2-field, .cb-option, .cb-check, .commerce2-address-card') ?? element;

			if (!hasRoom) {
				if (!stepsAside) {
					return;
				}
				chatadvisor.setOpen(false);
			}

			const reducesMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			box.scrollIntoView({ block: 'center', behavior: reducesMotion ? 'auto' : 'smooth' });
			box.classList.add(HIGHLIGHT_CLASS);
			window.setTimeout(() => box.classList.remove(HIGHLIGHT_CLASS), 2600);
		},

		/**
		 * Sends the quote request with the page's own form, so its checks run. What it refuses is said in the chat.
		 */
		submitQuote: function() {

			const form = module.getForm();
			const button = form?.querySelector('.button-commerce2-self-quote');

			if (!button || button.disabled) {
				chatadvisor.sayProblem(module.getText('notSent'));
				return;
			}

			let isLeaving = false;
			window.addEventListener('pagehide', () => { isLeaving = true; }, { once: true });

			form.requestSubmit(button);

			window.setTimeout(() => {
				// Still busy: the request is on its way
				if (isLeaving || button.classList.contains('is-busy')) {
					return;
				}
				const problems = Array.from(form.querySelectorAll('[aria-invalid="true"]'))
					.map((field) => document.getElementById(`${field.id}_error`)?.textContent.trim() ?? '')
					.filter((text, index, texts) => text !== '' && texts.indexOf(text) === index);
				chatadvisor.sayProblem([module.getText('notSent')].concat(problems).join(' '));
			}, SUBMIT_CHECK_MS);
		},

		/**
		 * @param {string} key
		 * @returns {string} A text the panel carries (data-text-*)
		 */
		getText: function(key) {
			const attribute = 'chatadvisorText' + key.charAt(0).toUpperCase() + key.slice(1);
			return document.querySelector('.chatadvisor-panel')?.dataset[attribute] ?? '';
		},

	};

	return module;

});
