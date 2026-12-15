/**
 * Property-specific JS for the Kenedo "multiselect" property type.
 *
 * Declared by KenedoPropertyMultiselect via getJsInitCallsOnce(). The Kenedo view stamps the call onto the view
 * wrapper's data-init-calls-once attribute and the AMD loader in assets/main.js dispatches it - on the initial page load
 * and after every XHR view injection. See KenedoProperty for the contract.
 *
 * Two widget variants share these handlers (all delegated, so they survive XHR injection):
 * - the plain multi-<select> / short checkbox list, with its Select All / Deselect All links;
 * - the big-list PANEL (.cbx-multiselect-panel) the template renders past ~a dozen checkboxes:
 *   the count summary doubles as the expand control, the filter box narrows the list live, and
 *   Select/Deselect All apply to the items currently SHOWN - so "filter 'united', Select All"
 *   does what it reads as. The count re-renders from data-count-format, which carries the
 *   translated "%s of %s selected" pattern so this module stays language-free.
 *
 * @module configbox/properties/multiselect
 */
define(['cbj'], function(cbj) {

	"use strict";

	/** Re-renders a panel's "X of N selected" summary and its zero-selection warning tint. */
	function updateCount(panel) {

		const items = panel.find('.cb-checkbox-item input');
		const checked = items.filter(':checked').length;
		const format = panel.data('countFormat') || '%s / %s';
		const text = format.replace('%s', String(checked)).replace('%s', String(items.length));

		panel.find('.cbx-multiselect-count')
			.text(text)
			.toggleClass('text-warning', checked === 0);

	}

	/** The checkbox items a bulk action applies to: the shown ones in a panel, all of them elsewhere. */
	function targetInputs(field) {

		const panel = field.find('.cbx-multiselect-panel');

		if (panel.length) {
			return panel.find('.cb-checkbox-item:not(.cbx-filtered-out) input');
		}

		return field.find('.property-body input');

	}

	/**
	 * @exports configbox/properties/multiselect
	 */
	const multiselect = {

		initOnce: function() {

			cbj(document).on('click', '.trigger-select-all-multi', function() {
				const field = cbj(this).closest('.cb-field');
				field.find('.property-body option').prop('selected', true);
				targetInputs(field).prop('checked', true);
				field.find('.cbx-multiselect-panel').each(function() {
					updateCount(cbj(this));
				});
			});

			cbj(document).on('click', '.trigger-deselect-all-multi', function() {
				const field = cbj(this).closest('.cb-field');
				field.find('.property-body option').prop('selected', false);
				targetInputs(field).prop('checked', false);
				field.find('.cbx-multiselect-panel').each(function() {
					updateCount(cbj(this));
				});
			});

			cbj(document).on('click', '.cbx-multiselect-expand', function() {
				const open = cbj(this).closest('.cbx-multiselect-panel').toggleClass('is-open').hasClass('is-open');
				this.setAttribute('aria-expanded', open ? 'true' : 'false');
			});

			cbj(document).on('input search', '.cbx-multiselect-search', function() {

				const panel = cbj(this).closest('.cbx-multiselect-panel');
				const query = String(cbj(this).val()).trim().toLowerCase();

				// Typing implies wanting to see the matches - a filter applied to a collapsed list
				// would look like the filter did nothing.
				if (query !== '') {
					panel.addClass('is-open');
				}

				panel.find('.cb-checkbox-item').each(function() {
					const label = cbj(this).find('.cb-checkbox-label').text().toLowerCase();
					cbj(this).toggleClass('cbx-filtered-out', query !== '' && label.indexOf(query) === -1);
				});

			});

			cbj(document).on('change', '.cbx-multiselect-panel .cb-checkbox-item input', function() {
				updateCount(cbj(this).closest('.cbx-multiselect-panel'));
			});

		}

	};

	return multiselect;

});
