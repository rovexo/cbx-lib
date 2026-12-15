/**
 * @module configbox/adminUserFields
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @exports configbox/adminUserFields
	 */
	const module = {

		initUserFieldsEach: function() {

			// NB: the old disabledValidation list is gone - the table stopped rendering
			// .browser-validation/.server-validation inputs long ago, so it disabled nothing.
			const disabledCheckoutDisplay   = ['shipping_salutation_id','shipping_first_name','shipping_last_name','shipping_country_id','shipping_email','billing_salutation_id','billing_first_name','billing_last_name','billing_country_id','billing_email'];
			const disabledCheckoutRequire   = disabledCheckoutDisplay;

			const disabledQuotationDisplay  = ['billing_salutation_id','billing_first_name','billing_last_name','billing_country_id','billing_email'];
			const disabledQuotationRequire  = disabledQuotationDisplay;

			cbj.each(disabledCheckoutDisplay, function(key, value) {

				cbj('.cb-userfield-' + value + ' .cb-userfields-show-checkout input').click(function(event) {
					if (!cbj(this).prop('checked')) {
						event.stopPropagation();
						event.preventDefault();
						window.alert('This field is needed by the system and cannot be hidden');
					}
				});

			});

			cbj.each(disabledCheckoutRequire, function(key, value) {

				cbj('.cb-userfield-' + value + ' .cb-userfields-require-checkout input').click(function(event) {
					if (!cbj(this).prop('checked')) {
						event.stopPropagation();
						event.preventDefault();
						window.alert('This field is needed by the system and cannot be made optional');
					}
				});

			});

			cbj.each(disabledQuotationDisplay, function(key, value) {

				cbj('.cb-userfield-' + value + ' .cb-userfields-show-quotation input').click(function(event) {
					if (!cbj(this).prop('checked')) {
						event.stopPropagation();
						event.preventDefault();
						window.alert('This field is needed by the system and cannot be hidden');
					}
				});

			});

			cbj.each(disabledQuotationRequire, function(key, value) {

				cbj('.cb-userfield-' + value + ' .cb-userfields-require-quotation input').click(function(event) {
					if (!cbj(this).prop('checked')) {
						event.stopPropagation();
						event.preventDefault();
						window.alert('This field is needed by the system and cannot be made optional');
					}
				});

			});

		}

	};

	return module;

});
