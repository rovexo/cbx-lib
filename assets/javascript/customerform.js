/* global define, cbrequire */

/**
 * @module configbox/customerform
 *
 * The customer form (views/customerform) in the classic checkout, the quotation request, Save cart, the account
 * page and the back office, and the country, state, county and city selects of the storefront's other address forms.
 *
 * A page that sends the form does three things: validate() - the fields the store asks for are there and the e-mail
 * addresses look right, without a request; getCustomerFormData() for what to send; displayValidationIssues() with
 * what the server refuses. Both checks say it the same way (configbox/fielderrors): the message in the line under
 * the field, the focus in the first such field.
 */
define(['cbj', 'bootstrap', 'configbox/tomselect', 'configbox/fielderrors'], function(cbj, bootstrap, tomselect, fieldErrors) {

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

		// Opened while its entries were still on their way: putting them in closes it, so it is opened again, with
		// what the customer has typed so far
		const isOpen = el.tomselect.isOpen && !el.disabled;
		const typed = el.tomselect.control_input.value;

		el.tomselect.clearOptions();
		el.tomselect.sync();

		if (isOpen) {
			el.tomselect.focus();
			el.tomselect.open();
			el.tomselect.setTextboxValue(typed);
			el.tomselect.refreshOptions();
		}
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
	 * Fetches the entries of a cascade select (the states of a country, the counties of a state, the cities of a
	 * county). Its field shows a spinner meanwhile. A request that gets lost is sent again, twice.
	 *
	 * @param {HTMLSelectElement} select
	 * @param {HTMLSelectElement} source The select of the level above
	 * @param {string} task getStates, getCounties or getCities
	 * @param {Object} params
	 * @returns {Promise<?Object[]>} NULL when a later choice asked for other entries in the meantime - then the later
	 *          answer is the one that counts - or when it failed for good: then the field is there, empty, and a click
	 *          on it tries again. (Kept hidden, as it is for a country without states, nobody could choose a state.)
	 */
	async function fetchChoices(select, source, task, params) {

		const field = select.closest('.customer-field');
		const request = String(Number(select.dataset.request ?? 0) + 1);
		select.dataset.request = request;

		field?.classList.add('is-loading');
		field?.setAttribute('aria-busy', 'true');

		const server = await new Promise((resolve) => { cbrequire(['configbox/server'], resolve); });
		let items = null;

		for (const pause of [0, 500, 2000]) {

			await new Promise((resolve) => { setTimeout(resolve, pause); });

			// Another entry was chosen above in the meantime
			if (select.dataset.request !== request) {
				return null;
			}

			try {
				items = await server.makeRequest('customerform', task, params);
				break;
			}
			catch (e) {
				console.error(`configbox/customerform: ${task} failed`, e);
			}
		}

		if (select.dataset.request !== request) {
			return null;
		}

		if (!items) {
			emptyChoices(cbj(select));
			field?.classList.remove('has-no-data');
			field?.addEventListener('click', () => {
				// Captured: a disabled Tom Select keeps the click. Unless a choice above has asked again already.
				if (select.disabled) {
					cbj(source).trigger('change');
				}
			}, {once: true, capture: true});
			return null;
		}

		field?.classList.remove('is-loading');
		field?.removeAttribute('aria-busy');

		return items;
	}

	/**
	 * Puts fetched entries into a cascade select, under its "please choose", and lets the next level follow.
	 *
	 * @param {jQuery} jqSelect
	 * @param {Object[]} items
	 * @param {string} textKey
	 */
	function fillChoices(jqSelect, items, textKey) {
		resetOptions(jqSelect);
		jqSelect.prop('disabled', false);
		items.forEach((item) => {
			jqSelect.get(0).add(new Option(item[textKey], item.id));
		});
		refreshDropdown(jqSelect);
		jqSelect.trigger('change');
	}

	/**
	 * The level above is not chosen: nothing to choose here.
	 *
	 * @param {jQuery} jqSelect
	 */
	function emptyChoices(jqSelect) {
		const select = jqSelect.get(0);
		// An answer still under way is for a choice that is gone
		select.dataset.request = String(Number(select.dataset.request ?? 0) + 1);
		const field = select.closest('.customer-field');
		field?.classList.remove('is-loading');
		field?.removeAttribute('aria-busy');
		select.replaceChildren(new Option(select.dataset.placeholderWithoutParent ?? '', '0', true, true));
		select.disabled = true;
		refreshDropdown(jqSelect);
		jqSelect.trigger('change');
	}

	/**
	 * Marks a field wrong with its message, or takes the mark off. Besides what configbox/fielderrors does, the
	 * classes this form has always had: .invalid on the field, .is-invalid on the control (Bootstrap, the back office).
	 *
	 * @param {HTMLElement} control
	 * @param {string} message '' for a field that is fine
	 */
	function setMark(control, message) {

		fieldErrors.setMark(control, message);

		const field = control.closest('.customer-field');
		field?.classList.toggle('invalid', message !== '');
		control.classList.toggle('is-invalid', message !== '');

		// A customized template may have the message's element without the id
		if (!document.getElementById(`${control.id}_error`)) {
			field?.querySelector('.invalid-feedback')?.replaceChildren(message);
		}
	}

	/**
	 * @param {HTMLElement} field a .customer-field
	 * @returns {HTMLElement|null} The input, select or textarea the customer uses, the one its message line is named after
	 */
	function getControl(field) {
		const id = field.querySelector('.invalid-feedback[id$="_error"]')?.id.replace(/_error$/, '');
		// A yes/no choice has its name's id on the group, not on a control
		return (id && field.querySelector(`:is(input, select, textarea)#${CSS.escape(id)}`)) || getNamedControl(field);
	}

	/**
	 * @param {HTMLElement} field a .customer-field
	 * @returns {HTMLElement|null} The control that holds the field's value under its name. The same one for a plain field.
	 */
	function getNamedControl(field) {
		return Array.from(field.querySelectorAll('input, select, textarea')).find((element) => element.name) ?? null;
	}

	/**
	 * @param {HTMLElement} field a .customer-field
	 * @returns {boolean} Whether the customer can answer it: asked for by the store, not a level without entries, not
	 *          in the delivery address while that is the same as billing. Language and time zone count while they are
	 *          folded: their Change opens them.
	 */
	function isInUse(field) {
		if (field.matches('.unused-field, .has-no-data')) {
			return false;
		}
		return field.closest('.cb-customer-prefs') !== null || field.getClientRects().length > 0;
	}

	/**
	 * @exports configbox/customerform
	 */
	let module = {

		initCustomerFormEach: function() {

			cbj('.view-customerform .cb-popover').each(function() {
				new bootstrap.Popover(this, {});
			});

			// Enhance the form's selects with Tom Select (BS5 theme). Idempotent: Tom Select stores its instance on
			// element.tomselect, so already-enhanced selects (initCustomerFormEach re-runs on XHR re-injection, and the
			// admin's own initChosenDropdowns may also target .chosen-dropdown) are skipped.
			// Selects only: Tom Select gives its wrapper the select's classes, so once another module has enhanced
			// one first (the time zone select, configbox/timezone), its wrapper matches the class too - and has no
			// options, which threw and left the form without its Save handler.
			cbj('.view-customerform select.chosen-dropdown').each(function() {
				tomselect.enhance(this, { allowEmptyOption: true });
			});

			cbj('.view-customerform .cb-customer-prefs').each(function() {
				module.describePrefs(this);
			});
		},

		/**
		 * Writes the quiet line that stands for the language and time zone fields ("E-mails in English ·
		 * times in Europe/Vienna"): what the two selects hold now, a field the store does not ask for left out.
		 *
		 * @param {HTMLElement} prefs the .cb-customer-prefs block (views/customerform/tmpl/address_fields.php)
		 */
		describePrefs: function(prefs) {
			const text = prefs.querySelector('.cb-customer-prefs-text');
			const parts = [];
			const add = function(fieldName, pattern) {
				const field = prefs.querySelector(`.customer-field-${fieldName}:not(.unused-field) select`);
				let option = field?.selectedOptions[0] ?? null;
				// A zone the server only guessed is set to the browser's by configbox/timezone, silently and
				// maybe after this ran: name the one it will be
				if (field?.dataset.cbTimezoneGuess === '1') {
					const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
					option = (browserZone && field.querySelector(`option[value="${CSS.escape(browserZone)}"]`)) || option;
				}
				const label = option?.textContent.trim() ?? '';
				// "Automatic" is nothing to tell beside the language
				if (label !== '' && (option.value !== '' || parts.length === 0)) {
					parts.push(pattern.replace('%s', label));
				}
			};
			add('language_tag', text.dataset.textLanguage);
			add('timezone', text.dataset.textTimezone);
			text.textContent = parts.join(' · ');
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

			// Language and time zone: Change opens the two fields under their quiet line
			cbj(document).on('click', '.view-customerform .cb-customer-prefs-change', function() {
				const fields = document.getElementById(this.getAttribute('aria-controls'));
				const opening = this.getAttribute('aria-expanded') !== 'true';
				this.setAttribute('aria-expanded', opening ? 'true' : 'false');
				fields.hidden = !opening;
			});

			cbj(document).on('change', '.view-customerform .cb-customer-prefs select', function() {
				module.describePrefs(this.closest('.cb-customer-prefs'));
			});

			// Same as billing: the delivery address is open while it is not ticked
			cbj(document).on('change', '.view-customerform .trigger-toggle-same-delivery', function() {

				const sections = this.closest('.customer-form-sections');

				// Opened for the first time, the delivery address starts as a copy of the billing address. One that
				// is there already (the form came with it open) is the customer's own.
				if (!this.checked && this.dataset.gotToggled !== '1') {
					module.copyBillingToDelivery(sections);
				}
				this.dataset.gotToggled = '1';

				sections.classList.toggle('show-delivery-fields', !this.checked);
				this.setAttribute('aria-expanded', this.checked ? 'false' : 'true');
			});

			// "Sign in" above the form: the store's sign-in card in a dialog (password, second step, forgotten
			// password), then the form again, with the customer's address
			cbj(document).on('click', '.view-customerform .trigger-customer-sign-in', function() {
				module.signIn(this);
			});

			// A changed field is no longer marked. The browser's auto-fill sets the <select> behind a Tom Select.
			cbj(document).on('input change', '.view-customerform .customer-field :input', function() {
				if (this.getAttribute('aria-invalid') === 'true') {
					setMark(this, '');
				}
				if (this.tagName === 'SELECT') {
					refreshIfFilledOutside(cbj(this));
				}
			});

			// From here on it's all about things that appear in many different views:
			// We put that here instead of in a separate module to avoid another request to speed things up.

			// A country fills its states
			cbj(document).on('change', 'select.updates-states', async function() {

				// In case the change was triggered by the browser's address auto-fill, update the enhanced dropdown
				refreshIfFilledOutside(cbj(this));

				const countryId = parseInt(cbj(this).val()) || 0;
				const stateDropdown = cbj(`#${cbj(this).data('state-select-id')}`);

				if (stateDropdown.length === 0) {
					return;
				}

				if (countryId === 0) {
					emptyChoices(stateDropdown);
					return;
				}

				const states = await fetchChoices(stateDropdown.get(0), this, 'getStates', {country_id: countryId});

				if (states) {
					stateDropdown.closest('.customer-field').toggleClass('has-no-data', states.length === 0);
					fillChoices(stateDropdown, states, 'name');
				}
			});

			// A state fills its counties
			cbj(document).on('change', '.view-customerform select.updates-counties, .commerce2-partner-view select.updates-counties', async function() {

				refreshIfFilledOutside(cbj(this));

				const stateId = parseInt(cbj(this).val()) || 0;
				const countyDropdown = cbj(`#${cbj(this).data('county-select-id')}`);

				if (countyDropdown.length === 0) {
					return;
				}

				if (stateId === 0) {
					emptyChoices(countyDropdown);
					return;
				}

				const counties = await fetchChoices(countyDropdown.get(0), this, 'getCounties', {state_id: stateId});

				if (counties) {
					countyDropdown.closest('.customer-field').toggleClass('has-no-data', counties.length === 0);
					fillChoices(countyDropdown, counties, 'county_name');
				}
			});

			// A county fills its cities. The city is typed unless the county has a list of them.
			cbj(document).on('change', '.view-customerform select.updates-cities, .commerce2-partner-view select.updates-cities', async function() {

				refreshIfFilledOutside(cbj(this));

				const countyId = parseInt(cbj(this).val()) || 0;
				const citySelectId = cbj(this).data('city-select-id');
				const cityDropdown = cbj(`#${citySelectId}`);

				if (cityDropdown.length === 0) {
					return;
				}

				let cities = [];

				if (countyId !== 0) {
					cities = await fetchChoices(cityDropdown.get(0), this, 'getCities', {county_id: countyId});
					if (!cities) {
						return;
					}
				}

				// The form the selects are in - this one or another of the storefront's address forms. The text
				// field's name is the select's without _id.
				const textField = cbj(this).closest('.view-customerform, .commerce2-partner-view').find(`.customer-field-${citySelectId.replace(/_id$/, '')}`);
				const hasList = cities.length > 0;

				cityDropdown.closest('.customer-field').toggleClass('uses-textfield-instead', !hasList).removeClass('has-no-data');
				textField.toggleClass('uses-dropdown-instead', hasList);

				if (hasList) {
					textField.find('input').val('');
					fillChoices(cityDropdown, cities, 'city_name');
				}
				else {
					emptyChoices(cityDropdown);
				}
			});

		},

		/**
		 * Signs a returning customer in without leaving the page, then loads the form again with their address.
		 *
		 * @param {HTMLButtonElement} button
		 * @returns {Promise<void>}
		 */
		signIn: async function(button) {

			if (button.classList.contains('is-busy')) {
				return;
			}

			button.classList.add('is-busy');
			button.setAttribute('aria-busy', 'true');

			try {
				const loginModal = await new Promise((resolve) => { cbrequire(['configbox/loginModal'], resolve); });
				if (await loginModal.ensureLoggedIn()) {
					const view = button.closest('.view-customerform');
					view.outerHTML = await cbj.get(view.dataset.viewUrl);
					cbj(document).trigger('cbViewInjected');
				}
			}
			finally {
				button.classList.remove('is-busy');
				button.removeAttribute('aria-busy');
			}
		},

		/**
		 * Copies the billing address to the delivery fields the store asks for.
		 *
		 * A select can hold other entries than its counterpart (state, county and city follow their country, state and
		 * county), so the entries come along with the choice, and so does what the field says about itself ("no
		 * states"). That gives the billing address exactly, without asking the server for the same lists again.
		 *
		 * @param {HTMLElement} sections .customer-form-sections
		 */
		copyBillingToDelivery: function(sections) {

			const stateClasses = ['has-no-data', 'uses-dropdown-instead', 'uses-textfield-instead'];

			sections.querySelectorAll('.customer-form-section-delivery .customer-field:not(.unused-field)').forEach((field) => {

				const delivery = getNamedControl(field);
				const billing = delivery ? sections.querySelector(`[name="${delivery.name.replace(/^shipping_/, 'billing_')}"]`) : null;

				if (!billing) {
					return;
				}

				if (delivery.tagName === 'SELECT') {
					delivery.innerHTML = billing.innerHTML;
					delivery.disabled = billing.disabled;
				}

				delivery.value = billing.value;
				setMark(getControl(field), '');

				if (delivery.tagName === 'SELECT') {
					refreshDropdown(cbj(delivery));
				}

				const billingField = billing.closest('.customer-field');
				stateClasses.forEach((name) => {
					field.classList.toggle(name, billingField.classList.contains(name));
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
		 * Checks the fields the customer sees before anything is sent: filled in where the store asks for them, e-mail
		 * addresses of the right form. Everything else - and these again - is the server's to check.
		 *
		 * @returns {boolean} false when something is missing or wrong: then it says so under each such field, and the
		 *          first one has the focus
		 */
		validate: function() {

			module.removeValidationIssues();

			let isValid = true;

			document.querySelectorAll('.view-customerform .customer-field').forEach((field) => {

				const control = getControl(field);

				if (!control || !isInUse(field)) {
					return;
				}

				// Only "please choose" in the list: the level above is asked for, not this one
				if (control.tagName === 'SELECT' && control.options.length < 2) {
					return;
				}

				const message = fieldErrors.getProblem(control);

				if (message !== '') {
					setMark(control, message);
					isValid = false;
				}
			});

			if (!isValid) {
				module.showFirstIssue();
			}

			return isValid;
		},

		/**
		 * Says what the server refused, under the fields it is about, and puts the focus into the first of them. What
		 * is about no field on the page stands under the form.
		 *
		 * @param {(Array|JsonResponses.storeCustomerResponseData.validationIssues)} issues The envelope's problem
		 *        details name the field `field`, the model's own issues `fieldName`: both are fine
		 * @see ConfigboxViewCustomerform
		 */
		displayValidationIssues: function(issues) {

			module.removeValidationIssues();

			const others = [];

			Object.values(issues ?? {}).forEach((issue) => {

				const name = issue.field || issue.fieldName || '';

				// The city is a list or a text field: the message belongs to the one that shows
				const field = [name, name.replace(/_city_id$/, '_city'), name.replace(/_city$/, '_city_id')]
					.map((candidate) => document.querySelector(`.view-customerform .customer-field-${CSS.escape(candidate)}`))
					.find((candidate) => candidate && isInUse(candidate));

				const control = field ? getControl(field) : null;

				if (control) {
					setMark(control, issue.message);
				}
				else if (!others.includes(issue.message)) {
					others.push(issue.message);
				}
			});

			document.querySelector('.view-customerform .customer-form-message')?.replaceChildren(others.join(' '));

			module.showFirstIssue();
		},

		/**
		 * Puts the focus into the first field that is marked. Language and time zone are opened when the problem is
		 * theirs.
		 */
		showFirstIssue: function() {

			document.querySelectorAll('.view-customerform .cb-customer-prefs:has(.customer-field.is-invalid)').forEach((prefs) => {
				prefs.querySelector('.cb-customer-prefs-fields').hidden = false;
				prefs.querySelector('.cb-customer-prefs-change').setAttribute('aria-expanded', 'true');
			});

			const form = document.querySelector('.view-customerform');

			if (form) {
				fieldErrors.focusFirstInvalid(form);
			}
		},

		/**
		 * Takes every mark and message off.
		 */
		removeValidationIssues: function() {

			document.querySelectorAll('.view-customerform .customer-field').forEach((field) => {
				const control = getControl(field);
				if (control) {
					setMark(control, '');
				}
			});

			document.querySelector('.view-customerform .customer-form-message')?.replaceChildren();
		}

	};

	return module;

});
