/* global define: false, cbrequire: false */

/**
 * @module configbox/saveorder
 *
 * Save cart, in two places:
 *
 * The page (views/saveorder, initSaveOrderPage): the customer form of Save Order and Save. It stays for direct links
 * and for a browser without JavaScript.
 *
 * The dialog "Save your cart" over the cart (initSaveCartDialog). An element with the attribute data-cb-save-cart and
 * data-cart-id opens it - the cart's "Save cart for later" has both, and a store's own button can have them too. A link
 * keeps its address (the page): a click with a modifier key, or without this script, still goes there.
 * The server renders the dialog (saveorder/getSaveDialog, views/saveorder/tmpl/dialog.php) and decides what it shows:
 *  - a guest, or somebody whose account misses something the form asks for: the customer form of Save Order, with
 *    "Already have an account? Sign in" for a guest. Signing in happens in the same dialog (the store's sign-in card,
 *    configbox/loginForm); then the dialog loads again for the person, and what was typed fills the fields their
 *    account leaves empty;
 *  - somebody signed in with everything the form asks for: no form, the cart is saved at once.
 * Saving is the page's (saveorder/saveOrder through configbox/customerformpage): problems stand at their field,
 * nothing typed is lost. Once saved, the dialog says where the cart is found again, and a guest who got an account
 * is signed in on the page as well (configbox/loginModal::refreshSession).
 *
 * The dialog is a Bootstrap 5 modal at the end of the page (configbox/dialogHost): Escape and Cancel close it, a click
 * beside it does not (what was typed stays), the focus stays inside and goes back to the button that opened it.
 *
 * Event: `cbCartSaved` (native, bubbles up to the document) once a cart is saved in the dialog; `detail`: cartId,
 * accountUrl (where the saved cart is listed).
 */
define(['cbj', 'bootstrap', 'configbox/server', 'configbox/dialogHost', 'configbox/customerform', 'configbox/customerformpage'], function(cbj, bootstrap, server, dialogHost, customerForm, customerFormPage) {

	"use strict";

	/** What opens the dialog */
	const OPENERS = '[data-cb-save-cart]';

	/** The customer form's fields a person fills in or chooses - what a sign-in must not throw away */
	const FORM_FIELDS = 'input[name]:not([type=hidden]):not([type=password]):not([type=submit]):not([type=button]):not([type=file]), select[name], textarea[name]';

	/**
	 * A field's state in the form: what it holds now and what the page gave it. A radio group counts as one field
	 * (the chosen value), a checkbox holds '1' when ticked, '' when not.
	 * @param {HTMLElement} form
	 * @param {string} name
	 * @returns {{value: string, initial: string}|null}
	 */
	const readField = (form, name) => {
		const fields = Array.from(form.querySelectorAll(FORM_FIELDS)).filter((field) => field.name === name);
		const first = fields[0];
		if (!first) {
			return null;
		}
		if (first.type === 'radio') {
			return {
				value: fields.find((field) => field.checked)?.value ?? '',
				initial: fields.find((field) => field.defaultChecked)?.value ?? '',
			};
		}
		if (first.type === 'checkbox') {
			return {value: first.checked ? '1' : '', initial: first.defaultChecked ? '1' : ''};
		}
		if (first.tagName === 'SELECT') {
			const initial = Array.from(first.options).find((option) => option.defaultSelected) ?? first.options[0];
			return {value: first.value, initial: initial?.value ?? ''};
		}
		return {value: first.value.trim() === '' ? '' : first.value, initial: first.defaultValue.trim() === '' ? '' : first.defaultValue};
	};

	/**
	 * Puts a value into a field the way a person would, so the form's own reactions (the delivery address toggle,
	 * an enhanced select) follow. A value the field does not offer is left out.
	 * @param {HTMLElement} form
	 * @param {string} name
	 * @param {string} value
	 */
	const writeField = (form, name, value) => {
		const fields = Array.from(form.querySelectorAll(FORM_FIELDS)).filter((field) => field.name === name);
		const first = fields[0];
		if (!first || first.disabled) {
			return;
		}
		if (first.type === 'radio') {
			const choice = fields.find((field) => field.value === value);
			if (choice) {
				choice.checked = true;
				choice.dispatchEvent(new Event('change', {bubbles: true}));
			}
			return;
		}
		if (first.type === 'checkbox') {
			first.checked = (value !== '');
			first.dispatchEvent(new Event('change', {bubbles: true}));
			return;
		}
		if (first.tagName === 'SELECT') {
			if (!Array.from(first.options).some((option) => option.value === value)) {
				return;
			}
			if (first.tomselect) {
				first.tomselect.setValue(value);
			}
			else {
				first.value = value;
				first.dispatchEvent(new Event('change', {bubbles: true}));
			}
			return;
		}
		first.value = value;
		first.dispatchEvent(new Event('input', {bubbles: true}));
	};

	/**
	 * @param {string} id An AMD module
	 * @returns {Promise<Object>}
	 */
	const loadModule = (id) => new Promise((resolve, reject) => {
		cbrequire([id], resolve, reject);
	});

	/**
	 * @param {number} ms
	 * @returns {Promise<void>}
	 */
	const wait = (ms) => new Promise((resolve) => {
		setTimeout(resolve, ms);
	});

	/**
	 * @param {HTMLElement} element
	 * @param {boolean} busy
	 */
	const setBusy = (element, busy) => {
		element.classList.toggle('is-busy', busy);
		if (busy) {
			element.setAttribute('aria-busy', 'true');
		}
		else {
			element.removeAttribute('aria-busy');
		}
	};

	/**
	 * Loads the stylesheets the dialog's views ask for (data-stylesheets) before the dialog shows, so that nothing in it
	 * changes its look once it is open.
	 * @param {ParentNode} root
	 * @returns {Promise<void>}
	 */
	const loadStylesheets = (root) => {

		const urls = new Set();

		root.querySelectorAll('[data-stylesheets]').forEach((element) => {
			try {
				JSON.parse(element.dataset.stylesheets || '[]').forEach((url) => urls.add(url));
			}
			catch (e) {
				// Nothing to load from that one
			}
		});

		const loads = [...urls]
			.filter((url) => !document.querySelector(`link[href="${CSS.escape(url)}"]`))
			.map((url) => new Promise((resolve) => {
				// Before the store's custom.css, which keeps the last word
				const link = server.insertStylesheet(url);
				link.addEventListener('load', () => resolve());
				link.addEventListener('error', () => resolve());
			}));

		return Promise.race([Promise.all(loads).then(() => undefined), wait(4000)]);
	};

	/**
	 * The dialog's views (the customer form) are set up by main.js on cbViewInjected; this waits until their init calls
	 * ran (view-init-done), so that the lists are searchable before anybody sees them.
	 * @param {HTMLElement} root
	 * @returns {Promise<void>}
	 */
	const setUpViews = (root) => {

		cbj(document).trigger('cbViewInjected');

		const views = [...root.querySelectorAll('.kenedo-view')];
		const done = new Promise((resolve) => {
			const check = () => {
				if (views.every((view) => view.classList.contains('view-init-done'))) {
					resolve();
					return;
				}
				setTimeout(check, 25);
			};
			check();
		});

		return Promise.race([done, wait(4000)]);
	};

	/**
	 * @exports configbox/saveorder
	 */
	const module = {

		initSaveOrderPage: function() {
			cbj(document).on('click', '.view-saveorder .trigger-save-order', module.onSaveOrder);
		},

		onSaveOrder: function() {
			customerFormPage.submit(this, this.closest('.view-saveorder'), 'saveorder', 'saveOrder');
		},

		/** Once per document: everything is bound to the document, so a cart put in place later keeps working. */
		initSaveCartDialog: function() {

			if (document.documentElement.dataset.cbSaveCartDialog === '1') {
				return;
			}

			document.documentElement.dataset.cbSaveCartDialog = '1';

			document.addEventListener('click', module.onOpenerClick);

			cbj(document).on('click', '.cb-save-cart-dialog .trigger-save-cart', function() {
				module.save(this.closest('.cb-save-cart-dialog'));
			});

			cbj(document).on('click', '.cb-save-cart-dialog .trigger-save-cart-sign-in', function() {
				module.showSignIn(this.closest('.cb-save-cart-dialog'), this);
			});

			cbj(document).on('click', '.cb-save-cart-dialog .trigger-save-cart-back', function() {
				const dialog = this.closest('.cb-save-cart-dialog');
				module.showPanel(dialog, 'form');
				dialog.querySelector('.trigger-save-cart-sign-in')?.focus();
			});

			// Enter in a field saves, as in a form (not in a searchable list's own field)
			cbj(document).on('keydown', '.cb-save-cart-dialog .cb-save-cart-form input', function(event) {
				if (event.key !== 'Enter' || event.isComposing || this.closest('.ts-wrapper, .ts-dropdown') || ['checkbox', 'radio', 'button'].includes(this.type)) {
					return;
				}
				event.preventDefault();
				module.save(this.closest('.cb-save-cart-dialog'));
			});

		},

		/**
		 * @param {MouseEvent} event
		 */
		onOpenerClick: function(event) {

			const opener = event.target.closest ? event.target.closest(OPENERS) : null;

			if (!opener || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
				return;
			}

			event.preventDefault();
			module.open(opener);
		},

		/**
		 * Asks the server for the dialog and opens it. The opener shows busy meanwhile.
		 * @param {HTMLElement} opener With data-cart-id
		 * @returns {Promise<void>}
		 */
		open: async function(opener) {

			if (opener.getAttribute('aria-busy') === 'true' || document.querySelector('.cb-save-cart-dialog')) {
				return;
			}

			setBusy(opener, true);

			let response = null;

			try {
				response = await server.request('saveorder', 'getSaveDialog', {cart_id: opener.dataset.cartId || ''});
			}
			catch (error) {
				response = null;
			}

			if (!response?.ok || !response.data.html) {
				setBusy(opener, false);
				module.refuse(opener, response);
				return;
			}

			const template = document.createElement('template');
			template.innerHTML = response.data.html.trim();
			const root = template.content.firstElementChild;
			const dialog = root.querySelector('.cb-save-cart-dialog');

			await loadStylesheets(root);
			dialogHost.add(root);
			await setUpViews(root);

			setBusy(opener, false);
			module.show(root, dialog, opener);
		},

		/**
		 * The dialog cannot open: the reason in the store's message dialog where the page has one, else the page, which
		 * says it itself.
		 * @param {HTMLElement} opener
		 * @param {?CbResponse} response
		 */
		refuse: async function(opener, response) {

			if (response && response.errors.length && document.getElementById('cb-dialog-error')) {
				const storeDialog = await loadModule('configbox/dialog');
				storeDialog.open('cb-dialog-error', response.errors.join(' '));
				return;
			}

			if (opener.getAttribute('href')) {
				window.location.assign(opener.getAttribute('href'));
			}
		},

		/**
		 * @param {HTMLElement} root The dialog's host (.cb-dialog-host)
		 * @param {HTMLElement} dialog The .modal
		 * @param {HTMLElement} opener
		 */
		show: function(root, dialog, opener) {

			module.showPanel(dialog, module.getFirstPanel(dialog));

			// A click beside the dialog does not throw away what was typed; Escape and Cancel close it.
			const instance = new bootstrap.Modal(dialog, {backdrop: 'static'});

			// Bootstrap 5 dispatches native events - jQuery's .on() does not hear them.
			dialog.addEventListener('shown.bs.modal', () => {
				if (dialog.dataset.saveAtOnce === '1') {
					module.save(dialog);
				}
				else {
					module.focusForm(dialog);
				}
			});

			dialog.addEventListener('hidden.bs.modal', () => {
				instance.dispose();
				root.remove();
				// Signed in on the way: the cart's prices, taxes and ways out follow the account
				if (dialog.dataset.signedIn === '1') {
					document.dispatchEvent(new CustomEvent('cbCartSignedIn'));
				}
				// The cart may have been put in place meanwhile: then its new button gets the focus
				(opener.isConnected ? opener : document.querySelector(OPENERS))?.focus();
			});

			// The sign-in card in the dialog says it is done
			dialog.addEventListener('cb-login-success', (event) => {
				module.onSignedIn(dialog, event.detail || {});
			});

			instance.show();
		},

		/**
		 * Shows one panel (data-save-cart-panel: form, sign-in, saving, saved) and its buttons.
		 * @param {HTMLElement} dialog
		 * @param {string} name
		 */
		showPanel: function(dialog, name) {

			dialog.querySelectorAll('[data-save-cart-panel]').forEach((panel) => {
				panel.hidden = (panel.dataset.saveCartPanel !== name);
			});

			const footer = dialog.querySelector('.modal-footer');
			if (footer) {
				footer.hidden = (footer.querySelector(`[data-save-cart-panel="${name}"]`) === null);
			}
		},

		/**
		 * @param {HTMLElement} dialog
		 * @returns {string} The panel the dialog starts with: saving where it saves at once, else the form
		 */
		getFirstPanel: function(dialog) {
			return (dialog.dataset.saveAtOnce === '1') ? 'saving' : 'form';
		},

		/**
		 * @param {HTMLElement} dialog
		 */
		focusForm: function(dialog) {
			const fields = dialog.querySelectorAll('.cb-save-cart-form .customer-field:not(.unused-field) :is(input:not([type=hidden]), select, textarea)');
			const first = [...fields].find((field) => !field.disabled && field.getClientRects().length > 0);
			(first ?? dialog.querySelector('.trigger-save-cart'))?.focus();
		},

		/**
		 * Sends the form (also the hidden one, when the dialog saves at once).
		 * @param {HTMLElement} dialog
		 * @returns {Promise<void>}
		 */
		save: async function(dialog) {

			const panel = dialog.querySelector('.cb-save-cart-form-panel');
			const button = dialog.querySelector('.trigger-save-cart');
			const atOnce = (panel.hidden === true);

			const response = await customerFormPage.submit(button, panel, 'saveorder', 'saveOrder', {}, {
				onSuccess: (answer) => module.onSaved(dialog, answer)
			});

			// The address has an account: its sign-in takes the form's place, what was typed stays
			if (Object.values(response?.validationIssues ?? {}).some((issue) => (issue.errorCode || issue.code) === 'ACCOUNT_EXISTS')) {
				await module.showSignIn(dialog, dialog.querySelector('.trigger-save-cart-sign-in'), true);
				return;
			}

			if (atOnce && response?.ok !== true) {
				// The server wants something after all: the form, with the problem where it belongs
				module.showPanel(dialog, 'form');
				if (response === null) {
					customerForm.validate();
				}
				else if (response.validationIssues.length) {
					customerForm.showFirstIssue();
				}
				else {
					module.focusForm(dialog);
				}
			}
		},

		/**
		 * @param {HTMLElement} dialog
		 * @param {CbResponse} response saveOrder's answer
		 * @returns {Promise<void>}
		 */
		onSaved: async function(dialog, response) {

			const data = response.data || {};
			const accountLink = dialog.querySelector('.cb-save-cart-to-account');

			if (accountLink && data.redirectUrl) {
				accountLink.href = data.redirectUrl;
			}

			// A guest got an account and is signed in now: the page around says so too
			if (data.signedInNow) {
				const loginModal = await loadModule('configbox/loginModal');
				await loginModal.refreshSession(data);
				dialog.dataset.signedIn = '1';
			}

			module.showPanel(dialog, 'saved');
			dialog.querySelector('.cb-save-cart-saved-title')?.focus();

			dialog.dispatchEvent(new CustomEvent('cbCartSaved', {
				bubbles: true,
				detail: {cartId: Number(dialog.dataset.cartId), accountUrl: accountLink?.href ?? data.redirectUrl ?? ''}
			}));
		},

		/**
		 * "Already have an account? Sign in": the store's sign-in card takes the form's place in the dialog. The form
		 * stays as it is behind it ("Back to the form").
		 * @param {HTMLElement} dialog
		 * @param {HTMLElement} button
		 * @param {boolean=} accountExists The address typed has an account: said above the card
		 * @returns {Promise<void>}
		 */
		showSignIn: async function(dialog, button, accountExists) {

			if (button.getAttribute('aria-busy') === 'true') {
				return;
			}

			setBusy(button, true);

			try {

				const loginForm = await loadModule('configbox/loginForm');
				const response = await server.request('user', 'getLoginForm', {return_success: window.location.href});

				if (!response.ok) {
					module.sayFailure(dialog, response.errors);
					return;
				}

				// Signed in meanwhile (another tab)
				if (response.data.loggedIn === true) {
					await module.reload(dialog);
					return;
				}

				const panel = dialog.querySelector('.cb-save-cart-sign-in-card');
				panel.innerHTML = response.data.html;
				loginForm.initLoginForms();

				// The address typed into the form is the one to sign in with
				const typedEmail = dialog.querySelector('.cb-save-cart-form [name="billing_email"]')?.value.trim() ?? '';
				const emailField = panel.querySelector('input[name=email]');
				if (emailField && typedEmail !== '') {
					emailField.value = typedEmail;
				}

				dialog.querySelector('.cb-save-cart-account-exists').hidden = !accountExists;
				module.showPanel(dialog, 'sign-in');
				((typedEmail !== '') ? panel.querySelector('input[name=password]') : emailField)?.focus();

			}
			catch (error) {
				module.sayFailure(dialog, []);
			}
			finally {
				setBusy(button, false);
			}
		},

		/**
		 * @param {HTMLElement} dialog
		 * @param {string[]} errors
		 */
		sayFailure: function(dialog, errors) {
			const failure = dialog.querySelector('.cb-request-failure');
			if (failure) {
				failure.textContent = errors.length ? errors.join(' ') : (failure.dataset.textFailed ?? '');
				failure.hidden = false;
			}
		},

		/**
		 * Signed in with the card in the dialog: the page's session first, then the dialog for this person.
		 * @param {HTMLElement} dialog
		 * @param {Object} data loginUser's answer
		 * @returns {Promise<void>}
		 */
		onSignedIn: async function(dialog, data) {
			const loginModal = await loadModule('configbox/loginModal');
			await loginModal.refreshSession(data);
			dialog.dataset.signedIn = '1';
			await module.reload(dialog);
		},

		/**
		 * Loads the dialog's content again (after a sign-in): the form with the person's data, and what was typed in
		 * the fields their account leaves empty - or, with everything there, saves at once. The sign-in card's button
		 * stays busy until then.
		 * @param {HTMLElement} dialog
		 * @returns {Promise<void>}
		 */
		reload: async function(dialog) {

			const typed = module.getTypedValues(dialog);
			let response = null;

			try {
				response = await server.request('saveorder', 'getSaveDialog', {cart_id: dialog.dataset.cartId});
			}
			catch (error) {
				response = null;
			}

			if (!response?.ok || !response.data.html) {
				module.showPanel(dialog, 'form');
				module.sayFailure(dialog, response?.errors ?? []);
				return;
			}

			const template = document.createElement('template');
			template.innerHTML = response.data.html.trim();
			const fresh = template.content.querySelector('.cb-save-cart-dialog');

			await loadStylesheets(template.content);

			dialog.querySelector('.modal-content').replaceWith(fresh.querySelector('.modal-content'));
			dialog.dataset.saveAtOnce = fresh.dataset.saveAtOnce;
			module.showPanel(dialog, module.getFirstPanel(dialog));

			await setUpViews(dialog);
			module.restoreTypedValues(dialog, typed);

			if (dialog.dataset.saveAtOnce === '1') {
				module.save(dialog);
			}
			else {
				module.focusForm(dialog);
			}
		},

		/**
		 * What the person filled in or chose in the form before signing in: each field whose value is not the one
		 * the page gave it, with that first value (what "left unset" means for this field).
		 * @param {HTMLElement} dialog
		 * @returns {Object<string, {value: string, initial: string}>} By field name
		 */
		getTypedValues: function(dialog) {
			const form = dialog.querySelector('.cb-save-cart-form');
			const values = {};
			if (!form) {
				return values;
			}
			form.querySelectorAll(FORM_FIELDS).forEach((field) => {
				if (values[field.name]) {
					return;
				}
				const state = readField(form, field.name);
				if (state && state.value !== state.initial) {
					values[field.name] = state;
				}
			});
			return values;
		},

		/**
		 * Puts what the person filled in or chose into the fields the account leaves unset: empty, or still at what
		 * the form gave before the sign-in (a select's default, the newsletter's "No", an unticked box).
		 * @param {HTMLElement} dialog
		 * @param {Object<string, {value: string, initial: string}>} values
		 */
		restoreTypedValues: function(dialog, values) {
			const form = dialog.querySelector('.cb-save-cart-form');
			if (!form) {
				return;
			}
			Object.entries(values).forEach(([name, typed]) => {
				const now = readField(form, name);
				if (now && now.value !== typed.value && (now.value === '' || now.value === typed.initial)) {
					writeField(form, name, typed.value);
				}
			});
		}

	};

	return module;

});
