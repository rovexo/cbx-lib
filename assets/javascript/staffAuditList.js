/**
 * @module configbox/staffAuditList
 *
 * The filter panel above the back office's Staff activity list (views/adminstaffaudit, part 'filters'): its
 * pickers - "Who" always searchable (data-always-search), the others as Tom Select decides - and the busy state of
 * Apply while the list loads. Hooks: the form .cb-staff-audit-filter-form, its fields [data-cb-staff-audit-filter],
 * the button .cb-staff-audit-filter-apply. Works on a full page load and after the list is re-rendered (initEach).
 */
define(['configbox/tomselect'], function(tomselect) {

	"use strict";

	return {

		initOnce: function() {

			document.addEventListener('submit', (event) => {

				if (!event.target.matches('.cb-staff-audit-filter-form')) {
					return;
				}

				const button = event.target.querySelector('.cb-staff-audit-filter-apply');
				button?.querySelector('.spinner-border')?.classList.remove('d-none');
				// After the submit took its values: the form must have left first.
				window.setTimeout(() => {
					if (button) {
						button.disabled = true;
					}
				}, 0);

			});

			// Back in the browser's history shows the page as it was left - without the busy state.
			window.addEventListener('pageshow', (event) => {
				if (event.persisted) {
					document.querySelectorAll('.cb-staff-audit-filter-apply').forEach((button) => {
						button.disabled = false;
						button.querySelector('.spinner-border')?.classList.add('d-none');
					});
				}
			});

		},

		initEach: function() {
			document.querySelectorAll('.cb-staff-audit-filter-form select[data-cb-staff-audit-filter]').forEach((select) => {
				// "Everyone"/"Everything" is a choice with an empty value; Tom Select shows such a one only when told to.
				tomselect.enhance(select, { allowEmptyOption: true, sortField: '$order' });
			});
		},

	};

});
