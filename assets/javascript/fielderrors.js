/* global define */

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
 *  - The message stands in the line under the field, the element with the id "<field id>_error". The line keeps
 *    its height while it is empty, so nothing moves. The field gets aria-invalid, its box
 *    (.commerce2-field, .customer-field, .cb-form-field) is-invalid.
 *  - A searchable select (Tom Select) takes the focus with an element of its own, so what is said about the
 *    <select> is said there too (configbox/tomselect::syncAria).
 *
 * The forms decide when to check and which fields are in use. Forms of the customer and partner area, whose notes are
 * made by the script, use configbox/formissues.
 *
 * The error summary (showSummary(); the markup is the checkout's part 'errorsummary', [data-cb-error-summary]): after a
 * failed submit a box at the top of the form lists every problem as a link to its field and takes the focus, so a
 * screen reader reads it first and a keyboard user follows a link straight to the field. An item goes as soon as its
 * field is put right (clearMark()); the box goes with the last one.
 */
define(['configbox/tomselect'], function(tomselect) {

	"use strict";

	const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	const BOX = '.commerce2-field, .customer-field, .cb-form-field';

	const module = {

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
				return (field.checked || !field.dataset.required) ? '' : (field.dataset.messageMissing ?? '');
			}

			const value = field.value.trim();
			const isEmpty = value === '' || (field.tagName === 'SELECT' && value === '0');

			if (isEmpty) {
				return field.dataset.required ? (field.dataset.messageMissing ?? '') : '';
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
		 * Takes a field's mark and message off, as soon as it is changed.
		 *
		 * @param {Element} field
		 */
		clearMark: function(field) {
			if (field.matches?.('[aria-invalid="true"]')) {
				module.setMark(field, '');
				module.dropFromSummary(field);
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
			(field.closest(BOX) ?? field).scrollIntoView({ block: 'center', behavior: reduceMotion ? 'auto' : 'smooth' });
		},

		/**
		 * Puts the focus into the first field marked wrong (a searchable list: on its control, closed - an
		 * open list would cover the message) and brings it into view.
		 *
		 * @param {Element} scope
		 * @returns {boolean} Whether a field took the focus
		 */
		focusFirstInvalid: function(scope) {

			const field = Array.from(scope.querySelectorAll('[aria-invalid="true"]')).find((element) => element.matches('input, select, textarea') && !element.closest('.ts-wrapper'));

			if (!field) {
				return false;
			}

			module.focusField(field);

			return true;
		}

	};

	return module;

});
