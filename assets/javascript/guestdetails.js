/* global define */

/**
 * @module configbox/guestdetails
 *
 * "Your details" of a visitor (views/commerce2guestdetails) in the Commerce checkout, the quote request and the
 * configurator's dialog "Add to a quote":
 *
 *  - Before the form is sent the server looks at the details (commerce2checkout::checkGuestDetails()), and at the
 *    address as soon as it is entered. The task behind the form checks everything again, so a check that could not be
 *    asked for does not stop anybody.
 *  - An address that has a customer account opens the sign-in in place, under the e-mail field: the sign-in card
 *    (user/getLoginForm with in_place, configbox/loginForm: password, second step, passkey, forgotten password). So
 *    does the line under the title. After it the page opens again at the same place, as the customer's own.
 *  - What was typed is kept for that (sessionStorage of this tab) and put back once (restore()); what the server kept
 *    for a page it sent the visitor back to (the form's data-kept) is put back the same way. Where the total is
 *    another one for the customer, a sentence says so (sayPricesChanged()).
 *
 * Hooks: .commerce2-guest-details (the block), #guest_email_error (the message at the address),
 * .commerce2-guest-signin-link (the line under the title, aria-expanded), .commerce2-guest-signin-place (the sign-in;
 * data-sign-in-ready="1" once its card is there), .commerce2-signed-in-notice (the sentence about the prices).
 */
define(['configbox/server', 'configbox/fielderrors', 'configbox/loginForm', 'configbox/loginModal'], function(server, fieldErrors, loginForm, loginModal) {

	"use strict";

	const BLOCK = '.commerce2-guest-details';
	const PLACE = '.commerce2-guest-signin-place';

	/** One store for the pages: somebody who signs in during one may go on with the other */
	const KEY = 'cbx-guest-typed';

	/** What is kept: the details, a new address, the method, the reference and the note */
	const KEPT_NAMES = /^(guest|ship|bill)_|^(same_as_billing|payment_provider_id|customer_reference|buyer_note)$/;

	const ACCOUNT_EXISTS = 'ACCOUNT_EXISTS';

	/** The total of a checkout page, in the line that folds the summary on a phone */
	const getTotal = () => document.querySelector('.commerce2-summary-toggle-total')?.textContent.trim() ?? '';

	const module = {

		/** Counts the looks at the address, so the answer to an older one is not shown for a newer address. */
		checks: 0,

		/** @type {?{total: string, text: string}} what was shown before a sign-in, from restore() to sayPricesChanged() */
		before: null,

		/**
		 * @param {HTMLFormElement} form
		 * @returns {?HTMLElement} null for somebody who is signed in
		 */
		getBlock: function(form) {
			return form.querySelector(BLOCK);
		},

		/**
		 * Binds the block of a page's form.
		 *
		 * @param {HTMLElement} view what holds the form
		 * @param {HTMLFormElement} form
		 * @param {function(Object): void} [onSignedIn] what comes after the sign-in in place, with its answer; without it
		 *        the page opens again with what was typed
		 */
		init: function(view, form, onSignedIn) {

			const block = module.getBlock(form);
			if (!block) {
				return;
			}

			const email = block.querySelector('[name="guest_email"]');

			// With the script the line opens something here: a button that says whether it is open
			const line = block.querySelector('.commerce2-guest-signin-link');
			if (line) {
				line.setAttribute('role', 'button');
				line.setAttribute('aria-expanded', 'false');
				line.setAttribute('aria-controls', block.querySelector(PLACE).id);
				line.addEventListener('keydown', (event) => {
					if (event.key === ' ') {
						event.preventDefault();
						line.click();
					}
				});
			}

			block.addEventListener('input', (event) => {
				if (event.target.closest(PLACE)) {
					return;
				}
				fieldErrors.clearMark(event.target);
				if (event.target === email) {
					module.syncEmail(block);
				}
			});

			email.addEventListener('change', async () => {
				if (fieldErrors.getProblem(email) !== '') {
					return;
				}
				const check = ++module.checks;
				const issues = await module.askServer(form);
				if (check !== module.checks) {
					return;
				}
				// Only what the address itself says: the other fields are not filled in yet
				if (issues.guest_email?.code === ACCOUNT_EXISTS) {
					module.openSignIn(block, true);
				}
				else if (block.querySelector(PLACE).dataset.exists === '1') {
					module.closeSignIn(block);
				}
			});

			view.addEventListener('click', (event) => {

				if (event.target.closest('.commerce2-guest-signin-link')) {
					event.preventDefault();
					if (block.querySelector(PLACE).hidden) {
						module.openSignIn(block, false, true);
					}
					else {
						module.closeSignIn(block);
					}
				}

				if (event.target.closest('.cb-login-continue')) {
					module.closeSignIn(block);
					(Array.from(block.querySelectorAll('[data-required]')).find((field) => field.value.trim() === '') ?? email).focus();
				}

				if (event.target.closest('.cb-login-other-email')) {
					module.closeSignIn(block);
					email.value = '';
					email.focus();
				}
			});

			block.addEventListener('cb-login-success', (event) => {

				if (onSignedIn) {
					module.keep(form);
					onSignedIn(event.detail ?? {});
					return;
				}

				// The same page as the customer's: their addresses, prices and a new form token
				module.keep(form);
				window.location.assign(block.dataset.returnUrl || window.location.href);
				if (window.location.hash !== '') {
					window.location.reload();
				}
			});
		},

		/**
		 * Opens the sign-in under the e-mail field.
		 *
		 * @param {HTMLElement} block
		 * @param {boolean} exists Whether the address typed has an account; else the visitor asked for the sign-in
		 * @param {boolean} [takeFocus] into the password, or the address while it is empty
		 * @returns {Promise<void>}
		 */
		openSignIn: async function(block, exists, takeFocus) {

			const place = block.querySelector(PLACE);
			const email = block.querySelector('[name="guest_email"]');

			place.dataset.exists = exists ? '1' : '0';

			if (place.childElementCount === 0) {

				const field = place.closest('.commerce2-field');
				let response = null;
				field.setAttribute('aria-busy', 'true');
				try {
					// Shown once its styles apply, never before
					[response] = await Promise.all([
						server.request('user', 'getLoginForm', { in_place: 1, return_success: block.dataset.returnUrl || window.location.href }),
						loginModal.ensureStylesheet()
					]);
				}
				catch (error) {
					response = null;
				}
				field.removeAttribute('aria-busy');

				if (!response?.ok) {
					// No card: the sign-in page does it
					window.location.assign(block.querySelector('.commerce2-guest-signin-link').href);
					return;
				}

				if (response.data.loggedIn === true) {
					// Signed in in another tab meanwhile
					block.dispatchEvent(new CustomEvent('cb-login-success', { detail: response.data }));
					return;
				}

				// Two answers may come at once: the first one stays
				if (place.childElementCount === 0) {
					// Made apart and put in place then: a form within markup that is parsed in a form would be dropped
					const card = document.createElement('div');
					card.innerHTML = response.data.html;
					place.replaceChildren(...card.children);
					loginForm.initLoginForms();
				}
			}

			const lead = place.querySelector('.cb-login-inplace-lead');
			if (lead) {
				lead.textContent = exists ? lead.dataset.textExists : lead.dataset.textOpen;
			}
			// An address with an account cannot go on without it, and the line above would be a second way to the same
			block.querySelector('.commerce2-guest-signin')?.toggleAttribute('hidden', exists);
			place.querySelector('.cb-login-other-email')?.toggleAttribute('hidden', !exists);
			place.querySelector('.cb-login-continue')?.toggleAttribute('hidden', exists);

			fieldErrors.setMark(email, '');
			module.syncEmail(block);
			place.hidden = false;
			place.closest('.commerce2-field').classList.add('has-sign-in');
			place.dataset.signInReady = '1';
			block.querySelector('.commerce2-guest-signin-link')?.setAttribute('aria-expanded', 'true');

			if (takeFocus) {
				(email.value.trim() === '' ? email : place.querySelector('input[name="password"]')).focus();
			}
		},

		/**
		 * @param {HTMLElement} block
		 */
		closeSignIn: function(block) {
			const place = block.querySelector(PLACE);
			place.hidden = true;
			place.dataset.exists = '0';
			block.querySelector('.commerce2-guest-signin')?.removeAttribute('hidden');
			place.closest('.commerce2-field').classList.remove('has-sign-in');
			// The next one starts with an empty password, whatever step this one had reached
			place.replaceChildren();
			delete place.dataset.signInReady;
			block.querySelector('.commerce2-guest-signin-link')?.setAttribute('aria-expanded', 'false');
		},

		/**
		 * The card signs in with the address in the field above it.
		 *
		 * @param {HTMLElement} block
		 */
		syncEmail: function(block) {
			const own = block.querySelector(`${PLACE} input[name="email"]`);
			if (own) {
				own.value = block.querySelector('[name="guest_email"]').value.trim();
			}
		},

		/**
		 * The block's fields as they are, without asking the server: required and the form of an e-mail address.
		 *
		 * @param {HTMLFormElement} form
		 * @returns {boolean} true when nothing is missing; what is, is marked
		 */
		checkFields: function(form) {

			let complete = true;

			module.getBlock(form).querySelectorAll('[data-required]').forEach((field) => {
				const message = fieldErrors.getProblem(field);
				fieldErrors.setMark(field, message);
				complete = complete && message === '';
			});

			return complete;
		},

		/**
		 * @param {HTMLFormElement} form
		 * @returns {Object<string, string>} The details as they are posted
		 */
		getDetails: function(form) {
			const details = {};
			module.getBlock(form).querySelectorAll('[name^="guest_"]').forEach((field) => { details[field.name] = field.value; });
			return details;
		},

		/**
		 * Asks the server about the details and shows what it finds.
		 *
		 * @param {HTMLFormElement} form
		 * @returns {Promise<boolean>} true when the form can be sent
		 */
		check: async function(form) {

			if (!module.getBlock(form)) {
				return true;
			}

			module.checks++;
			const issues = await module.askServer(form);
			module.showIssues(form, issues);

			return Object.keys(issues).length === 0;
		},

		/**
		 * @param {HTMLFormElement} form
		 * @returns {Promise<Object<string, {code: string, message: string}>>} Empty when all is well, or nobody answered
		 */
		askServer: async function(form) {
			try {
				const result = await server.requestUrl(module.getBlock(form).dataset.checkUrl, Object.assign({ output_mode: 'view_only' }, module.getDetails(form)));
				return result.ok ? (result.data?.issues ?? {}) : {};
			}
			catch (error) {
				return {};
			}
		},

		/**
		 * Puts what the server said at the fields: an address with an account opens the sign-in.
		 *
		 * @param {HTMLFormElement} form
		 * @param {Object<string, {code: string, message: string}>} issues
		 */
		showIssues: function(form, issues) {

			const block = module.getBlock(form);

			Object.entries(issues).forEach(([name, issue]) => {
				if (issue.code === ACCOUNT_EXISTS) {
					module.openSignIn(block, true, true);
					return;
				}
				const field = block.querySelector(`[name="${name}"]`);
				if (field) {
					fieldErrors.setMark(field, issue.message);
				}
			});
		},

		/**
		 * @param {HTMLFormElement} form
		 */
		keep: function(form) {

			const values = {};

			form.querySelectorAll('[name]').forEach((field) => {
				if (!KEPT_NAMES.test(field.name) || (field.type === 'radio' && !field.checked)) {
					return;
				}
				values[field.name] = (field.type === 'checkbox') ? (field.checked ? '1' : '0') : field.value;
			});

			const before = { total: getTotal(), text: module.getBlock(form)?.dataset.textPricesChanged ?? '' };

			try {
				window.sessionStorage.setItem(KEY, JSON.stringify({ values: values, before: before }));
			}
			catch (e) {
				// storage off or full: the fields start empty again
			}
		},

		/**
		 * Puts back what was typed, into fields that are empty.
		 *
		 * @param {HTMLFormElement} form
		 * @param {function(HTMLSelectElement): void} [onPlace] called for a country or state put back, before the state or county in it is
		 * @returns {boolean} Whether there was something
		 */
		restore: function(form, onPlace) {

			let values = null;
			module.before = null;

			try {
				values = JSON.parse(form.dataset.kept || 'null');
				const kept = JSON.parse(window.sessionStorage.getItem(KEY) || 'null');
				window.sessionStorage.removeItem(KEY);
				if (kept && (!values || Object.keys(values).length === 0)) {
					values = kept.values;
					module.before = kept.before;
				}
			}
			catch (e) {
				// storage off: what the server kept, if anything
			}

			if (!values || Object.keys(values).length === 0) {
				return false;
			}

			// The states of a country are there once it is chosen, the counties of a state likewise
			const getLevel = (name) => ['_subdivision_code', '_county_id'].findIndex((end) => name.endsWith(end)) + 1;

			Object.keys(values).sort((a, b) => getLevel(a) - getLevel(b)).forEach((name) => {

				const value = String(values[name]);

				form.querySelectorAll(`[name="${CSS.escape(name)}"]`).forEach((field) => {

					if (field.type === 'radio') {
						field.checked = field.value === value;
					}
					else if (field.type === 'checkbox') {
						field.checked = value === '1';
					}
					else if ((field.type !== 'hidden' || field.closest('[data-cb-phone]')) && field.value === '') {
						if (field.tomselect) {
							field.tomselect.setValue(value, true);
						}
						else {
							field.value = value;
						}
						if (value !== '' && field.matches('.commerce2-country-select, [name$="_subdivision_code"]')) {
							onPlace?.(field);
						}
					}
				});
			});

			return true;
		},

		/**
		 * After a sign-in in place: where the customer's total is another one than the visitor's was, the page says so.
		 *
		 * @param {HTMLElement} view
		 * @param {HTMLFormElement} form
		 */
		sayPricesChanged: function(view, form) {

			const before = module.before;
			module.before = null;

			if (!before?.text || !before.total || getTotal() === before.total || module.getBlock(form)) {
				return;
			}

			const notice = document.createElement('p');
			notice.className = 'cb-notice commerce2-signed-in-notice';
			notice.setAttribute('role', 'status');
			notice.textContent = before.text;
			view.querySelector('.commerce2-checkout-main')?.prepend(notice);
		}

	};

	return module;
});
