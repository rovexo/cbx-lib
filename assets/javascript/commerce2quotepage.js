/**
 * @module configbox/commerce2quotepage
 *
 * The page of one quote (views/commerce2quote) without page loads: every form on it is sent by XHR
 * and the page is brought up to date in place.
 *
 *  - A field that saves itself - the buyer's order reference and cost centre - is checked as it is
 *    left (configbox/formissues: the error under the field), then sent on its own. Next to it the page
 *    says "Saving..." and then "Saved"; what the server refuses is marked on the field.
 *  - A sales partner's prices ("Your unit price" per line) are NOT saved as they are left - Martin:
 *    saving on blur is unclear to regular users. A changed field is marked, the form says that there
 *    are changes not applied yet, and Apply (or Enter) sends every changed price at once - checked
 *    first, refused as a whole when one is wrong. Discard puts the fields back. While prices are not
 *    applied, the other forms on the page wait (they would put the page in place and lose them), and
 *    leaving the page asks first.
 *  - The figures that follow from a save (commission, overage, what the partner earns, what the
 *    customer pays; the reference in the facts bar) are taken from the page as the server renders it
 *    now - the parts marked `data-quote-part` - so no amount is calculated or formatted here.
 *  - A form that does something to the quote - accept it, approve or decline the order, move the
 *    partner's deal (stage, won, lost, expected close date), change its customer (the dialog of
 *    configbox/commerce2quotecustomer, closed first) - shows its button busy, and the whole page is
 *    put in place from the answer (status, buttons, the notice saying what happened). Accepting answers
 *    with `data.redirectUrl` instead - the quote's checkout ("Accept and check out") - and the page goes there.
 *
 * The server half is ConfigboxControllerCommerce2Quotes: it answers a request with
 * output_mode=view_only as {success, errors, messages, data: {issues, html}}. Every request carries the
 * form's token field (ConfigboxFormTokenHelper). Without this script the forms post the plain way.
 *
 * Every word comes from the page: the forms' data-msg-* attributes.
 */
define(['configbox/server', 'configbox/formissues', 'bootstrap'], function(server, formissues, bootstrap) {

	"use strict";

	/** How long "Saved" stays next to a field. */
	const SAVED_SHOWN_MS = 4000;

	/** The fields that save themselves, by the form they stand in. */
	const AUTOSAVE_FIELDS = '.commerce2-quote-detail-view form[data-quote-form="accept"] input[data-autosave]';

	/** A sales partner's price fields - applied together. */
	const PRICE_FIELDS = '.commerce2-partner-price-input';

	/** One request after the other per form, so a later save can never be overtaken by an earlier one. */
	const queues = new WeakMap();

	/**
	 * @param {HTMLFormElement} form
	 * @param {function(): Promise} job
	 * @returns {Promise}
	 */
	const enqueue = (form, job) => {
		const next = (queues.get(form) || Promise.resolve()).then(job, job);
		queues.set(form, next.catch(() => {}));
		return next;
	};

	/** @returns {Object<string, string>} the form's token field, to go with every request */
	const tokenOf = (form) => {
		const token = form.querySelector('input[name="cb_form_token"]');
		return token ? { [token.name]: token.value } : {};
	};

	/** @returns {HTMLElement|null} the "Saving" / "Saved" note of a field */
	const stateOf = (control) => control.closest('.commerce2-partner-price-cell, .commerce2-accept-control')?.querySelector('.commerce2-save-state') || null;

	/**
	 * @param {HTMLFormElement} form
	 * @param {HTMLElement} control
	 * @param {string} state saving | saved | '' (nothing to say)
	 */
	const setState = (form, control, state) => {

		const note = stateOf(control);

		if (!note) {
			return;
		}

		window.clearTimeout(Number(note.dataset.timer || 0));
		note.classList.toggle('is-saving', state === 'saving');
		note.classList.toggle('is-saved', state === 'saved');
		note.textContent = (state === 'saving') ? (form.dataset.msgSaving || '') : (state === 'saved' ? (form.dataset.msgSaved || '') : '');
		control.toggleAttribute('aria-busy', state === 'saving');

		if (state === 'saved') {
			note.dataset.timer = String(window.setTimeout(() => setState(form, control, ''), SAVED_SHOWN_MS));
		}
	};

	/**
	 * @param {string} html A page of the quote as the server rendered it
	 * @returns {HTMLElement|null} its view element
	 */
	const parseView = (html) => {
		const fresh = new DOMParser().parseFromString(String(html || ''), 'text/html');
		return fresh.querySelector('.commerce2-quote-detail-view');
	};

	/**
	 * Puts the figures and texts that follow from a save in place - never a field.
	 *
	 * @param {HTMLElement} view The view on the page
	 * @param {string} html
	 */
	const refreshParts = (view, html) => {

		const fresh = parseView(html);

		if (!fresh) {
			return;
		}

		fresh.querySelectorAll('[data-quote-part]').forEach((part) => {
			const current = view.querySelector(`[data-quote-part="${part.dataset.quotePart}"]`);
			if (current) {
				current.replaceWith(document.importNode(part, true));
			}
		});
	};

	/**
	 * Puts the whole page in place - after the quote itself changed (accepted, approved, declined).
	 *
	 * @param {HTMLElement} view
	 * @param {string} html
	 */
	const replaceView = (view, html) => {

		const fresh = parseView(html);

		if (!fresh) {
			return;
		}

		const imported = document.importNode(fresh, true);
		view.replaceWith(imported);
		formissues.initEach();
		initPriceForms();
		(imported.querySelector('.commerce2-quote-notice') || imported).scrollIntoView({ block: 'center', behavior: 'smooth' });
	};

	/**
	 * Closes the dialog a form stands in (the customer dialog), so the page is put in place without a
	 * backdrop left behind. Bootstrap's events are native ones.
	 *
	 * @param {HTMLFormElement} form
	 * @returns {Promise<void>} settled once it is closed (at once for a form that is in no dialog)
	 */
	const closeDialogOf = (form) => {

		const dialog = form.closest('.modal');

		if (!dialog || !dialog.classList.contains('show')) {
			return Promise.resolve();
		}

		return new Promise((resolve) => {
			dialog.addEventListener('hidden.bs.modal', () => resolve(), { once: true });
			bootstrap.Modal.getOrCreateInstance(dialog).hide();
		});
	};

	/**
	 * What went wrong, said where it belongs: on the fields the server named, otherwise above the form.
	 *
	 * @param {HTMLFormElement} form
	 * @param {CbResponse} result
	 * @param {string} [fieldName] The one field that was sent, which a sentence without field is about
	 */
	const showRefusal = (form, result, fieldName) => {

		const issues = result.data?.issues || {};
		const message = result.errors[0] || form.dataset.msgFailed || '';

		if (Object.keys(issues).length > 0) {
			Object.entries(issues).forEach(([name, text]) => formissues.markField(form, name, text));
			return;
		}

		formissues.markField(form, fieldName || '', message);
	};

	/**
	 * Checks one field and, when it changed and is fine, saves it on its own.
	 *
	 * @param {HTMLFormElement} form
	 * @param {HTMLInputElement} control
	 */
	const saveField = (form, control) => {

		if (formissues.checkField(form, control) !== '') {
			setState(form, control, '');
			return Promise.resolve();
		}

		const value = control.value.trim();

		if (control.dataset.savedValue === value) {
			return Promise.resolve();
		}

		const url = (form.dataset.quoteForm === 'accept') ? form.dataset.detailsUrl : form.action;
		const view = form.closest('.commerce2-quote-detail-view');

		setState(form, control, 'saving');

		return enqueue(form, async () => {

			let result;

			try {
				result = await server.requestUrl(url, { output_mode: 'view_only', ...tokenOf(form), [control.name]: value });
			}
			catch (error) {
				setState(form, control, '');
				formissues.markField(form, control.name, form.dataset.msgFailed || String(error));
				return;
			}

			if (!result.ok) {
				setState(form, control, '');
				showRefusal(form, result, control.name);
				return;
			}

			control.dataset.savedValue = value;
			formissues.markField(form, control.name, '');
			setState(form, control, 'saved');

			if (view?.isConnected) {
				refreshParts(view, result.data.html);
			}
		});
	};

	/**
	 * @param {HTMLFormElement} form The prices form
	 * @returns {HTMLInputElement[]} the price fields whose value differs from what is applied
	 */
	const changedPrices = (form) => Array.from(form.querySelectorAll(PRICE_FIELDS)).filter((control) => control.value.trim() !== control.defaultValue.trim());

	/**
	 * "Your prices were saved." next to the buttons of the prices form (or nothing).
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} text
	 */
	const setPricesState = (form, text) => {

		const note = form.querySelector('.commerce2-partner-prices-state');

		if (!note) {
			return;
		}

		window.clearTimeout(Number(note.dataset.timer || 0));
		note.textContent = text;
		note.classList.toggle('is-saved', text !== '');

		if (text !== '') {
			note.dataset.timer = String(window.setTimeout(() => setPricesState(form, ''), SAVED_SHOWN_MS));
		}
	};

	/**
	 * Says whether the prices form has changes that are not applied: the note, the marked fields, and
	 * Apply / Discard usable only then.
	 *
	 * @param {HTMLFormElement} form The prices form
	 * @returns {boolean} dirty
	 */
	const updateDirty = (form) => {

		const changed = changedPrices(form);
		const dirty = changed.length > 0;

		form.querySelectorAll(PRICE_FIELDS).forEach((control) => control.classList.toggle('is-changed', changed.includes(control)));
		form.classList.toggle('is-dirty', dirty);

		const note = form.querySelector('[data-prices-dirty]');
		if (note) {
			note.hidden = !dirty;
		}

		if (form.dataset.sending !== '1') {
			form.querySelectorAll('.button-commerce2-set-customer-prices, .button-commerce2-reset-prices').forEach((button) => { button.disabled = !dirty; });
		}

		if (dirty && form.querySelector('.commerce2-partner-prices-state.is-saved')) {
			setPricesState(form, '');
		}

		return dirty;
	};

	/** @returns {HTMLFormElement|null} the page's prices form, when it has changes not applied */
	const dirtyPricesForm = () => {
		const form = document.querySelector('.commerce2-quote-detail-view form[data-quote-form="prices"]');
		return (form && changedPrices(form).length > 0) ? form : null;
	};

	/**
	 * Apply: every changed price in one request. Each is checked where it stands first; one that is not
	 * acceptable stops the whole send. The server checks them again, all or none.
	 *
	 * @param {HTMLFormElement} form The prices form
	 */
	const applyPrices = (form) => {

		if (form.dataset.sending === '1') {
			return;
		}

		const changed = changedPrices(form);

		if (changed.length === 0) {
			updateDirty(form);
			return;
		}

		const problems = changed.filter((control) => formissues.checkField(form, control) !== '');

		if (problems.length > 0) {
			problems[0].focus();
			return;
		}

		const values = {};
		changed.forEach((control) => { values[control.name] = control.value.trim(); });

		const view = form.closest('.commerce2-quote-detail-view');
		const button = form.querySelector('.button-commerce2-set-customer-prices');
		const reset = form.querySelector('.button-commerce2-reset-prices');

		form.dataset.sending = '1';
		form.setAttribute('aria-busy', 'true');
		button?.classList.add('is-busy');
		button?.setAttribute('aria-busy', 'true');
		if (reset) { reset.disabled = true; }
		setPricesState(form, '');

		const idle = () => {
			delete form.dataset.sending;
			form.removeAttribute('aria-busy');
			button?.classList.remove('is-busy');
			button?.removeAttribute('aria-busy');
			updateDirty(form);
		};

		enqueue(form, async () => {

			let result;

			try {
				result = await server.requestUrl(form.action, { output_mode: 'view_only', ...tokenOf(form), ...values });
			}
			catch (error) {
				idle();
				formissues.markField(form, '', form.dataset.msgFailed || String(error));
				return;
			}

			if (!result.ok) {
				idle();
				showRefusal(form, result, changed.length === 1 ? changed[0].name : '');
				return;
			}

			// What was sent is what is applied now: Discard goes back to it from here on.
			changed.forEach((control) => {
				control.defaultValue = values[control.name];
				control.value = values[control.name];
				formissues.markField(form, control.name, '');
			});

			if (view?.isConnected) {
				refreshParts(view, result.data.html);
			}

			idle();
			setPricesState(form, result.messages?.[0] || form.dataset.msgSaved || '');
		});
	};

	/**
	 * A form sent as a whole: the prices (Apply or Enter in a price field), accepting, approving, the deal.
	 *
	 * @param {SubmitEvent} event
	 */
	const onSubmit = (event) => {

		const form = event.target;

		// Amend and Copy rebuild every line in a new cart and then leave the page - a moment's work: the
		// button says it is running and cannot be pressed twice (it is disabled after the submit went out,
		// so its own name still travels with the form).
		if (form instanceof HTMLFormElement && form.matches('.commerce2-quote-detail-view form.commerce2-busy-form')) {
			const button = event.submitter || form.querySelector('button[type="submit"]');
			button?.classList.add('is-busy');
			button?.setAttribute('aria-busy', 'true');
			window.setTimeout(() => { if (button) { button.disabled = true; } }, 0);
			return;
		}

		if (!(form instanceof HTMLFormElement) || !form.matches('.commerce2-quote-detail-view form[data-quote-form]')) {
			return;
		}

		event.preventDefault();

		const view = form.closest('.commerce2-quote-detail-view');

		// The prices: every changed one at once.
		if (form.dataset.quoteForm === 'prices') {
			applyPrices(form);
			return;
		}

		// Everything else puts the whole page in place - prices not applied yet would be gone. Said on
		// this form, and the prices form is brought into view.
		const pending = dirtyPricesForm();

		if (pending) {
			formissues.markField(form, '', pending.querySelector('[data-prices-dirty]')?.dataset.msgFirst || '');
			pending.scrollIntoView({ block: 'center', behavior: 'smooth' });
			return;
		}

		if (form.dataset.sending === '1') {
			return;
		}

		const button = event.submitter || form.querySelector('button[type="submit"]');
		const extra = { output_mode: 'view_only' };

		if (button?.name) {
			extra[button.name] = button.value;
		}

		form.dataset.sending = '1';
		button?.classList.add('is-busy');
		button?.setAttribute('aria-busy', 'true');

		const idle = () => {
			delete form.dataset.sending;
			button?.classList.remove('is-busy');
			button?.removeAttribute('aria-busy');
		};

		enqueue(form, async () => {

			let result;

			try {
				result = await server.submitForm(form, extra);
			}
			catch (error) {
				idle();
				formissues.markField(form, '', form.dataset.msgFailed || String(error));
				return;
			}

			if (!result.ok) {
				idle();
				showRefusal(form, result);
				return;
			}

			// On to another page (accepting leads into the quote's checkout): the button stays busy until it opens
			if (result.data?.redirectUrl) {
				window.location.assign(result.data.redirectUrl);
				return;
			}

			await closeDialogOf(form);
			replaceView(view, result.data.html);
		});
	};

	/** Every prices form on the page: Apply and Discard usable only with something to apply. */
	const initPriceForms = () => {
		document.querySelectorAll('.commerce2-quote-detail-view form[data-quote-form="prices"]').forEach((form) => updateDirty(form));
	};

	/** Remembers what each self-saving field holds now, so leaving it unchanged sends nothing. */
	const rememberValues = () => {
		document.querySelectorAll(AUTOSAVE_FIELDS).forEach((control) => {
			if (control.dataset.savedValue === undefined) {
				control.dataset.savedValue = control.value.trim();
			}
		});
	};

	return {

		/** Once per document: the handlers are bound to the document, so a page put in place keeps them. */
		initQuotePage: function() {

			if (document.documentElement.dataset.cbQuotePage === '1') {
				return;
			}

			document.documentElement.dataset.cbQuotePage = '1';

			rememberValues();

			document.addEventListener('focusin', (event) => {
				if (event.target.matches?.(AUTOSAVE_FIELDS) && event.target.dataset.savedValue === undefined) {
					event.target.dataset.savedValue = event.target.value.trim();
				}
			});

			document.addEventListener('change', (event) => {
				const control = event.target;
				if (control.matches?.(AUTOSAVE_FIELDS)) {
					saveField(control.form, control);
				}
			});

			document.addEventListener('submit', onSubmit);

			initPriceForms();

			// A price typed: the form says it is not applied yet.
			document.addEventListener('input', (event) => {
				if (event.target.matches?.(PRICE_FIELDS) && event.target.form) {
					updateDirty(event.target.form);
				}
			});

			// Discard: the fields are back at what is applied (the native reset), their marks go.
			document.addEventListener('reset', (event) => {
				const form = event.target;
				if (!(form instanceof HTMLFormElement) || form.dataset.quoteForm !== 'prices') {
					return;
				}
				window.setTimeout(() => {
					form.querySelectorAll(PRICE_FIELDS).forEach((control) => formissues.markField(form, control.name, ''));
					formissues.markField(form, '', '');
					updateDirty(form);
				}, 0);
			});

			// Enter in the lost reason closes the deal as lost - not the form's first button (the date's).
			document.addEventListener('keydown', (event) => {
				if (event.key !== 'Enter' || !event.target.matches?.('.commerce2-quote-detail-view input[name="deal_lost_reason"]')) {
					return;
				}
				event.preventDefault();
				const lost = event.target.form?.querySelector('.button-commerce2-deal-lost');
				if (lost) {
					event.target.form.requestSubmit(lost);
				}
			});

			// Back from the cart that Amend or Copy opened: the page comes from the browser's cache with its
			// button still busy.
			window.addEventListener('pageshow', (event) => {
				if (!event.persisted) {
					return;
				}
				document.querySelectorAll('.commerce2-quote-detail-view .commerce2-busy-form button.is-busy').forEach((button) => {
					button.classList.remove('is-busy');
					button.removeAttribute('aria-busy');
					button.disabled = false;
				});
			});

			// Leaving with prices not applied asks first.
			window.addEventListener('beforeunload', (event) => {
				if (dirtyPricesForm()) {
					event.preventDefault();
					event.returnValue = '';
				}
			});
		},

	};

});
