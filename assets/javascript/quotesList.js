/**
 * @module configbox/quotesList
 *
 * The filter panel above the back office's Quotes list (views/quotes): its pickers, and the busy state
 * of "Show quotes" while the list loads. The panel sits outside the list's view element, so the admin's
 * own picker setup does not reach it and a list refresh leaves it alone.
 */
define(['configbox/tomselect'], function(tomselect) {

	"use strict";

	return {

		initOnce: function() {

			document.addEventListener('submit', (event) => {

				if (!event.target.matches('.cb-quote-filter-form')) {
					return;
				}

				const button = event.target.querySelector('.cb-quote-filter-apply');
				button.querySelector('.spinner-border').classList.remove('d-none');
				// After the submit took its values: a disabled button would not stop it, but the form
				// must have left first.
				window.setTimeout(() => {
					button.disabled = true;
				}, 0);

			});

			// Back in the browser's history shows the page as it was left - without the busy state.
			window.addEventListener('pageshow', (event) => {
				if (event.persisted) {
					document.querySelectorAll('.cb-quote-filter-apply').forEach((button) => {
						button.disabled = false;
						button.querySelector('.spinner-border').classList.add('d-none');
					});
				}
			});

		},

		initEach: function() {
			document.querySelectorAll('.cb-quote-filter-form select').forEach((select) => {
				// "All" is a choice with an empty value; Tom Select shows such a one only when told to.
				// In the order of the page (names): by itself the picker lists numeric values ascending.
				tomselect.enhance(select, { allowEmptyOption: true, sortField: '$order' });
			});
		},

	};

});
