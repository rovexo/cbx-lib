/**
 * Property-specific JS for the Kenedo "groupPrice" property type.
 *
 * Declared by KenedoPropertyGroupPrice via getJsInitCallsOnce(). The Kenedo view stamps the call onto the view
 * wrapper's data-init-calls-once attribute and the AMD loader in assets/main.js dispatches it - on the initial page
 * load and after every XHR view injection (cbViewInjected). See KenedoProperty for the contract.
 *
 * All handlers are registered via document delegation, so they survive XHR injection and must only be attached once
 * (the AMD loader de-dupes 'once' calls for us).
 *
 * @module configbox/properties/groupPrice
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * Price overrides ultimately get stored as a JSON string holding all overrides. This function gets called after any
	 * change made in the UI. It collects the overrides in the HTML and puts it as JSON in the hidden input (with class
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
				'group_id': cbj(this).data('group-id'),
				'price': cbj(this).find('.chosen-price').val()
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
	 * @exports configbox/properties/groupPrice
	 */
	let groupPrice = {

		initOnce: function() {

			cbj(document).on('click', '.property-type-groupPrice .trigger-show-group-picker', function() {
				let wrapper = cbj(this).closest('.property-type-groupPrice');

				wrapper.find('.group-picker').show();
				wrapper.find('.trigger-show-group-picker').hide();
				wrapper.find('.trigger-cancel-group-picker').show();
			});

			cbj(document).on('click', '.property-type-groupPrice .trigger-cancel-group-picker', function() {
				let wrapper = cbj(this).closest('.property-type-groupPrice');
				wrapper.find('.group-picker').hide();
				wrapper.find('.trigger-show-group-picker').show();
				wrapper.find('.trigger-cancel-group-picker').hide();
			});

			cbj(document).on('keyup change', '.property-type-groupPrice .chosen-price', function() {
				let wrapper = cbj(this).closest('.property-type-groupPrice');
				updateOverrideJson(wrapper);
			});

			cbj(document).on('click', '.property-type-groupPrice .trigger-add-price-override', function() {
				let wrapper = cbj(this).closest('.property-type-groupPrice');
				let groupId = cbj(this).data('group-id');
				let html = cbj(wrapper).find('.price-override-blueprint .price-override').clone();

				html.attr('data-group-id', groupId);
				html.find('.group-title-field').text(cbj(this).text());

				wrapper.find('.price-overrides').append(html);
				cbj(this).addClass('used-already');
				wrapper.find('.trigger-cancel-group-picker').trigger('click');

				updateOverrideJson(wrapper);

			});

			cbj(document).on('click', '.property-type-groupPrice .trigger-remove-price-override', function() {
				let wrapper = cbj(this).closest('.property-type-groupPrice');
				let groupId = cbj(this).closest('.price-override').data('group-id');

				cbj(this).closest('.price-override').remove();
				wrapper.find('.group-picker .group-id-' + groupId).removeClass('used-already');

				updateOverrideJson(wrapper);

			});

		}

	};

	return groupPrice;

});
