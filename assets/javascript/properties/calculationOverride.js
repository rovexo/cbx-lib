/**
 * Property-specific JS for the Kenedo "calculationOverride" property type.
 *
 * Declared by KenedoPropertyCalculationOverride via getJsInitCallsOnce(). The Kenedo view stamps the call onto the
 * view wrapper's data-init-calls-once attribute and the AMD loader in assets/main.js dispatches it - on the initial
 * page load and after every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * The calculation-select / join-link behavior is shared with the 'calculation' property and lives in the
 * configbox/properties/calculation module, which KenedoPropertyCalculationOverride also declares.
 *
 * All handlers are registered via document delegation, so they survive XHR injection and must only be attached once.
 * Depends on tomselect because newly added override rows get their select turned into a Tom Select drop-down.
 *
 * @module configbox/properties/calculationOverride
 */
define(['cbj', 'configbox/tomselect'], function(cbj, tomselect) {

	"use strict";

	/**
	 * Price overrides ultimately get stored as a JSON string holding all overrides. This function gets called after any
	 * change made in the UI. It collects the overrides in the HTML and writes the JSON in the hidden input (with class
	 * .overrides-json-data). It also hides the 'add override' button if there are overrides for all groups (and vice
	 * versa).
	 *
	 * @param {jQuery} wrapper jQuery object with the property
	 */
	let updateOverrideJson = function(wrapper) {

		// Prime the array to store, loop through all overrides to collect group ids and prices..
		let overrides = [];
		wrapper.find('.price-overrides .price-override').each(function(){
			overrides.push({
				'group_id': parseInt(cbj(this).data('group-id')),
				'calculation_id': parseInt(cbj(this).find('.calculation-select').val())
			});
		});

		// ..then store the array as JSON in the hidden input
		wrapper.find('.overrides-json-data').val(window.JSON.stringify(overrides));

		// Check if we got overrides for all groups already - if so, hide the 'add override' button (or show it)
		let countOverrides = overrides.length;
		let countGroups = wrapper.find('.trigger-add-price-override').length;

		if (countOverrides >= countGroups) {
			wrapper.find('.trigger-show-group-picker').addClass('hidden');
		}
		else {
			wrapper.find('.trigger-show-group-picker').removeClass('hidden');
		}

	};

	/**
	 * @exports configbox/properties/calculationOverride
	 */
	let calculationOverride = {

		initOnce: function() {

			cbj(document).on('click', '.property-type-calculationOverride .trigger-show-group-picker', function() {
				let wrapper = cbj(this).closest('.property-type-calculationOverride');

				wrapper.find('.group-picker').show();
				wrapper.find('.trigger-show-group-picker').hide();
				wrapper.find('.trigger-cancel-group-picker').show();
			});

			cbj(document).on('click', '.property-type-calculationOverride .trigger-cancel-group-picker', function() {
				let wrapper = cbj(this).closest('.property-type-calculationOverride');
				wrapper.find('.group-picker').hide();
				wrapper.find('.trigger-show-group-picker').show();
				wrapper.find('.trigger-cancel-group-picker').hide();
			});

			cbj(document).on('change', '.property-type-calculationOverride .calculation-select', function() {
				let wrapper = cbj(this).closest('.property-type-calculationOverride');
				updateOverrideJson(wrapper);
			});

			cbj(document).on('click', '.property-type-calculationOverride .trigger-add-price-override', function() {

				// Get stuff
				let wrapper = cbj(this).closest('.property-type-calculationOverride');
				let groupId = cbj(this).data('group-id');
				let html = cbj(wrapper).find('.price-override-blueprint .price-override').clone();

				// Set group ID and the label
				html.attr('data-group-id', groupId);
				html.find('.group-title-field').text(cbj(this).text());

				// Give the cloned select a unique id/name (was needed for the old Chosen widget; harmless for Tom Select)
				let randomId = 'dummy-id-for-chosen-' + Math.floor(Math.random() * 10000);

				let select = html.find('.calculation-select');
				select.attr('id', randomId).attr('name', randomId);

				let joinLink = html.find('.trigger-open-join-link-modal');
				joinLink.attr('data-name-form-control', joinLink.attr('data-name-form-control').replace('PLACEHOLDER_CALC_SELECT', randomId));

				// Put the thing in place
				wrapper.find('.price-overrides').append(html);

				// Enhance the new select with Tom Select
				select.each(function() {
					if (!this.tomselect) {
						tomselect.enhance(this);
					}
				});

				// Mark the group as used
				cbj(this).addClass('used-already');

				// Close the picker on the cheap
				wrapper.find('.trigger-cancel-group-picker').trigger('click');

				// Finally update the JSON data for storage
				updateOverrideJson(wrapper);

			});

			cbj(document).on('click', '.property-type-calculationOverride .trigger-remove-price-override', function() {
				let wrapper = cbj(this).closest('.property-type-calculationOverride');
				let groupId = cbj(this).closest('.price-override').data('group-id');

				cbj(this).closest('.price-override').remove();
				wrapper.find('.group-picker .group-id-' + groupId).removeClass('used-already');

				updateOverrideJson(wrapper);

			});

		}

	};

	return calculationOverride;

});
