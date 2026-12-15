/**
 * @module configbox/punchoutAdmin
 *
 * Commerce > PunchOut and purchase orders (views/punchoutadmin): the dialogs New PunchOut account,
 * Revoke and New secret. Each dialog is a plain form in the page that posts; this module opens it,
 * puts the account it is about into it, makes the customer field a searchable picker and shows the
 * busy state while the form is on its way. The secret itself is shown by the page that follows, once.
 *
 * Every word comes from the page.
 */
define(['cbj', 'bootstrap', 'kenedo', 'configbox/tomselect'], (cbj, bootstrap, kenedo, tomselect) => {

	'use strict';

	const module = {

		initOnce() {
			cbj(document).on('click', '.cb-punchout-admin-view [data-cb-modal]', module.onOpen);
			cbj(document).on('submit', '.cb-punchout-modal form, form.cb-punchout-modal-form', module.onSubmit);
		},

		/**
		 * A dialog lives in the view, which the back office swaps without a page load. Shown, it is moved
		 * to where the back office keeps its dialogs (kenedo.getModalParent(): their spacing and colours;
		 * inside the view's layout boxes it would be drawn under the backdrop). A copy left there from an
		 * earlier visit of the screen goes first.
		 */
		initEach() {
			const parent = kenedo.getModalParent().get(0);
			document.querySelectorAll('.cb-punchout-admin-view .cb-punchout-modal').forEach((dialog) => {
				parent.querySelectorAll(`:scope > #${dialog.id}`).forEach((old) => {
					if (old !== dialog) {
						old.remove();
					}
				});
			});
			// The secret was just made: bring it into view.
			document.querySelector('.cb-punchout-admin-view .cb-punchout-secret')?.scrollIntoView({ block: 'start' });
		},

		/**
		 * @param {Event} event
		 */
		onOpen(event) {

			event.preventDefault();

			const button = event.currentTarget;
			const dialog = document.querySelector(button.dataset.cbModal);

			if (!dialog) {
				return;
			}

			dialog.querySelectorAll('.cb-punchout-modal-account-id').forEach((field) => { field.value = button.dataset.accountId ?? ''; });
			dialog.querySelectorAll('.cb-punchout-modal-account-label').forEach((label) => { label.textContent = button.dataset.accountLabel ?? ''; });
			module.setBusy(dialog, false);

			const parent = kenedo.getModalParent().get(0);
			if (dialog.parentElement !== parent) {
				parent.appendChild(dialog);
			}

			const picker = dialog.querySelector('select[data-picker-search-url]');
			if (picker) {
				tomselect.enhance(picker);
			}

			dialog.addEventListener('shown.bs.modal', function onShown() {
				dialog.removeEventListener('shown.bs.modal', onShown);
				const first = picker?.tomselect ? picker.tomselect.control_input : dialog.querySelector('input:not([type=hidden]):not([type=radio]), select');
				first?.focus();
			});

			bootstrap.Modal.getOrCreateInstance(dialog, { backdrop: 'static', keyboard: true }).show();
		},

		/**
		 * The form posts the plain way; until the next page is there its button says it is working and
		 * cannot be pressed twice.
		 *
		 * @param {Event} event
		 */
		onSubmit(event) {
			const form = event.currentTarget;
			if (form.dataset.busy === '1') {
				event.preventDefault();
				return;
			}
			module.setBusy(form, true);
		},

		/**
		 * @param {HTMLElement} scope a dialog or its form
		 * @param {boolean} busy
		 */
		setBusy(scope, busy) {
			const form = scope.tagName === 'FORM' ? scope : scope.querySelector('form');
			if (!form) {
				return;
			}
			form.dataset.busy = busy ? '1' : '0';
			form.querySelectorAll('button[type=submit][data-busy-label]').forEach((button) => {
				if (busy) {
					button.dataset.idleLabel = button.textContent;
					button.disabled = true;
					button.textContent = '';
					const spinner = document.createElement('span');
					spinner.className = 'spinner-border spinner-border-sm me-2';
					spinner.setAttribute('aria-hidden', 'true');
					button.append(spinner, document.createTextNode(button.dataset.busyLabel));
				}
				else if (button.dataset.idleLabel) {
					button.disabled = false;
					button.textContent = button.dataset.idleLabel;
				}
			});
		},

	};

	return module;
});
