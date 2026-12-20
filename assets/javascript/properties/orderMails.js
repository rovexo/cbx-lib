/**
 * @module configbox/properties/orderMails
 *
 * Settings › Order e-mails (external/kenedo/properties/tmpl/ordermails.php): "Show the built-in text" puts the
 * mail's built-in subject and text in that language into the empty fields, so a store can start from them.
 * A field that already holds the store's own words is left alone. It changes the form only - Save writes it.
 *
 * Delegated from the document: the settings form comes and goes with the admin's navigation (a full page load
 * and an XHR injection alike). After filling, the button dispatches the bubbling event
 * `cbOrderMailDefaultShown` (detail: kind, language) on the language's `.cb-order-mail-text`.
 */
define([], function() {

	"use strict";

	let bound = false;

	/**
	 * @param {HTMLElement} field
	 * @param {string} value
	 */
	const fillIfEmpty = (field, value) => {
		if (field && value !== '' && field.value.trim() === '') {
			field.value = value;
			field.dispatchEvent(new Event('input', { bubbles: true }));
			field.dispatchEvent(new Event('change', { bubbles: true }));
		}
	};

	/**
	 * @param {MouseEvent} event
	 */
	const onClick = (event) => {

		const button = event.target.closest?.('.cb-order-mail-use-default');
		if (!button) {
			return;
		}

		event.preventDefault();

		const block = button.closest('.cb-order-mail-text');
		if (!block) {
			return;
		}

		fillIfEmpty(block.querySelector('.cb-order-mail-subject'), button.dataset.subject ?? '');
		fillIfEmpty(block.querySelector('.cb-order-mail-body'), button.dataset.text ?? '');

		block.querySelector('.cb-order-mail-body, .cb-order-mail-subject')?.focus();

		block.dispatchEvent(new CustomEvent('cbOrderMailDefaultShown', {
			bubbles: true,
			detail: { kind: block.closest('.cb-order-mail')?.dataset.kind ?? '', language: block.dataset.language ?? '' },
		}));
	};

	return {

		initOnce() {
			if (bound) {
				return;
			}
			bound = true;
			document.addEventListener('click', onClick);
		},

	};

});
