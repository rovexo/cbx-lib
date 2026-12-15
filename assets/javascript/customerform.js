/**
 * @module configbox/customerform
 */
define(['cbj', 'bootstrap', 'configbox/tomselect'], function(cbj, bootstrap, tomselect) {

	"use strict";

	/**
	 * Re-syncs a Tom Select-enhanced <select> with its current <option>s. The cascade handlers below rebuild the
	 * option list via AJAX (.html('')/.append(...)); Tom Select caches its options internally, so it must be told
	 * to re-read them. This is the Tom Select equivalent of the old Chosen 'chosen:updated' trigger.
	 *
	 * We clearOptions() first because sync() only ADDS options found in the DOM - it does not remove ones that were
	 * deleted (e.g. the previous country's states). Without the clear, stale options accumulate and a leftover
	 * selection can stick. clearOptions() + sync() makes Tom Select mirror the DOM exactly, including the current value.
	 *
	 * @param {jQuery} jqSelect
	 */
	function refreshDropdown(jqSelect) {

		const el = jqSelect.get(0);

		if (!el || !el.tomselect) {
			return;
		}

		// Whether a search box is warranted can change with the option list, and this is the place where the
		// option list changes: the state dropdown is enhanced while it still holds "select a country first" —
		// one option, no search — and comes back from the cascade with fifty. Tom Select decides about its
		// control input when it is constructed and offers no way to add one later, so when the verdict flips
		// the instance is rebuilt. The selected value survives it.
		if (tomselect.wantsSearch(el) !== tomselect.hasSearch(el)) {

			const value = el.value;
			const options = el.innerHTML;

			el.tomselect.destroy();

			// destroy() restores the markup Tom Select captured when it was constructed. For the state dropdown
			// that markup is "select a country first" — precisely the options the cascade has just replaced — so
			// the freshly fetched list has to be put back before the new instance reads it.
			el.innerHTML = options;
			el.value = value;

			tomselect.enhance(el);

			return;
		}

		el.tomselect.clearOptions();
		el.tomselect.sync();
	}

	/**
	 * A cascade select's own change: when the browser's address auto-fill set the <select>, its Tom
	 * Select still shows the old value and is re-synced. When the customer picked the option in the
	 * Tom Select, both agree and nothing is done - re-syncing an instance that still has the focus
	 * reopens its list right after the choice.
	 *
	 * @param {jQuery} jqSelect
	 */
	function refreshIfFilledOutside(jqSelect) {
		const el = jqSelect.get(0);
		if (!el || !el.tomselect || String(el.tomselect.getValue()) === String(el.value)) {
			return;
		}
		refreshDropdown(jqSelect);
	}

	/**
	 * Empties a cascade dropdown but keeps its "please choose" option (value 0), selected. The
	 * rebuilds used to wipe it with everything else, which silently made the first REAL entry the
	 * select's value: whichever state sorts first was what posted when the customer never touched
	 * the field - a choice made by sort order, not by the customer - while a required-field check
	 * could no longer fire. The placeholder's label is whatever the server rendered (translated),
	 * captured before the wipe so it survives any number of rebuilds.
	 *
	 * @param {jQuery} jqSelect
	 */
	function resetOptions(jqSelect) {
		// The server stamps the right label as data-placeholder (helpers/country.php); the markup's
		// own option-0 is the fallback, but its text can be stale ("Select a country first" on a
		// state select that now has a country).
		const placeholderText = jqSelect.data('placeholder') || jqSelect.find('option[value="0"]').first().text();
		jqSelect.html('');
		jqSelect.append(cbj('<option>', {value: '0', text: placeholderText, selected: true}));
	}

	/**
	 * @exports configbox/customerform
	 */
	let module = {

		initCustomerFormEach: function() {

			cbj('.view-customerform .cb-popover').each(function() {
				new bootstrap.Popover(this, {});
			})


			// Enhance the form's selects with Tom Select (BS5 theme). Idempotent: Tom Select stores its instance on
			// element.tomselect, so already-enhanced selects (initCustomerFormEach re-runs on XHR re-injection, and the
			// admin's own initChosenDropdowns may also target .chosen-dropdown) are skipped.
			// Selects only: Tom Select gives its wrapper the select's classes, so once another module has enhanced
			// one first (the time zone select, configbox/timezone), its wrapper matches the class too - and has no
			// options, which threw and left the form without its Save handler.
			cbj('.view-customerform select.chosen-dropdown').each(function() {
				tomselect.enhance(this);
			});
		},

		/**
		 * The storefront's other address forms - the customer area's address book, the partner area's
		 * customer form and application, the company account request - use the same country, state,
		 * county and city selects (helpers/country.php) and the cascade below; this makes them the same
		 * searchable Tom Selects. Idempotent, like initCustomerFormEach.
		 */
		initAddressSelectsEach: function() {
			cbj('.commerce2-partner-view select.chosen-dropdown').each(function() {
				// Searchable from the start, however short the list is now: a state select holds one
				// "choose a country first" option until the cascade fills it. Built without a search
				// box, refreshDropdown() would rebuild it once the list grows, under the customer's
				// hands (a rebuilt instance came up with its list open again).
				this.dataset.alwaysSearch = '1';
				tomselect.enhance(this);
			});
		},

		initCustomerForm: function() {

			// Hide or show the delivery address section
			cbj(document).on('change', '.view-customerform .trigger-toggle-same-delivery', function() {

				if (cbj(this).prop('checked') === true) {
					// Hide the delivery fields
					cbj(this).closest('.customer-form-sections').removeClass('show-delivery-fields');
				}
				else {

					// Copy over billing to delivery (but only the first time the user un-checks 'same as billing').
					// .data('got-toggled') is unset (=== undefined) on the first toggle, so a plain truthiness check
					// gates the one-time copy. (The old code compared against the string 'undefined', which was never
					// true, so the copy never ran.)
					if (!cbj(this).data('got-toggled')) {

						cbj(this).data('got-toggled', true);

						let customerFields = cbj(this).closest('.view-customerform').data('customer-fields');
						let formType = cbj(this).closest('.view-customerform').find('#form_type').val();

						// Copy info over from billing (each shipping_* field has a billing_* pendant)
						for (let key in customerFields) {
							if (customerFields.hasOwnProperty(key)) {
								let obj = customerFields[key];
								if (obj['show_' + formType] == '1' && obj.field_name.indexOf('shipping_') === 0) {

									let billingField = cbj('#' + obj.field_name.replace(/^shipping_/, 'billing_'));
									let deliveryField = cbj('#' + obj.field_name);

									if (deliveryField.length && billingField.length) {

										if (deliveryField.is('select')) {
											// Selects (salutation/country/state/county) can hold a different option set than
											// their billing pendant (the cascades rebuild state/county per country). Clone the
											// billing select's options AND value so the copied value is always selectable -
											// this mirrors billing exactly without racing the country->state->county AJAX chain.
											deliveryField.html(billingField.html());
											deliveryField.val(billingField.val());
											// Re-sync Tom Select with the cloned options + value
											refreshDropdown(deliveryField);
										}
										else {
											deliveryField.val(billingField.val());
										}

									}
								}
							}
						}

					}

					// The copied values are as valid as their billing originals - clear any stale invalid marks
					const shippingSection = cbj(this).closest('.customer-form-sections').find('.customer-form-section-delivery');
					shippingSection.find('.is-invalid').removeClass('is-invalid');
					shippingSection.find('.customer-field').removeClass('invalid');
					shippingSection.find('.invalid-feedback').text('');

					// Make the delivery fields show up
					cbj(this).closest('.customer-form-sections').addClass('show-delivery-fields');

				}

			});

			// Checking the box 'I have an account' makes the login box appear (and vice versa)
			cbj(document).on('change', '.recurring-customer-login #show-login', function() {
				let loginBox = cbj(this).closest('.recurring-customer-login').find('.login-wrapper').show();
				if (cbj(this).prop('checked') === true) {
					loginBox.show();
				}
				else {
					loginBox.hide();
				}
			});

			// Clicks on the customer form login button make a call to the user controller and then the customer form reloads
			cbj(document).on('click', '.recurring-customer-login .trigger-login', function() {

				// Deal with multiple mouse clicks
				if (cbj(this).hasClass('processing')) {
					return;
				}

				// Add the spinner to the button
				cbj(this).addClass('processing');

				let wrapper = cbj(this).closest('.recurring-customer-login');

				// Reset any feedback
				wrapper.find('.feedback').text('');

				let username = wrapper.find('.input-username').val();
				let password = wrapper.find('.input-password').val();

				cbrequire(['configbox/server'], function (server) {

					// requestLogin resolves a CbResponse for every status now (401 on a bad password), so
					// there is one path and no `errorMessage` key to remember.
					server.requestLogin(username, password)

						.then(function(response) {

							if (!response.ok) {
								wrapper.find('.login-box .form-control').addClass('is-invalid');
								const feedback = wrapper.find('.login-box .feedback');
								if (feedback.length !== 0) {
									feedback.text(response.errors.join(' '));
								}
								else {
									window.alert(response.errors.join('\n'));
								}
								return;
							}

							cbj(document).trigger('cbLogin');
							let refreshUrl = wrapper.closest('.view-customerform').data('view-url');
							wrapper.closest('.view-customerform').load(refreshUrl, function() {
								cbj(document).trigger('cbViewInjected');
							});

						})
						.catch(function() {
							window.alert(wrapper.find('.login-box').data('text-send-failed') || 'The sign-in could not be sent. Please check your connection and try again.');
						})
						.then(function() {
							wrapper.find('.login-box .processing').removeClass('processing');
						});

				});

			});

			// Clicking on 'Recover Password' makes the right box appear
			cbj(document).on('click', '.recurring-customer-login .trigger-recover-password', function() {

				// Copy the email address from login-box over to recover box
				let email = cbj(this).closest('.login-wrapper').find('.input-username').val();
				if (email) {
					cbj(this).closest('.recurring-customer-login').find('.recover-box .input-username').val(email);
				}

				cbj(this).closest('.recurring-customer-login').find('.login-box').hide();
				cbj(this).closest('.recurring-customer-login').find('.recover-box').show();
				cbj(this).closest('.recurring-customer-login').find('.change-password-box').hide();
			});

			// Clicking on 'Cancel' brings back the login box
			cbj(document).on('click', '.recurring-customer-login .trigger-cancel-recovery', function() {
				cbj(this).closest('.recurring-customer-login').find('.login-box').show();
				cbj(this).closest('.recurring-customer-login').find('.recover-box').hide();
				cbj(this).closest('.recurring-customer-login').find('.change-password-box').hide();
			});

			// Keystrokes in text fields remove the invalid-flag
			cbj(document).on('keyup', '.view-customerform .customer-field .form-control', function() {
				cbj(this).removeClass('is-invalid');
				cbj(this).closest('.customer-field').removeClass('invalid').find('.invalid-feedback').text('');
			});

			// Changes in dropdowns remove the invalid-flag
			cbj(document).on('change', '.view-customerform .customer-field select', function() {
				cbj(this).removeClass('is-invalid');
				cbj(this).closest('.customer-field').removeClass('invalid').find('.invalid-feedback').text('');
			});

			// Typing in the login/recovery boxes clears a failed attempt's invalid marks
			cbj(document).on('keyup', '.recurring-customer-login .form-control', function() {
				cbj(this).closest('.login-box, .recover-box, .change-password-box').find('.is-invalid').removeClass('is-invalid');
			});

			// Clicks on 'Recover Password' make the server send out an email with a code and the next panel appears
			cbj(document).on('click', '.recurring-customer-login .trigger-request-verification-code', function() {

				// Deal with multiple mouse clicks
				if (cbj(this).hasClass('processing')) {
					return;
				}

				// Add the spinner to the button
				cbj(this).addClass('processing');

				// Get the email address from the form
				let email = cbj(this).closest('.recover-box').find('.input-username').val();

				// Get a reference to the box wrapper
				let wrapper = cbj(this).closest('.recurring-customer-login');

				// Reset any feedback
				wrapper.find('.feedback').text('');

				cbrequire(['configbox/server'], function (server) {

					// Get the verification email sent
					server.requestPasswordChangeVerificationCode(email)

						.done(function(response){
							if (response.success === false) {
								if (wrapper.find('.recover-box .feedback').length !== 0) {
									wrapper.find('.recover-box .feedback').text(response.errorMessage);
								}
								else {
									window.alert(response.errorMessage);
								}
							}
							else {
								wrapper.find('.recover-box').hide();
								wrapper.find('.change-password-box').show();
							}
						})
						.always(function(){
							wrapper.find('.recover-box .processing').removeClass('processing');
						});

				});

			});

			// Clicking on 'Change Password' sends code and new password to the server. If all goes well, the customer
			// gets logged in and the customer form reloads.
			cbj(document).on('click', '.recurring-customer-login .trigger-change-password', function() {

				// Deal with multiple mouse clicks
				if (cbj(this).hasClass('processing')) {
					return;
				}

				// Add the spinner to the button
				cbj(this).addClass('processing');

				// Get the email address from the form
				let code = cbj(this).closest('.change-password-box').find('.input-verification').val();
				let password = cbj(this).closest('.change-password-box').find('.input-new-password').val();

				// Get a reference to the box wrapper
				let wrapper = cbj(this).closest('.recurring-customer-login');

				// Reset any feedback
				wrapper.find('.feedback').text('');

				cbrequire(['configbox/server'], function (server) {

					// Send the email for the verification code
					server.requestPasswordChange(code, password, true)

						/**
						 * @param {JsonResponses.submitPasswordAndCode} response
						 */
						.done(function(response) {

							if (response.success === false) {
								cbj.each(response.errors, function(i, error){
									wrapper.find('.change-password-box .feedback').append('<div>'+error.message+'</div>');
								});
							}
							else {
								let refreshUrl = wrapper.closest('.view-customerform').data('view-url');
								cbj(document).trigger('cbLogin');
								wrapper.closest('.view-customerform').load(refreshUrl, function() {
									cbj(document).trigger('cbViewInjected');
								});
							}
						})
						.always(function(){
							wrapper.find('.processing').removeClass('processing');
						});


				});

			});

			// Hitting the enter key on the customer form login form triggers a click on the respective primary button
			cbj(document).on('keyup', '.recurring-customer-login', function(event) {

				// We're only interested in 'Enter'
				if(event.which !== 13) {
					return;
				}

				// Prepare the wrapper for convenience
				let wrapper = cbj(this).closest('.recurring-customer-login');

				// See what's the origin, afterwards check in which box we're in
				let origin = cbj(event.target);

				if (origin.closest('.login-box').length !== 0) {
					wrapper.find('.trigger-login').trigger('click');
				}

				if (origin.closest('.recover-box').length !== 0) {
					wrapper.find('.trigger-request-verification-code').trigger('click');
				}
				if (origin.closest('.change-password-box').length !== 0) {
					wrapper.find('.trigger-change-password').trigger('click');
				}

			});

			// From here on it's all about things that appear in many different views:
			// We put that here instead of in a separate module to avoid another request to speed things up.

			// CUSTOMER FORM: If a country dropdown changes, it updates the state dropdown
			cbj(document).on('change', 'select.updates-states', function() {

				// In case the change was triggered by the browser's address auto-fill, update the enhanced dropdown
				refreshIfFilledOutside(cbj(this));

				// Get the selected ID
				let countryId = parseInt(cbj(this).val());

				// Get the ID of the state dropdown
				let stateSelectId = cbj(this).data('state-select-id');

				// Get the connected state dropdown
				let stateDropdown = cbj('#' + stateSelectId);

				// If there is no state dropdown, stop doing things
				if (stateDropdown.length === 0) {
					return;
				}

				// No country ID means we we remove all options from the state dropdown
				if (countryId === 0) {
					stateDropdown.html('<option value="0" selected="selected"></option>');
					stateDropdown.prop('disabled', true);
					refreshDropdown(stateDropdown);
					stateDropdown.trigger('change');
					return;
				}

				cbrequire(['configbox/server'], function(configbox) {

					configbox.makeRequest('customerform', 'getStates', {country_id : countryId})

						.done(function(states) {

							// Remove any existing options and un-disable it
							resetOptions(stateDropdown);
							stateDropdown.prop('disabled', false);

							// Mark the field in case we got no options for it
							if (states.length === 0) {
								stateDropdown.closest('.customer-field').addClass('has-no-data');
							}
							else {
								stateDropdown.closest('.customer-field').removeClass('has-no-data');
							}

							// Loop and add the options
							cbj.each(states, function(i, item) {
								stateDropdown.append('<option value="'+item.id+'">'+item.name+'</option>');
							});

							// Re-sync Tom Select with the new options, then dispatch change to drive the next cascade
							refreshDropdown(stateDropdown);
							stateDropdown.trigger('change');

						});

				});

			});

			// CUSTOMER FORM: If a state dropdown changes, it updates the county dropdown
			cbj(document).on('change', '.view-customerform select.updates-counties, .commerce2-partner-view select.updates-counties', function() {

				// In case the change was triggered by the browser's address auto-fill, update the enhanced dropdown
				refreshIfFilledOutside(cbj(this));

				// Get the selected ID
				let stateId = parseInt(cbj(this).val());

				// Get the ID of the state dropdown
				let countySelectId = cbj(this).data('county-select-id');

				// Get the connected county dropdown
				let countyDropdown = cbj('#' + countySelectId);

				// If there is none, stop doing things
				if (countyDropdown.length === 0) {
					return;
				}

				// If the user selected no state, clear the county dropdown
				if (stateId === 0) {
					countyDropdown.html('<option value="0" selected="selected"></option>');
					countyDropdown.prop('disabled', true);
					refreshDropdown(countyDropdown);
					countyDropdown.trigger('change');
					return;
				}

				cbrequire(['configbox/server'], function(configbox) {

					configbox.makeRequest('customerform', 'getCounties', {state_id : stateId})

						.done(function(counties) {

							// Remove any existing options and un-disable it
							resetOptions(countyDropdown);
							countyDropdown.prop('disabled', false);

							// Mark the field in case we got no options for it
							if (counties.length === 0) {
								countyDropdown.closest('.customer-field').addClass('has-no-data');
							}
							else {
								countyDropdown.closest('.customer-field').removeClass('has-no-data');
							}

							// Loop and add the options
							cbj.each(counties, function(i, county) {
								countyDropdown.append('<option value="'+county.id+'">'+county.county_name+'</option>');
							});

							// Re-sync Tom Select with the new options, then dispatch change to drive the next cascade
							refreshDropdown(countyDropdown);
							countyDropdown.trigger('change');

						});
				});

			});

			// CUSTOMER FORM: If a county dropdown changes, it updates the connected city dropdown
			cbj(document).on('change', '.view-customerform select.updates-cities, .commerce2-partner-view select.updates-cities', function() {

				// The form the selects are in - the shop's customer form or one of the storefront's
				// address forms; the city's text field is found within it.
				const form = cbj(this).closest('.view-customerform, .commerce2-partner-view');

				// In case the change was triggered by the browser's address auto-fill, update the enhanced dropdown
				refreshIfFilledOutside(cbj(this));

				// Get the selected ID
				let countyId = parseInt(cbj(this).val());

				// Get the ID of the state dropdown
				let citySelectId = cbj(this).data('city-select-id');

				// Get the city dropdown
				let cityDropdown = cbj('#' + citySelectId);

				if (cityDropdown.length === 0) {
					return;
				}

				if (countyId === 0) {
					// Unselect a possible value in the city dropdown
					cityDropdown.val('0');
					refreshDropdown(cityDropdown);
					cityDropdown.trigger('change');
					// Mark it as not used
					cityDropdown.closest('.customer-field').addClass('uses-textfield-instead');
					// Get the CSS class part for the city text field
					let textField = citySelectId.replace(/_id$/, '');
					// Remove the unused mark - this should make the city text field input appear
					form.find('.customer-field-'+textField).removeClass('uses-dropdown-instead');
					return;
				}

				cbrequire(['configbox/server'], function(configbox) {

					configbox.makeRequest('customerform', 'getCities', {county_id: countyId})

						.done(function (cities) {

							// Remove any existing options and un-disable it
							resetOptions(cityDropdown);
							cityDropdown.prop('disabled', false);

							// If there are no cities for that county, remove any existing city options and show the city textfield
							if (cities.length === 0) {
								// Unselect a possible value in the city dropdown
								cityDropdown.val('0');
								refreshDropdown(cityDropdown);
								cityDropdown.trigger('change');
								// Mark it as not used
								cityDropdown.closest('.customer-field').addClass('uses-textfield-instead');
								// Get the CSS class part for the city text field
								let textField = citySelectId.replace(/_id$/, '');
								// Remove the unused mark - this should make the city text field input appear
								form.find('.customer-field-' + textField).removeClass('uses-dropdown-instead');
								return;
							}

							// Hide the city textfield (just in case it's currently shown)
							cityDropdown.closest('.customer-field').removeClass('has-no-data uses-textfield-instead');

							// Get the CSS class part for the city text field..
							let cityFieldName = citySelectId.replace(/_id$/, '');
							// .. empty the value in city text field
							form.find('.customer-field-' + cityFieldName + ' input[type="text"]').val('');
							// ..and hide the text field block
							form.find('.customer-field-' + cityFieldName).addClass('uses-dropdown-instead');

							// Loop and add the options
							cbj.each(cities, function(i, city) {
								cityDropdown.append('<option value="'+city.id+'">'+city.city_name+'</option>');
							});

							// Re-sync Tom Select with the new options, then dispatch change
							refreshDropdown(cityDropdown);
							cityDropdown.trigger('change');

						});

				});

			});

		},

		getCustomerFormData: function() {

			let customerData = {};

			// Loop through all inputs and collect customer data
			cbj('.kenedo-view.view-customerform :input').each(function(i, item) {

				let name = cbj(item).attr('name');
				let val;

				if (!cbj(item).attr('name')) {
					return;
				}
				else if (cbj(item).is('input[type=radio]')) {
					if (cbj(item).prop('checked') === true) {
						val = cbj(item).val();
					}
				}
				else if (cbj(item).is('input[type=checkbox]')) {
					val = (cbj(item).prop('checked') === true) ? '1' : '0';
				}
				else {
					val = cbj(item).val();
				}

				if (name && val !== undefined) {
					customerData[name] = val;
				}

			});

			// If shipping is same as billing, replace any shipping values with their billing counterparts
			if (customerData.shipping_same_as_billing === '1') {
				cbj.each(customerData, function(fieldName, value) {
					if (fieldName.indexOf('billing_') === 0) {
						let pendant = fieldName.replace(/^billing_/, 'shipping_');

						if (typeof(customerData[pendant]) !== 'undefined') {
							customerData[pendant] = value;
						}
					}
				});
			}

			return customerData;

		},

		/**
		 * Shows validation issues in customer form, Bootstrap-style: the field's control gets
		 * .is-invalid and the message lands in the field's .invalid-feedback element.
		 * @param {(Array|JsonResponses.storeCustomerResponseData.validationIssues)} issues
		 * @see ConfigboxViewCustomerform
		 */
		displayValidationIssues : function(issues) {

			// Start from a clean slate
			module.removeValidationIssues();

			// Flag the fields with issues, write the issue message. The envelope's problem details
			// name the field `field`; the model's own issue arrays say `fieldName` - accept both, so
			// customization code passing the model shape keeps working.
			for (let i in issues) {
				if (issues.hasOwnProperty(i)) {
					const field = cbj('.customer-field-' + (issues[i].field || issues[i].fieldName));
					field.addClass('invalid');
					field.find('.form-control, select').addClass('is-invalid');
					field.find('.invalid-feedback').text(issues[i].message);
				}
			}

		},

		/**
		 * Removes any shown validation issues
		 */
		removeValidationIssues : function() {
			const scope = cbj('.view-customerform');
			scope.find('.customer-field').removeClass('invalid');
			scope.find('.is-invalid').removeClass('is-invalid');
			scope.find('.invalid-feedback').text('');
		}

	};

	return module;

});