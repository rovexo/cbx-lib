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
			}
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

			return true;
		}

	};

	return module;

});
