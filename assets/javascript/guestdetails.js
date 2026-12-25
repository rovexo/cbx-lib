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
 *  - "Have an account? Sign in" on the title row (a link to the sign-in page without the script) switches the card to
 *    the sign-in, which is in the page from the start: the title says "Sign in", the details are hidden (kept, not
 *    emptied) and the address typed is carried into the sign-in's e-mail field. "Continue as a guest" switches back. An
 *    address that has a customer account gets a notice under the field (part accountnotice) with "Sign in", which
 *    switches the card with that address; the visitor may also carry on (the order itself still asks for the sign-in,
 *    as the server refuses a guest order for an address with an account). The sign-in is configbox/loginForm's
 *    card (password, second step, passkey, forgotten password); its fields belong to forms after the page's form.
 *  - After the sign-in the page opens again at the same place, as the customer's own. What was typed is kept for that
 *    (sessionStorage of this tab) and put back once (restore()); what the server kept for a page it sent the visitor back
 *    to (the form's data-kept) is put back the same way. Where the total is another one for the customer, a sentence
 *    says so (sayPricesChanged()).
 *
 * Hooks: .commerce2-guest-details (the card; data-mode="details" or "signin"), #guest_email_error (the message at the
 * address), .commerce2-guest-signin-link (the line on the title row, aria-expanded), .commerce2-guest-fields (the
 * details), .commerce2-guest-signin-card (the sign-in), .commerce2-guest-signin-close ("Continue as a guest"),
 * .commerce2-guest-account-notice and .commerce2-guest-account-signin (the notice under the address),
 * .commerce2-signed-in-notice (the sentence about the prices).
 *
 * Event: `cb-guest-mode`, native and bubbling, on the card whenever it switches (detail: {mode: 'details' | 'signin',
 * exists: whether the address typed has an account}); `cb-guest-account-notice` when the notice under the address shows
 * or goes (detail: {shown}). The sign-in's own events (`cb-login-panel`, `cb-login-success`)
 * bubble through the card as well.
 */
define(['configbox/server', 'configbox/fielderrors', 'configbox/loginForm', 'configbox/loginModal'], function(server, fieldErrors, loginForm, loginModal) {

	"use strict";

	const BLOCK = '.commerce2-guest-details';
	const CARD = '.commerce2-guest-signin-card';

	/** One store for the pages: somebody who signs in during one may go on with the other */
	const KEY = 'cbx-guest-typed';

	/** What is kept: the details, a new address, the method, the reference and the note */
	const KEPT_NAMES = /^(guest|ship|bill)_|^(same_as_billing|payment_provider_id|customer_reference|buyer_note)$/;

	const ACCOUNT_EXISTS = 'ACCOUNT_EXISTS';

	/** The total of a checkout page, in the line that folds the summary on a phone */
	const getTotal = () => document.querySelector('.commerce2-summary-toggle-total')?.textContent.trim() ?? '';

	/**
	 * Says which step the card shows in its title: details, signin, second or recover (the title's data-text-*).
	 * @param {HTMLElement} block
	 * @param {string} step
	 */
	const setTitle = (block, step) => {
		const title = block.querySelector('.commerce2-section-title');
		const text = title?.getAttribute(`data-text-${step}`);
		if (text) {
			title.textContent = text;
		}
	};

	/** @returns {boolean} whether the card's sign-in can work here: its forms are on the page (a page template of a store may lack them) */
	const hasSignIn = (block) => {
		const part = block.querySelector(`${CARD} [data-form-part]`);
		return part !== null && document.getElementById(part.dataset.formPart) instanceof HTMLFormElement;
	};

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
		 * @param {function(Object): void} [onSignedIn] what comes after the sign-in in the card, with its answer; without
		 *        it the page opens again with what was typed
		 */
		init: function(view, form, onSignedIn) {

			const block = module.getBlock(form);
			if (!block || block.dataset.guestBound === '1') {
				return;
			}
			block.dataset.guestBound = '1';

			const email = block.querySelector('[name="guest_email"]');
			const signIn = hasSignIn(block);

			// With the script the link switches the card; without the card's forms it stays the way to the sign-in page
			const line = block.querySelector('.commerce2-guest-signin-link');
			if (line && signIn) {
				line.setAttribute('role', 'button');
				line.setAttribute('aria-expanded', 'false');
				line.addEventListener('keydown', (event) => {
					if (event.key === ' ') {
						event.preventDefault();
						line.click();
					}
				});
			}

			if (signIn) {
				loginForm.initLoginForms();
			}

			block.addEventListener('input', (event) => {
				if (event.target.closest(CARD)) {
					return;
				}
				fieldErrors.clearMark(event.target);
				if (event.target === email) {
					module.showAccountNotice(block, false);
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
				// Only what the address itself says: the other fields are not filled in yet. An address with an account gets
				// the notice under the field; the visitor signs in from there or carries on.
				module.showAccountNotice(block, issues.guest_email?.code === ACCOUNT_EXISTS);
			});

			view.addEventListener('click', (event) => {

				if (event.target.closest('.commerce2-guest-signin-link') && signIn) {
					event.preventDefault();
					module.openSignIn(block, false, true);
				}

				if (event.target.closest('.commerce2-guest-account-signin')) {
					module.openSignIn(block, true, true);
				}

				if (event.target.closest('.commerce2-guest-signin-close')) {
					module.closeSignIn(block);
					(Array.from(block.querySelectorAll('.commerce2-guest-fields [data-required]')).find((field) => field.value.trim() === '') ?? email).focus();
				}

				if (event.target.closest(`${CARD} .cb-login-other-email`)) {
					module.closeSignIn(block);
					module.showAccountNotice(block, false);
					email.value = '';
					email.focus();
				}
			});

			// The sign-in's steps name themselves in the card's title
			block.addEventListener('cb-login-panel', (event) => {
				setTitle(block, event.detail?.panel ?? 'signin');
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
		 * Shows or hides the notice under the e-mail field that the address typed has an account (part accountnotice).
		 *
		 * @param {HTMLElement} block
		 * @param {boolean} show
		 */
		showAccountNotice: function(block, show) {
			const notice = block.querySelector('.commerce2-guest-account-notice');
			if (notice && notice.hidden === show) {
				notice.hidden = !show;
				block.dispatchEvent(new CustomEvent('cb-guest-account-notice', { bubbles: true, detail: { shown: show } }));
			}
		},

		/**
		 * Switches the card to the sign-in, with the address typed under the details.
		 *
		 * @param {HTMLElement} block
		 * @param {boolean} exists Whether the address typed has an account; else the visitor asked for the sign-in
		 * @param {boolean} [takeFocus] into the password, or the address while it is empty
		 * @returns {Promise<void>}
		 */
		openSignIn: async function(block, exists, takeFocus) {

			const card = block.querySelector(CARD);
			const guestEmail = block.querySelector('[name="guest_email"]');

			if (!card || !hasSignIn(block)) {
				// No card here: the sign-in page does it
				const link = block.querySelector('.commerce2-guest-signin-link');
				if (link) {
					window.location.assign(link.href);
				}
				return;
			}

			// In a dialog on a page without the card's styles: shown once they apply, never before. The link says it is
			// busy meanwhile.
			const link = block.querySelector('.commerce2-guest-signin-link');
			link?.setAttribute('aria-busy', 'true');
			await loginModal.ensureStylesheet();
			link?.removeAttribute('aria-busy');

			const email = card.querySelector('.cb-login-form input[name="email"]');
			const password = card.querySelector('.cb-login-form input[name="password"]');
			const typed = guestEmail.value.trim();
			if (typed !== '') {
				email.value = typed;
			}

			const lead = card.querySelector('.commerce2-guest-signin-lead');
			if (lead) {
				lead.textContent = exists ? lead.dataset.textExists : lead.dataset.textOpen;
			}
			// An address with an account cannot go on as a guest: another address can
			card.querySelector('.commerce2-guest-signin-close')?.closest('p')?.toggleAttribute('hidden', exists);
			card.querySelector('.cb-login-other-email')?.closest('p')?.toggleAttribute('hidden', !exists);

			fieldErrors.setMark(guestEmail, '');
			block.querySelector('.commerce2-guest-fields').hidden = true;
			block.querySelector('.commerce2-guest-signin')?.setAttribute('hidden', '');
			card.hidden = false;
			block.dataset.mode = 'signin';
			setTitle(block, 'signin');
			block.querySelector('.commerce2-guest-signin-link')?.setAttribute('aria-expanded', 'true');
			block.dispatchEvent(new CustomEvent('cb-guest-mode', { bubbles: true, detail: { mode: 'signin', exists: exists } }));

			if (takeFocus) {
				(email.value.trim() === '' ? email : password).focus();
			}
		},

		/**
		 * Back to the details, as they were typed. The sign-in starts over next time.
		 *
		 * @param {HTMLElement} block
		 */
		closeSignIn: function(block) {
			const card = block.querySelector(CARD);
			if (!card) {
				return;
			}
			card.hidden = true;
			card.querySelectorAll('.cb-login-panel').forEach((panel) => {
				panel.hidden = !panel.matches('.cb-login-panel--signin');
			});
			card.querySelectorAll('input[name="password"], input[name="code"], input[name="new_password"]').forEach((field) => { field.value = ''; });
			block.querySelector('.commerce2-guest-fields').hidden = false;
			block.querySelector('.commerce2-guest-signin')?.removeAttribute('hidden');
			block.dataset.mode = 'details';
			setTitle(block, 'details');
			block.querySelector('.commerce2-guest-signin-link')?.setAttribute('aria-expanded', 'false');
			block.dispatchEvent(new CustomEvent('cb-guest-mode', { bubbles: true, detail: { mode: 'details', exists: false } }));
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
		 * After a sign-in in "Your details": where the customer's total is another one than the visitor's was, the page says so.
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
