/**
 * @module configbox/formissues
 *
 * Every problem of a form at once, each next to its field - instead of the browser's bubble on the
 * first one, or one sentence at the top naming one field. The server half is
 * ConfigboxFormIssuesHelper (helpers/formissues.php), which also explains the markup.
 *
 *  - watch(form): checks on submit (required, e-mail, a repeated password), marks every problem,
 *    focuses the first and stops the submit; a marked field is checked again as it is corrected,
 *    and a field that was typed in is checked as soon as it is left.
 *  - show(form, issues, message): marks what the server refused (`issues`: field name => message);
 *    what names no visible field goes to the summary.
 *  - check(form) / clear(form) for forms that send themselves (fetch).
 *
 * Two looks, picked per field: inside a storefront `.c2p-field` the field gets `.is-invalid` and a
 * `.c2p-field-error` (commerce2-partner.css); anywhere else Bootstrap 5's `.is-invalid` on the control
 * and an `.invalid-feedback` after it - after its `.input-group` when it stands in one, so the note
 * goes under the group instead of between the field and its button. A select enhanced by Tom Select
 * is marked on its wrapper, as the <select> itself is hidden.
 *
 * Besides required, e-mail and a repeated password, a field marked `data-amount` must be empty or
 * an amount above zero (a comma counts as the decimal point, as ConfigboxCommerce2Mandate::
 * normaliseLimit() reads it); its text is `data-msg-amount`. A field marked `data-number` must be empty
 * or a number not below zero (`data-msg-number`, `data-msg-negative`) and, with `data-min`, not below
 * that (`data-msg-min`); with `data-grouping` / `data-decimal-mark` it also reads amounts grouped in
 * threes the way the page writes them ("3,260.00").
 *
 *  - checkField(form, control) checks and marks one field, for forms that save each field on its own.
 *
 * A form whose fields stand elsewhere on the page - because a form cannot stand in another form - takes them by the
 * HTML attribute form="<the form's id>" (form.elements has them), and the element around them carries
 * data-form-part="<the form's id>": its summary and its marks are looked for there (the sign-in in "Your details",
 * views/commerce2guestdetails).
 *
 * Every word comes from the page (the form's data-msg-* attributes).
 */
define([], function() {

	"use strict";

	/** @returns {HTMLElement} what stands for a field on the page: a phone field's number (configbox/phonefield) */
	const getFacing = (control) => control.cbPhoneNumber || control;

	/** @returns {HTMLElement} the other way round: the control with the name and the value, for the one somebody types in */
	const getNamed = (control) => control.cbPhoneValue || control;

	/** @returns {boolean} whether the control is something the person can see and fill in */
	const isShown = (field) => {
		const control = getFacing(field);
		if (control.type === 'hidden' || control.disabled) {
			return false;
		}
		const anchor = control.tomselect ? control.tomselect.wrapper : control;
		return anchor.offsetParent !== null || anchor.getClientRects().length > 0;
	};

	/** @returns {HTMLElement} where the form's fields stand: the form, or the part of the page marked data-form-part with its id */
	const getScope = (form) => (form.id && document.querySelector(`[data-form-part="${CSS.escape(form.id)}"]`)) || form;

	/** @returns {HTMLElement[]} the form's fields, one per name, in the order they stand (those that name it in form="..." too) */
	const getControls = (form) => {
		const seen = new Set();
		return Array.from(form.elements).filter((control) => control.matches('input, select, textarea')).filter((control) => {
			if (!control.name || control.type === 'submit' || control.type === 'button' || seen.has(control.name)) {
				return false;
			}
			seen.add(control.name);
			return true;
		});
	};

	/** @returns {HTMLElement|null} the control a field name stands for */
	const findControl = (form, name) => Array.from(form.elements).find((control) => control.name === name) || null;

	/** @returns {string} the text for a kind of problem, the field's own before the form's */
	const text = (form, control, key) => control?.dataset[`msg${key}`] || form.dataset[`msg${key}`] || '';

	/**
	 * @param {HTMLElement} control
	 * @param {string} message '' takes the mark away
	 */
	const mark = (named, message) => {

		const control = getFacing(named);
		const field = control.closest('.c2p-field');
		const anchor = control.tomselect ? control.tomselect.wrapper : control;

		if (field) {
			let note = field.querySelector('.c2p-field-error');
			field.classList.toggle('is-invalid', message !== '');
			if (message === '') {
				note?.remove();
			}
			else {
				if (!note) {
					note = document.createElement('div');
					note.className = 'c2p-field-error';
					field.appendChild(note);
				}
				note.textContent = message;
			}
		}
		else {
			const after = control.closest('.input-group, .cb-phone') || anchor;
			let note = after.nextElementSibling?.classList.contains('invalid-feedback') ? after.nextElementSibling : null;
			control.classList.toggle('is-invalid', message !== '');
			anchor.classList.toggle('is-invalid', message !== '');
			if (message === '') {
				note?.remove();
			}
			else {
				if (!note) {
					note = document.createElement('div');
					// d-block: Bootstrap shows the note only as a sibling of an invalid control, and a hint
					// or Tom Select's wrapper can stand in between.
					note.className = 'invalid-feedback d-block cb-form-issue';
					after.after(note);
				}
				note.textContent = message;
			}
		}

		if (message === '') {
			control.removeAttribute('aria-invalid');
		}
		else {
			control.setAttribute('aria-invalid', 'true');
		}
	};

	/** @returns {string} a RegExp source matching the text literally */
	const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

	/**
	 * A `data-number` field's value as a plain number text. A field that says how it writes amounts
	 * (`data-grouping`, `data-decimal-mark`, e.g. "3,260.00" or "3.260,00") is read that way when the
	 * value is grouped in threes - as Commerce2CommissionService::normaliseCustomerPrice() reads it;
	 * otherwise a comma counts as the decimal point.
	 *
	 * @param {HTMLElement} control
	 * @param {string} value trimmed
	 * @returns {string}
	 */
	const normaliseNumber = (control, value) => {
		const typed = value.replace(/[  ]/g, ' ');
		const grouping = control.dataset.grouping ?? '';
		const decimal = control.dataset.decimalMark ?? '.';
		if (grouping !== '' && grouping !== decimal) {
			const grouped = new RegExp(`^-?\\d{1,3}(?:${escapeRegExp(grouping)}\\d{3})+(?:${escapeRegExp(decimal)}\\d+)?$`);
			if (grouped.test(typed)) {
				return typed.split(grouping).join('').split(decimal).join('.');
			}
		}
		return typed.replace(',', '.');
	};

	/** @returns {string} what is wrong with the field as it is, '' when nothing */
	const problem = (form, control) => {

		if (!isShown(control)) {
			return '';
		}

		const value = (control.type === 'checkbox' || control.type === 'radio') ? (control.checked ? '1' : '') : String(control.value).trim();
		const required = control.required || !!control.closest('.c2p-field.is-required');

		if (required && (value === '' || (control.tagName === 'SELECT' && value === '0'))) {
			return text(form, control, 'Required');
		}

		if (control.type === 'email' && value !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
			return text(form, control, 'Email');
		}

		// An amount: empty, or a number above zero.
		if (control.dataset.amount !== undefined && value !== '') {
			const number = value.replace(',', '.');
			if (!/^(\d+\.?\d*|\.\d+)$/.test(number) || Number(number) <= 0) {
				return text(form, control, 'Amount');
			}
		}

		// A number: empty, or a plain number (a comma counts as the decimal point) - not below zero, and
		// not below `data-min` when the field has one. `%s` in the text is what was typed.
		if (control.dataset.number !== undefined && value !== '') {
			const number = normaliseNumber(control, value);
			if (!/^-?(\d+\.?\d*|\.\d+)$/.test(number)) {
				return text(form, control, 'Number').replace('%s', value);
			}
			if (Number(number) < 0) {
				return text(form, control, 'Negative');
			}
			if (control.dataset.min !== undefined && Number(number) < Number(control.dataset.min)) {
				return text(form, control, 'Min');
			}
		}

		const repeats = control.dataset.repeats;
		if (repeats && control.value !== '' && control.value !== (findControl(form, repeats)?.value ?? '')) {
			return text(form, control, 'Repeat');
		}

		return '';
	};

	/** @returns {HTMLElement|null} where problems without a field of their own are said */
	const getSummary = (form) => getScope(form).querySelector('[data-form-issues-summary]');

	/**
	 * Says how many fields are marked, and anything else the server said.
	 *
	 * @param {HTMLFormElement} form
	 * @param {string[]} extra messages that belong to no field
	 * @returns {number} the number of marked fields
	 */
	const summarize = (form, extra) => {

		const number = getScope(form).querySelectorAll('[aria-invalid="true"]').length;
		const summary = getSummary(form);

		if (summary) {
			const lines = extra.slice();
			if (number > 0 && (form.dataset.msgOne || form.dataset.msgMany)) {
				lines.unshift(number === 1 ? form.dataset.msgOne : (form.dataset.msgMany || '').replace('%s', String(number)));
			}
			summary.textContent = lines.join(' ');
			summary.hidden = (lines.length === 0);
		}

		return number;
	};

	/** Puts the cursor into the first marked field and brings it into view. */
	const focusFirst = (form) => {
		const first = getScope(form).querySelector('[aria-invalid="true"]');
		if (!first) {
			return;
		}
		const target = first.tomselect ? first.tomselect.control_input || first.tomselect.control : first;
		target.focus({ preventScroll: true });
		(first.tomselect ? first.tomselect.wrapper : first).scrollIntoView({ block: 'center', behavior: 'smooth' });
	};

	const module = {

		/**
		 * Takes every mark away.
		 *
		 * @param {HTMLFormElement} form
		 */
		clear: function(form) {
			getControls(form).forEach((control) => mark(control, ''));
			summarize(form, []);
		},

		/**
		 * Checks every field and marks each problem.
		 *
		 * @param {HTMLFormElement} form
		 * @returns {number} how many fields need correcting (0: fine to send)
		 */
		check: function(form) {
			getControls(form).forEach((control) => mark(control, problem(form, control)));
			const number = summarize(form, []);
			focusFirst(form);
			return number;
		},

		/**
		 * Checks one field and marks it (or takes its mark away) - the other fields are left as they are.
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLElement} control
		 * @returns {string} what is wrong with it, '' when nothing
		 */
		checkField: function(form, control) {
			const message = problem(form, control);
			mark(control, message);
			summarize(form, []);
			return message;
		},

		/**
		 * Marks one field with what the server said about it ('' takes the mark away). A name that is no
		 * visible field puts the sentence into the summary instead.
		 *
		 * @param {HTMLFormElement} form
		 * @param {string} name
		 * @param {string} message
		 */
		markField: function(form, name, message) {
			const control = name ? findControl(form, name) : null;
			if (control && isShown(control)) {
				mark(control, message);
				summarize(form, []);
				return;
			}
			summarize(form, message ? [message] : []);
		},

		/**
		 * Marks what the server refused.
		 *
		 * @param {HTMLFormElement} form
		 * @param {Object<string, string>|null} issues field name => message
		 * @param {string} [message] the server's sentence, said when no field could take it
		 */
		show: function(form, issues, message) {

			getControls(form).forEach((control) => mark(control, ''));

			const extra = [];

			Object.entries(issues || {}).forEach(([name, text]) => {
				const control = findControl(form, name);
				if (control && isShown(control)) {
					mark(control, text);
				}
				else {
					extra.push(text);
				}
			});

			if (extra.length === 0 && Object.keys(issues || {}).length === 0 && message) {
				extra.push(message);
			}

			summarize(form, extra);
			focusFirst(form);
		},

		/**
		 * Checks the form whenever it is sent, and stops it while anything is wrong. A marked field is
		 * checked again as it is corrected; an untouched one is left alone.
		 *
		 * @param {HTMLFormElement} form
		 */
		watch: function(form) {

			if (form.dataset.formIssuesWatched === '1') {
				return;
			}

			form.dataset.formIssuesWatched = '1';
			form.noValidate = true;

			const again = (event) => {
				const control = getNamed(event.target);
				if (control.name) {
					control.dataset.formIssuesTouched = '1';
				}
				if (control.name && getFacing(control).getAttribute('aria-invalid') === 'true') {
					mark(control, problem(form, control));
					summarize(form, []);
				}
			};

			const scope = getScope(form);

			scope.addEventListener('input', again);
			scope.addEventListener('change', again);

			// A field that was typed in is checked as it is left - the note shows before the form is
			// sent. One only passed through (tabbing) is left alone, so an empty form is not all red.
			// Focus that leaves the form altogether (a close or cancel button, another part of the page)
			// is no moment to check: the marks would change the form's height under the pointer, and in a
			// centred modal the close button moves away before the click lands.
			scope.addEventListener('focusout', (event) => {
				const control = getNamed(event.target);
				const next = event.relatedTarget;
				if (next instanceof Node && !scope.contains(next)) {
					return;
				}
				if (control.name && control.dataset?.formIssuesTouched === '1') {
					mark(control, problem(form, control));
					summarize(form, []);
				}
			});

			// Capture phase: runs before the form's own submit handlers, which must not see a refused send.
			form.addEventListener('submit', (event) => {
				if (module.check(form) > 0) {
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			}, true);
		},

		/** Each time a view is on the page: every form that asks for it (data-form-issues). */
		initEach: function() {
			document.querySelectorAll('form[data-form-issues]').forEach((form) => module.watch(form));
		},

	};

	return module;

});
