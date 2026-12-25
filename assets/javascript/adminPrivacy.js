/**
 * @module configbox/adminPrivacy
 *
 * The "Data protection" card on the customer screens (views/adminprivacycard). Two things:
 *
 * - "Download all data": the shared configbox/dataDownload (sent in the background, saved as a file).
 * - "Anonymise on a deletion request": the button stays off until the confirmation is ticked; then the [data-name]
 *   fields are posted through a form of their own (the card sits inside the screen's form) and the button shows that
 *   it is working; the page comes back with the result as a message. Event: `cbx:privacy-anonymise-sent` (bubbling,
 *   on .cb-privacy-anonymise-form) just before.
 *
 * Hooks: .cb-privacy-card, .cb-privacy-anonymise, .cb-privacy-anonymise-toggle, .cb-privacy-anonymise-form, .cb-privacy-anonymise-cancel,
 * .cb-privacy-confirm, .cb-privacy-busy.
 */
define(['configbox/dataDownload'], function(dataDownload) {

	"use strict";

	/**
	 * @param {HTMLElement} button
	 * @param {boolean} busy
	 */
	const setBusy = (button, busy) => {
		const spinner = button.querySelector('.cb-privacy-busy');
		spinner?.classList.toggle('d-none', !busy);
		button.disabled = busy;
		button.setAttribute('aria-busy', busy ? 'true' : 'false');
	};

	/**
	 * @param {HTMLElement} card
	 */
	const startAnonymise = (card) => {

		const details = card.querySelector('.cb-privacy-anonymise');
		const toggle = card.querySelector('.cb-privacy-anonymise-toggle');
		const form = card.querySelector('.cb-privacy-anonymise-form');

		if (details && toggle) {
			details.addEventListener('toggle', () => {
				toggle.setAttribute('aria-expanded', details.open ? 'true' : 'false');
				details.classList.toggle('cb-privacy-anonymise--open', details.open);
			});
			// "Cancel" folds it again and gives the focus back to its title
			card.querySelector('.cb-privacy-anonymise-cancel')?.addEventListener('click', () => {
				details.open = false;
				toggle.focus();
			});
		}

		if (!form) {
			return;
		}

		const confirm = form.querySelector('.cb-privacy-confirm');
		const button = form.querySelector('.cb-privacy-anonymise-submit');

		const sync = () => {
			button.disabled = !confirm?.checked;
		};

		confirm?.addEventListener('change', sync);
		sync();

		// Enter in the reference must not save the customer screen around the card.
		form.querySelectorAll('input[type="text"]').forEach((input) => {
			input.addEventListener('keydown', (event) => {
				if (event.key === 'Enter') {
					event.preventDefault();
				}
			});
		});

		button.addEventListener('click', () => {

			if (!confirm?.checked) {
				return;
			}

			// The card sits inside the screen's own form, so the fields are posted through a form of their own.
			const post = document.createElement('form');
			post.method = 'post';
			post.action = form.dataset.action;
			post.hidden = true;
			form.querySelectorAll('[data-name]').forEach((field) => {
				if (field.type === 'checkbox' && !field.checked) {
					return;
				}
				const input = document.createElement('input');
				input.type = 'hidden';
				input.name = field.dataset.name;
				input.value = field.value;
				post.appendChild(input);
			});
			document.body.appendChild(post);

			setBusy(button, true);
			form.dispatchEvent(new CustomEvent('cbx:privacy-anonymise-sent', { bubbles: true }));
			post.submit();

		});

	};

	return {

		/**
		 * Starts every card on the page that is not started yet - on a full page load and after an injection.
		 */
		initEach: function() {

			// The card's download form is the shared one (configbox/dataDownload).
			dataDownload.initEach();

			document.querySelectorAll('.cb-privacy-card').forEach((card) => {

				if (card.dataset.privacyStarted === '1') {
					return;
				}

				card.dataset.privacyStarted = '1';

				startAnonymise(card);

			});

		},

	};

});
