/* global define: false */
/**
 * @module configbox/requestRows
 *
 * The lists of requests somebody decides: the back office's Account requests (view companies) and the
 * storefront page Approvals (view approvals). Each request is a row that opens to what was asked and the
 * decision; one is open at a time.
 *
 *  [data-request-row]            the row's element. `data-company-form-url`: the form of a new company
 *   .cb-request-toggle           opens and closes it (aria-expanded, aria-controls)
 *   .cb-request-body             what opens
 *    form[data-request-form]     the decision, sent in the background
 *     [data-request-choice]      the radio buttons "which company": match | new | other
 *     [data-shown-for="other"]   shown while that choice is made
 *     [data-request-add="message"]    shows [data-request-part="message"], a field that is optional
 *     [data-request-step="decline"]   goes to a second step: [data-in-step="decline"] shows, and everything
 *                                     with data-in-step="" (the first step) hides; "" goes back
 *     button[data-keeps-open]    sends the form without deciding; [data-request-saved] says what the server answered
 *  template[data-request-done]   the line a decided row turns into
 *
 * Without this script every row is open and the forms post as plain forms.
 *
 * Events on the row, bubbling: `cb:request-decided` (detail: decision, message) after the line is in place, and
 * `cb:request-saved` (detail: message) after a button that keeps the row open.
 */
define(['configbox/server', 'configbox/formissues', 'configbox/companyRequestForm'], function(server, formissues, companyRequestForm) {

	"use strict";

	const ROW = '[data-request-row]';

	/** @returns {string} the company choice made on a form: match, new, other, or '' where there is none */
	const choiceOf = (form) => form.querySelector('[data-request-choice]:checked')?.value || '';

	/** @returns {string} the step a form is in, '' for the first */
	const stepOf = (form) => form.dataset.step || '';

	/**
	 * Shows what belongs to the form's step and choice.
	 *
	 * @param {HTMLFormElement} form
	 */
	const update = (form) => {

		const step = stepOf(form);
		const choice = choiceOf(form);

		form.querySelectorAll('[data-in-step]').forEach((element) => {
			element.hidden = !element.dataset.inStep.split(' ').includes(step === '' ? 'first' : step);
		});

		form.querySelectorAll('[data-shown-for]').forEach((element) => {
			element.hidden = element.dataset.shownFor !== choice;
		});

		// The message field: written into in a step, or when it was asked for.
		form.querySelectorAll('[data-request-part]').forEach((part) => {
			const own = part.dataset.requestPart;
			const wanted = part.dataset.wanted === '1';
			part.hidden = !(wanted && step === '') && !(own === 'message' && step !== '');
			const label = part.querySelector('[data-label]');
			if (label) {
				label.textContent = label.dataset[`label${step.charAt(0).toUpperCase()}${step.slice(1)}`] || label.dataset.label;
			}
		});

		form.querySelectorAll('[data-request-add]').forEach((button) => {
			const part = form.querySelector(`[data-request-part="${button.dataset.requestAdd}"]`);
			button.hidden = step !== '' || part?.dataset.wanted === '1';
		});

		const approve = form.querySelector('[data-label-new]');
		if (approve) {
			approve.querySelector('[data-text]').textContent = (choice === 'new') ? approve.dataset.labelNew : approve.dataset.labelApprove;
		}

		const other = form.querySelector('select[name="existing_partner_id"]');
		if (other) {
			other.required = (choice === 'other' && step === '');
		}
	};

	/**
	 * @param {HTMLElement} row
	 * @param {boolean} open
	 */
	const setOpen = (row, open) => {
		const toggle = row.querySelector('.cb-request-toggle');
		const body = row.querySelector('.cb-request-body');
		if (toggle && body) {
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			body.hidden = !open;
			row.classList.toggle('is-open', open);
		}
	};

	/**
	 * The row becomes a line that says what was decided; the counts go down by one.
	 *
	 * @param {HTMLElement} row
	 * @param {string} decision
	 * @param {Object} result CbResponse
	 */
	const showDone = (row, decision, result) => {

		const view = row.closest('.cb-content');
		const line = view.querySelector('template[data-request-done]').content.firstElementChild.cloneNode(true);
		const link = line.querySelector('a');

		line.querySelector('[data-text]').textContent = result.messages[0];

		if (result.data?.link) {
			link.href = result.data.link;
			link.textContent = result.data.linkLabel;
		}
		else {
			link.remove();
		}

		row.classList.remove('is-open');
		row.classList.add('is-decided');
		row.dataset.decided = decision;
		row.replaceChildren(line);
		line.focus({ preventScroll: true });

		view.querySelectorAll(`[data-count-of=""], [data-count-of="${row.dataset.countAs || ''}"]`).forEach((count) => {
			count.textContent = String(Math.max(0, (parseInt(count.textContent, 10) || 0) - 1));
		});

		// The back office's menu counts the same requests
		document.querySelectorAll('.cb-menu-link[href*="show=requests"] .cb-menu-badge').forEach((badge) => {
			const left = (parseInt(badge.textContent, 10) || 0) - 1;
			badge.textContent = String(left);
			badge.hidden = left < 1;
		});

		row.dispatchEvent(new CustomEvent('cb:request-decided', { bubbles: true, detail: { decision, message: result.messages[0] } }));
	};

	/**
	 * @param {HTMLFormElement} form
	 * @param {HTMLElement|null} button
	 * @param {boolean} busy
	 */
	const setBusy = (form, button, busy) => {
		form.toggleAttribute('aria-busy', busy);
		form.querySelectorAll('button').forEach((other) => { other.disabled = busy; });
		button?.classList.toggle('is-busy', busy);
		button?.querySelector('.spinner-border')?.classList.toggle('d-none', !busy);
	};

	/**
	 * @param {HTMLFormElement} form
	 * @param {Object|null} result CbResponse
	 */
	const showRefusal = (form, result) => {
		const refused = (result && !result.ok) ? result : null;
		formissues.show(form, refused?.data?.issues || {}, refused?.errors?.[0] || form.dataset.msgFailed || '');
	};

	/**
	 * @param {SubmitEvent} event
	 */
	const onSubmit = async (event) => {

		const form = event.target;

		if (!(form instanceof HTMLFormElement) || !form.matches('form[data-request-form]')) {
			return;
		}

		event.preventDefault();

		if (form.hasAttribute('aria-busy')) {
			return;
		}

		const row = form.closest(ROW);
		const button = event.submitter;
		const decision = button?.value || '';
		const isNewCompany = button?.hasAttribute('data-label-new') && choiceOf(form) === 'new' && row.dataset.companyFormUrl;

		setBusy(form, button, true);
		form.querySelectorAll('[data-request-saved]').forEach((saved) => { saved.hidden = true; });

		let result = null;

		try {
			if (isNewCompany) {
				result = await companyRequestForm.open(row, form.elements.decision_note?.value || '');
				if (result === null) {
					setBusy(form, button, false);
					button.focus();
					return;
				}
			}
			else {
				// view_only: the answer as it is, without the host's page around it.
				result = await server.submitForm(form, { ajax: 1, output_mode: 'view_only', ...(button?.name ? { [button.name]: decision } : {}) });
			}
		}
		catch (error) {
			result = isNewCompany ? { ok: false, errors: [error.message], data: {} } : null;
		}

		setBusy(form, button, false);

		// An answer that does not say what happened - a session that ended answers with the sign-in page - is
		// no success.
		if (result?.ok && result.messages.length > 0) {
			if (button?.hasAttribute('data-keeps-open')) {
				formissues.clear(form);
				const saved = form.querySelector('[data-request-saved]');
				saved.textContent = result.messages[0];
				saved.hidden = false;
				row.dispatchEvent(new CustomEvent('cb:request-saved', { bubbles: true, detail: { message: result.messages[0] } }));
				return;
			}
			showDone(row, decision, result);
			return;
		}

		showRefusal(form, result);
	};

	/** @param {MouseEvent} event */
	const onClick = (event) => {

		const toggle = event.target.closest(`${ROW} .cb-request-toggle`);

		if (toggle) {
			const row = toggle.closest(ROW);
			const open = toggle.getAttribute('aria-expanded') !== 'true';
			row.closest('.cb-content').querySelectorAll(`${ROW}.is-open`).forEach((other) => setOpen(other, false));
			setOpen(row, open);
			return;
		}

		const control = event.target.closest('form[data-request-form] :is([data-request-add], [data-request-step])');

		if (!control) {
			return;
		}

		const form = control.closest('form');

		if (control.dataset.requestAdd !== undefined) {
			const part = form.querySelector(`[data-request-part="${control.dataset.requestAdd}"]`);
			part.dataset.wanted = '1';
			update(form);
			part.querySelector('textarea, input')?.focus();
			return;
		}

		form.dataset.step = control.dataset.requestStep;
		formissues.clear(form);
		update(form);

		if (control.dataset.requestStep !== '') {
			form.querySelector('[data-request-part="message"] textarea')?.focus();
		}
		else {
			form.querySelector('[data-in-step="first"] button')?.focus();
		}
	};

	return {

		/** Once per document; a view put in place later is covered by the same handlers. */
		init: function() {

			if (document.documentElement.dataset.cbRequestRows === '1') {
				return;
			}

			document.documentElement.dataset.cbRequestRows = '1';
			document.addEventListener('click', onClick);
			document.addEventListener('submit', onSubmit);
			document.addEventListener('change', (event) => {
				if (event.target.matches?.('form[data-request-form] [data-request-choice]')) {
					update(event.target.form);
				}
			});
		},

		/** Each time a view is put in place: closes the rows but the one to show. */
		initEach: function() {
			document.querySelectorAll(`${ROW}:not([data-row-ready])`).forEach((row) => {
				row.dataset.rowReady = '1';
				row.querySelectorAll('form[data-request-form]').forEach((form) => {
					formissues.watch(form);
					update(form);
				});
				setOpen(row, row.hasAttribute('data-start-open') || row.querySelector('[aria-invalid="true"]') !== null);
			});
		},

	};

});
