
/**
 * @module configbox/fielderrors
 *
 * What a storefront form says about its fields - the Commerce checkout's addresses (configbox/commerce2checkout), the
 * customer form (configbox/customerform) and the registration (configbox/user) alike:
 *
 *  - A field marked data-required has to be filled in; data-validate="email" checks its form too. What is
 *    missing or wrong is said in words that tell what to do, the field's own data-message-missing /
 *    data-message-invalid, rendered by the server. data-repeats="<field id>" has to say the same as that field
 *    (the repeated password), else data-message-repeat; left empty it is a missing field like any other.
 *    data-required-unless="<field id>" next to data-required: either of the two is enough (a recipient or a company).
 *  - The message stands in the line under the field, the element with the id "<field id>_error". The line keeps
 *    its height while it is empty, so nothing moves. The field gets aria-invalid, its box
 *    (.commerce2-field, .customer-field, .cb-form-field) is-invalid.
 *  - A searchable select (Tom Select) takes the focus with an element of its own, so what is said about the
 *    <select> is said there too (configbox/tomselect::syncAria).
 *
 * The forms decide when to check and which fields are in use. Forms of the customer and partner area, whose notes are
 * made by the script, use configbox/formissues.
 *
 * After a failed submit - what the page's script found, and what the server answered - the first field that is marked
 * takes the focus and is brought into the middle of what scrolls it (the window, or a dialog's body), clear of a
 * header that stays at the top (focusFirstInvalid()). Nothing is listed above the form: each message stands at its
 * field, which names it (aria-invalid, aria-describedby). The event `cb-form-invalid` tells a store's script
 * (native, bubbling, on the field that took the focus; detail {field, fields: every marked field in the scope}).
 *
 *  - showServerIssues(view, form, options): what the server found at the fields before it sent the visitor back to the
 *    page (the view's data-field-issues, ConfigboxGuestAccount::keepIssues()) - marked like the script's own finds.
 *  - showNotice(anchor, message): a problem that belongs to no field (the server's, of a field the page does not show)
 *    is a notice above the form's button ([data-cb-form-notice]), brought into view and focused.
 *  - markRequired(scope): marks every required field in use that is empty or wrong.
 *
 * The error summary (showSummary(); the markup is the checkout's part 'errorsummary', [data-cb-error-summary]) is no
 * longer part of the stock pages. A store's template that renders the part gets it back: after a failed submit the box
 * lists every problem as a link to its field and takes the focus. An item goes as soon as its field is put right
 * (clearMark()); the box goes with the last one.
 */
import tomselect from 'configbox/tomselect';

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const BOX = '.commerce2-field, .customer-field, .cb-form-field';

const module = {

	/**
	 * @param {Element} field
	 * @returns {boolean} Whether the field has to be filled in as the form stands now: marked data-required, and the
	 *          field it can be left out for (data-required-unless) is empty
	 */
	isRequired: function(field) {
		const other = field.dataset.requiredUnless ? document.getElementById(field.dataset.requiredUnless) : null;
		return Boolean(field.dataset.required) && !other?.value.trim();
	},

	/**
	 * @param {Element} field
	 * @returns {string} What is wrong with the field as it is, '' when nothing. A select's "please choose"
	 *          entry counts as empty, whether its value is '' or 0.
	 */
	getProblem: function(field) {

		if (field.dataset.repeats && field.value !== '') {
			return field.value === document.getElementById(field.dataset.repeats).value ? '' : (field.dataset.messageRepeat ?? '');
		}

		// A box to tick (the checkout's acceptance of the terms): missing until it is ticked
		if (field.type === 'checkbox') {
			return (field.checked || !module.isRequired(field)) ? '' : (field.dataset.messageMissing ?? '');
		}

		const value = field.value.trim();
		const isEmpty = value === '' || (field.tagName === 'SELECT' && value === '0');

		if (isEmpty) {
			return module.isRequired(field) ? (field.dataset.messageMissing ?? '') : '';
		}

		if (field.dataset.validate === 'email' && !EMAIL_PATTERN.test(value)) {
			return field.dataset.messageInvalid ?? '';
		}

		return '';
	},

	/**
	 * Marks a field wrong with its message under it, or takes the mark off.
	 *
	 * @param {Element} field
	 * @param {string} message '' for a field that is fine
	 */
	setMark: function(field, message) {

		const box = field.closest(BOX);
		const error = document.getElementById(`${field.id}_error`);

		if (error) {
			error.textContent = message;
		}

		if (message !== '') {
			field.setAttribute('aria-invalid', 'true');
		}
		else {
			field.removeAttribute('aria-invalid');
		}

		box?.classList.toggle('is-invalid', message !== '');
		tomselect.syncAria(field);
	},

	/**
	 * Takes a field's mark and message off, as soon as it is changed - and those of a field that this one stands in for
	 * (data-required-unless).
	 *
	 * @param {Element} field
	 */
	clearMark: function(field) {
		if (field.matches?.('[aria-invalid="true"]')) {
			module.setMark(field, '');
			module.dropFromSummary(field);
		}
		if (field.id) {
			document.querySelectorAll(`[data-required-unless="${CSS.escape(field.id)}"][aria-invalid="true"]`).forEach((other) => module.clearMark(other));
		}
	},

	/**
	 * Fills the error summary and gives it the focus: one link per field marked wrong in the scope (in the
	 * order of the page, its message as the words), then the extra problems a form names itself (the
	 * checkout's payment method).
	 *
	 * @param {HTMLElement} summary the [data-cb-error-summary] box
	 * @param {Element} scope where the marked fields are (the form)
	 * @param {Array<{target: HTMLElement, message: string}>} [extra] problems that are no marked field
	 * @returns {boolean} Whether there was anything to list (else the box stays hidden)
	 */
	showSummary: function(summary, scope, extra = []) {

		const problems = Array.from(scope.querySelectorAll('[aria-invalid="true"]'))
			.filter((field) => field.matches('input, select, textarea') && !field.closest('.ts-wrapper'))
			.map((field) => ({ target: field, message: document.getElementById(`${field.id}_error`)?.textContent.trim() || module.getProblem(field) || (field.labels?.[0]?.textContent.trim() ?? '') }))
			.concat(extra)
			.filter((problem) => problem.target && problem.message !== '');

		const list = summary.querySelector('.cb-error-summary-list');
		list.textContent = '';

		problems.forEach((problem) => {
			if (!problem.target.id) {
				problem.target.id = `cb-error-target-${Math.random().toString(36).slice(2, 8)}`;
			}
			const link = document.createElement('a');
			link.href = `#${problem.target.id}`;
			link.dataset.errorFor = problem.target.id;
			link.textContent = problem.message;
			const item = document.createElement('li');
			item.appendChild(link);
			list.appendChild(item);
		});

		if (!summary.dataset.summaryBound) {
			summary.dataset.summaryBound = '1';
			summary.addEventListener('click', (event) => {
				const link = event.target.closest('a[data-error-for]');
				if (link) {
					event.preventDefault();
					module.focusField(document.getElementById(link.dataset.errorFor));
				}
			});
		}

		module.updateSummaryTitle(summary);
		summary.hidden = problems.length === 0;

		if (problems.length) {
			const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			summary.focus({ preventScroll: true });
			summary.scrollIntoView({ block: 'start', behavior: reduceMotion ? 'auto' : 'smooth' });
		}

		return problems.length > 0;
	},

	/**
	 * Hides the error summary and empties it (the form was sent, or all is right again).
	 *
	 * @param {HTMLElement|null} summary
	 */
	hideSummary: function(summary) {
		if (summary) {
			summary.hidden = true;
			summary.querySelector('.cb-error-summary-list').textContent = '';
		}
	},

	/**
	 * Takes a field that was put right out of the summary; the summary goes with its last item.
	 *
	 * @param {Element} field
	 */
	dropFromSummary: function(field) {
		if (!field.id) {
			return;
		}
		const link = document.querySelector(`[data-cb-error-summary] a[data-error-for="${CSS.escape(field.id)}"]`);
		if (!link) {
			return;
		}
		const summary = link.closest('[data-cb-error-summary]');
		link.closest('li').remove();
		module.updateSummaryTitle(summary);
		if (!summary.querySelector('.cb-error-summary-list li')) {
			summary.hidden = true;
		}
	},

	/**
	 * The heading: "Please check 1 thing" / "Please check 3 things" (data-text-one / data-text-many, %s).
	 *
	 * @param {HTMLElement} summary
	 */
	updateSummaryTitle: function(summary) {
		const count = summary.querySelectorAll('.cb-error-summary-list li').length;
		const title = summary.querySelector('.cb-error-summary-title');
		title.textContent = (count === 1) ? summary.dataset.textOne : (summary.dataset.textMany ?? '').replace('%s', String(count));
	},

	/**
	 * Puts the focus on a field (a searchable list: on its control, closed) and brings it into view.
	 *
	 * @param {HTMLElement|null} field
	 */
	focusField: function(field) {
		if (!field) {
			return;
		}
		const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (field.tomselect) {
			const settings = field.tomselect.settings;
			const openOnFocus = settings.openOnFocus;
			settings.openOnFocus = false;
			field.tomselect.focus_node.focus({ preventScroll: true });
			settings.openOnFocus = openOnFocus;
		}
		else {
			field.focus({ preventScroll: true });
		}
		// The middle of what scrolls it: the window, or the body of a dialog. A header that stays at the top never covers it
		(field.closest(BOX) ?? field.closest('fieldset, label') ?? field).scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
	},

	/**
	 * @param {Element} scope
	 * @returns {HTMLElement[]} The fields marked wrong in the scope, in the order of the page
	 */
	getInvalidFields: function(scope) {
		return Array.from(scope.querySelectorAll('[aria-invalid="true"]')).filter((element) => element.matches('input, select, textarea') && !element.closest('.ts-wrapper'));
	},

	/**
	 * Marks every required field in use that is empty or wrong (data-required, data-validate): not a disabled one, not
	 * one in a hidden part or a closed <details>, not a radio (a group says it itself).
	 *
	 * @param {Element} scope
	 * @returns {boolean} true when nothing is missing
	 */
	markRequired: function(scope) {

		let complete = true;

		scope.querySelectorAll('input[data-required], select[data-required], textarea[data-required]').forEach((field) => {
			if (field.type === 'radio' || field.disabled || field.closest('[hidden], details:not([open]), .is-unused')) {
				return;
			}
			const message = module.getProblem(field);
			module.setMark(field, message);
			complete = complete && message === '';
		});

		return complete;
	},

	/**
	 * A problem that belongs to no field: a notice above the form's button, in view and with the focus. An empty
	 * message takes the notice away.
	 *
	 * @param {HTMLElement} anchor what the notice stands before: the form's button, or the row that holds it
	 * @param {string} message
	 * @returns {?HTMLElement} the notice, null for none
	 */
	showNotice: function(anchor, message) {

		const scope = anchor.closest('form') ?? anchor.parentElement;
		let notice = scope.querySelector('[data-cb-form-notice]');

		if (message === '') {
			notice?.remove();
			return null;
		}

		if (!notice) {
			notice = document.createElement('div');
			notice.className = 'cb-notice cb-notice-danger cb-form-notice';
			notice.setAttribute('data-cb-form-notice', '');
			notice.setAttribute('role', 'alert');
			notice.tabIndex = -1;
			anchor.before(notice);
		}

		notice.textContent = message;
		notice.focus({ preventScroll: true });
		notice.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });

		return notice;
	},

	/**
	 * What the server found wrong before it sent the visitor back to this page (the view's data-field-issues: a list
	 * of {field: the control's name, message}): each message at its field, the first field in view with the focus. A
	 * message whose field the page does not show becomes the notice above the button.
	 *
	 * @param {HTMLElement} view the element that carries data-field-issues
	 * @param {HTMLFormElement} form
	 * @param {{anchor: ?HTMLElement, mark: (function(string, string): boolean)|undefined}} [options] anchor: what the
	 *        notice stands before; mark(name, message): a block that marks a field of its own kind answers true
	 * @returns {boolean} Whether there was anything to say
	 */
	showServerIssues: function(view, form, options = {}) {

		let issues = [];
		try {
			issues = JSON.parse(view.dataset.fieldIssues || '[]');
		}
		catch (error) {
			// Not ours: nothing to say
		}
		delete view.dataset.fieldIssues;

		if (!Array.isArray(issues) || issues.length === 0) {
			return false;
		}

		const rest = [];

		issues.forEach((issue) => {
			const name = String(issue.field ?? '');
			const message = String(issue.message ?? '');
			if (name !== '' && options.mark?.(name, message) === true) {
				return;
			}
			const field = (name === '') ? null : Array.from(form.querySelectorAll(`[name="${CSS.escape(name)}"]`))
				.find((control) => control.type !== 'hidden' && control.type !== 'radio' && !control.disabled && !control.closest('[hidden], details:not([open])'));
			if (field && document.getElementById(`${field.id}_error`)) {
				module.setMark(field, message);
			}
			else {
				rest.push(message);
			}
		});

		const anchor = options.anchor ?? form.querySelector('button[type="submit"]');

		if (!module.focusFirstInvalid(form) && rest.length && anchor) {
			module.showNotice(anchor, rest.join(' '));
		}
		else if (rest.length && anchor) {
			// The fields come first; the notice is there once they are put right
			const notice = module.showNotice(anchor, rest.join(' '));
			notice?.blur();
			module.focusFirstInvalid(form);
		}

		return true;
	},

	/**
	 * Puts the focus into the first field marked wrong (a searchable list: on its control, closed - an
	 * open list would cover the message) and brings it into the middle of what scrolls it. Fires `cb-form-invalid` on
	 * the field (bubbling; detail {field, fields}).
	 *
	 * @param {Element} scope
	 * @returns {boolean} Whether a field took the focus
	 */
	focusFirstInvalid: function(scope) {

		const fields = module.getInvalidFields(scope);
		const field = fields[0];

		if (!field) {
			return false;
		}

		module.focusField(field);
		field.dispatchEvent(new CustomEvent('cb-form-invalid', { bubbles: true, detail: { field: field, fields: fields } }));

		return true;
	}

};

export default module;
