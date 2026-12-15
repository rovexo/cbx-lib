/* global define: false */
/**
 * "Edit company details" in the Company tab of the partner area and the customer area: opens the
 * dialog with the change request form (views/commerce2customer/tmpl/company_change.php).
 *
 * A button names its dialog with `data-c2p-dialog="<id of the .modal>"`. Bootstrap comes from AMD, its
 * events are native (addEventListener, not jQuery). Sending the form is configbox/xhrforms': a refused
 * request is marked inside the dialog, which stays open; a request that went through puts the fresh
 * tab in place of the old one - the dialog goes with the old one, so what Bootstrap keeps on <body>
 * for an open dialog (the backdrop, the scroll lock) is cleared here.
 *
 * Bound once per document, to the document, so a view put in place keeps working.
 *
 * @module configbox/commerce2companychange
 */
define(['cbj', 'bootstrap'], function(cbj, bootstrap) {

	"use strict";

	/** @type {HTMLElement|null} The dialog that is open now */
	let openDialog = null;

	/**
	 * @param {HTMLElement} dialog
	 */
	const bind = (dialog) => {

		if (dialog.dataset.c2pDialogBound === '1') {
			return;
		}

		dialog.dataset.c2pDialogBound = '1';

		dialog.addEventListener('shown.bs.modal', () => {
			openDialog = dialog;
			// The first field, ready to type in.
			dialog.querySelector('.modal-body input:not([type="hidden"]), .modal-body textarea')?.focus();
		});

		dialog.addEventListener('hidden.bs.modal', () => {
			if (openDialog === dialog) {
				openDialog = null;
			}
		});
	};

	/**
	 * @param {MouseEvent} event
	 */
	const onClick = (event) => {

		const trigger = event.target instanceof Element ? event.target.closest('[data-c2p-dialog]') : null;

		if (!trigger) {
			return;
		}

		const dialog = document.getElementById(trigger.dataset.c2pDialog);

		if (!dialog) {
			return;
		}

		event.preventDefault();
		bind(dialog);
		bootstrap.Modal.getOrCreateInstance(dialog).show();
	};

	/** The view was put in place after a save: a dialog that went with the old one leaves nothing behind. */
	const onViewInjected = () => {

		if (!openDialog || openDialog.isConnected) {
			return;
		}

		bootstrap.Modal.getInstance(openDialog)?.dispose();
		openDialog = null;

		document.querySelectorAll('body > .modal-backdrop').forEach((backdrop) => backdrop.remove());
		document.body.classList.remove('modal-open');
		document.body.style.removeProperty('overflow');
		document.body.style.removeProperty('padding-right');
	};

	return {

		initCompanyChangeDialog: function() {

			if (document.documentElement.dataset.cbCompanyChange === '1') {
				return;
			}

			document.documentElement.dataset.cbCompanyChange = '1';
			document.addEventListener('click', onClick);
			cbj(document).on('cbViewInjected', onViewInjected);
		},

	};

});
