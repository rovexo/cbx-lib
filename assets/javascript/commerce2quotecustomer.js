/* global define: false */
/**
 * @module configbox/commerce2quotecustomer
 *
 * The dialog behind "Edit" on a sales partner's quote (views/commerce2quote/tmpl/customerdialog.php):
 *  - "Edit" opens it (a Bootstrap 5 modal - the component's own Bootstrap, never the host's global);
 *  - choosing a customer puts that customer's details in the fields (the option's data-customer),
 *    "A new customer" empties them, "Without naming a customer" hides them (and leaves them out of
 *    what is sent);
 *  - a list of more than ten customers is searchable (configbox/tomselect, ConfigboxCustomerSelectHelper).
 *
 * Sending is configbox/commerce2quotepage's, as for every form on the page: the busy button, what the
 * server refused under each field, and - once saved - the dialog closes and the page is put in place.
 * The handlers are bound to the document once, so a page put in place keeps working.
 */
define(['bootstrap', 'configbox/tomselect', 'configbox/formissues', 'configbox/phonefield'], function(bootstrap, tomselect, formissues, phonefield) {

	"use strict";

	/** The fields of the details, by the key data-customer uses for them. */
	const FIELDS = { display_name: 'name', email: 'email', phone: 'phone', tax_id: 'taxId' };

	/**
	 * Puts the details of the customer chosen in the fields.
	 *
	 * @param {HTMLFormElement} form
	 */
	const fillDetails = (form) => {

		const choice = form.querySelector('select[name="customer_id"]');
		const details = form.querySelector('.commerce2-quote-customer-details');

		if (!choice || !details) {
			return;
		}

		const unnamed = (choice.value === '0');
		details.hidden = unnamed;
		details.disabled = unnamed;

		if (unnamed) {
			return;
		}

		// A customer found on the server is an option of the Tom Select; the others are the select's own too.
		const json = choice.tomselect?.options[choice.value]?.customer ?? choice.selectedOptions[0]?.dataset.customer;
		const customer = json ? JSON.parse(json) : null;

		Object.entries(FIELDS).forEach(([name, key]) => {
			const control = form.elements.namedItem(`customer_${name}`);
			if (control instanceof HTMLInputElement) {
				control.value = customer?.[key] ?? '';
			}
		});

		const kind = form.elements.namedItem('customer_kind');
		if (kind instanceof HTMLSelectElement) {
			kind.value = customer?.kind || 'organization';
		}
	};

	/**
	 * @param {HTMLElement} dialog
	 */
	const open = (dialog) => {

		const form = dialog.querySelector('form');
		const choice = dialog.querySelector('select[name="customer_id"]');

		if (choice && tomselect.wantsSearch(choice)) {
			tomselect.enhance(choice);
		}

		// Done on a page load; not on a page that configbox/commerce2quotepage has put in place since.
		phonefield.init(dialog);

		// What was typed and not saved last time is gone: the dialog shows the quote as it is.
		if (form) {
			form.reset();
			// Nor what the server refused last time.
			formissues.show(form, {}, '');
			choice?.tomselect?.setValue(choice.value, true);
			fillDetails(form);
		}

		bootstrap.Modal.getOrCreateInstance(dialog).show();
	};

	return {

		/** Once per document. */
		initCustomerDialog: function() {

			if (document.documentElement.dataset.cbQuoteCustomer === '1') {
				return;
			}

			document.documentElement.dataset.cbQuoteCustomer = '1';

			document.addEventListener('click', (event) => {
				const button = event.target.closest?.('.button-commerce2-quote-edit-customer');
				if (!button) {
					return;
				}
				const dialog = document.querySelector(button.dataset.bsTarget || '#commerce2-quote-customer-dialog');
				if (dialog) {
					event.preventDefault();
					open(dialog);
				}
			});

			document.addEventListener('change', (event) => {
				if (event.target.matches?.('.commerce2-quote-customer-form select[name="customer_id"]')) {
					fillDetails(event.target.form);
				}
			});

			// The focus goes to the first field once it is open.
			document.addEventListener('shown.bs.modal', (event) => {
				if (event.target.id === 'commerce2-quote-customer-dialog') {
					event.target.querySelector('.commerce2-quote-customer-details:not([hidden]) input, select[name="customer_id"]')?.focus();
				}
			});
		}

	};

});
