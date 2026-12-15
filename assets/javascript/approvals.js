/**
 * @module configbox/approvals
 *
 * The storefront page Approvals (view=approvals) and the pricing pages reached from it
 * (view=quotepricing). Deciding, "Apply" of "Adjust before deciding" and filtering are configbox/xhrforms'
 * job or plain forms (they send the form, show the button busy and put the fresh page in place); this
 * module:
 *  - keeps an account request's hidden `mode` in step with the company chosen: the first choice is
 *    "a new company" (mode new), any other an existing one (mode existing);
 *  - makes the pickers searchable Tom Selects (configbox/tomselect): the company an account request is
 *    approved for (the list grows with the store), and the pricing list's filters.
 */
define(['cbj', 'configbox/tomselect'], function(cbj, tomselect) {
	'use strict';

	/** The pickers this module makes searchable. */
	const PICKERS = '.cb-approvals-view select.cb-approval-company-select, .cb-quote-pricing-view .cb-quote-pricing-filters select';

	const module = {

		initApprovals() {
			cbj(document).on('change', '.cb-approvals-view .cb-approval-company-select', (event) => {
				const select = event.currentTarget;
				const mode = select.closest('.cb-approval-company')?.querySelector('.cb-approval-mode');
				if (mode) {
					mode.value = (select.value === '0') ? 'new' : 'existing';
				}
			});
		},

		/**
		 * Idempotent (tomselect.enhance leaves an enhanced select alone): runs again when configbox/xhrforms
		 * puts a fresh view in place.
		 */
		initSelectsEach() {
			document.querySelectorAll(PICKERS).forEach((select) => {
				// "Every status", "Any" have an empty value: without this Tom Select takes them for a
				// placeholder, and the filter could not be taken off again.
				tomselect.enhance(select, { allowEmptyOption: true });
			});
		},

	};

	return module;
});
