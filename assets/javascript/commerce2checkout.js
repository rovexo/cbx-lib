/* global define */

/**
 * @module configbox/commerce2checkout
 *
 * The Commerce checkout (views/commerce2checkout). The server (commerce2checkout::placeOrder) checks everything
 * again, so this is progressive enhancement - the form posts as it is without JavaScript. It handles:
 *
 * - One page: the four sections are all open, one button at the end. It says "Place order", or "Pay" and the total
 *   for a method that pays online (data-pays-online; the order exists once the payment went through) - it follows
 *   the method chosen and the summary's total.
 * - The checks run on that button: a field that is missing or wrong says so under itself ("Enter the street and
 *   house number.", its data-message-missing / -invalid) and is marked aria-invalid. The error summary at the top
 *   (part 'errorsummary', configbox/fielderrors showSummary()) lists each problem as a link to its field and takes the
 *   focus; a template without it gives the focus to the first such field. Each message has its line kept, so the
 *   sections keep their size when it appears.
 * - Saved addresses, "same as shipping", the state or province of a new address (a list per country, only for
 *   a country that has states), the review lines and the trust line that follows the payment method.
 * - A new address and the saved ones exclude each other: opening "Add a new address" takes the saved choice
 *   away, choosing a saved address closes it. The group's hidden *_address_new tells the server which one the
 *   order gets (commerce2checkout::getAddressChoice()).
 * - The order summary follows the addresses: the VAT of the order depends on where it goes and who buys
 *   (ConfigboxTaxTreatment - a delivery outside the EU is VAT-free), so when the buyer picks another address,
 *   or gives a new one its country, state or postal code, the summary is asked for again (commerce2checkout::summary, the form's data-summary-url) and put in place,
 *   dimmed meanwhile. No amount is calculated here.
 * - Consumer or business: the summary's answer says whether the buyer counts as a consumer for the billing address
 *   (a company name or a VAT ID makes a business - ConfigboxWithdrawal::isConsumerOrder()); elements marked
 *   [data-cb-consumer-only] (the withdrawal policy's link, the made-to-spec notice, the consumer's acceptance wording)
 *   show for consumers only, [data-cb-business-only] for businesses only. A store's template can mark its own.
 * - "I'm buying as" (configbox/buyertype, part 'buyertype' at the start of section 1): a new choice, or a VAT ID
 *   given with "a company", asks for the summary again - a private person sees prices with VAT also in a net-price
 *   customer group, the reserved line under the total ([data-cb-price-note]) says why, and the VAT ID's notice is put
 *   in place. Nothing chosen is a problem "Place order" lists like a missing field.
 * - Placing the order: the button turns busy ("Placing your order…", "Opening the payment…") and stays so until the
 *   next page opens.
 *
 * Hooks a store's script or template can rely on: .commerce2-section[data-section="shipping|billing|payment|review"],
 * .commerce2-payment-method input[data-pays-online], .commerce2-on-account[data-review-payment] (an order on account:
 * no method to choose), .commerce2-place-order with data-label-place / data-label-pay and the line
 * .commerce2-place-order-total (from the summary's data-you-pay)
 * (%s = the total) / data-busy-place / data-busy-pay, the hidden [data-cb-order-button] (kept in step with the
 * button's words), [data-review], and data-checkout-ready on the view once the
 * handlers are bound. No events of its own.
 */
define(['configbox/server', 'configbox/tomselect', 'configbox/fielderrors', 'configbox/guestdetails', 'configbox/buyertype'], function(server, tomselect, fieldErrors, guestDetails, buyerType) {

	"use strict";

	const module = {

		/** Counts summary requests, so the answer to an older one never replaces a newer one's. */
		summaryRequests: 0,

		initCheckoutPage: function() {

			const view = document.querySelector('.commerce2-checkout-view');
			const form = view?.querySelector('form.commerce2-checkout-grid');
			if (!form) {
				return;
			}

			// Long lists are searchable (more than ten entries: Tom Select, configbox/tomselect)
			form.querySelectorAll('.commerce2-country-select').forEach((select) => tomselect.enhance(select));

			form.addEventListener('change', function(event) {

				const target = event.target;

				if (target.matches('.commerce2-address-cards input[type="radio"]')) {
					// A saved address chosen: the group's new address is not the one any more
					const details = module.getNewAddressBlock(target);
					if (details?.open) {
						details.open = false;
					}
					module.showMissingFields(form);
					module.populateReview(form);
					module.refreshSummary(view);
				}
				else if (target.id === 'same_as_billing') {
					form.querySelector('.commerce2-billing-fields').hidden = target.checked;
					module.populateReview(form);
					module.refreshSummary(view);
				}
				else if (target.matches('.commerce2-payment-method input[type="radio"]')) {
					form.querySelector('.commerce2-payment-message').textContent = '';
					form.querySelectorAll('.commerce2-payment-method input[type="radio"]').forEach((radio) => fieldErrors.dropFromSummary(radio));
					module.populateReview(form);
					module.updateButton(view);
				}
				else if (target.matches('.commerce2-country-select')) {
					module.fillSubdivisions(form, target);
					module.refreshSummary(view);
				}
				else if (target.matches('.commerce2-newaddress [name$="_subdivision_code"]')) {
					module.fillCounties(form, target);
					module.refreshSummary(view);
				}
				else if (target.matches('.commerce2-newaddress [name$="_postal_code"], .commerce2-newaddress [name$="_county_id"], .commerce2-newaddress [name$="_organization"]')) {
					module.refreshSummary(view);
				}
				// A city can have a tax rate of its own, in a store that has counties
				else if (form.dataset.counties && target.matches('.commerce2-newaddress [name$="_city"]')) {
					module.refreshSummary(view);
				}

				fieldErrors.clearMark(target);
			});

			form.addEventListener('input', function(event) {
				fieldErrors.clearMark(event.target);
				// The review follows a new address as it is typed (all sections are open, nothing waits for a Continue)
				if (event.target.closest('.commerce2-newaddress')) {
					module.populateReview(form);
				}
			});

			// "Add a new address" opened or closed (toggle does not bubble, hence the capture)
			form.addEventListener('toggle', function(event) {
				if (event.target.matches?.('details.commerce2-newaddress')) {
					module.useNewAddress(form, event.target, event.target.open);
					module.showMissingFields(form);
					module.populateReview(form);
					module.refreshSummary(view);
				}
			}, true);

			// "I'm buying as": prices, tax and texts follow the choice; a VAT ID is checked once the field is left
			form.addEventListener('cbBuyerTypeChanged', function(event) {
				if (event.detail?.vatId !== undefined) {
					buyerType.showVatChecking(form);
				}
				module.refreshSummary(view);
			});

			// On a phone the summary is folded into "Show order summary" with the total
			view.querySelector('.commerce2-summary-toggle')?.addEventListener('click', function() {
				const rail = view.querySelector('.commerce2-summary-rail');
				const open = !rail.classList.contains('is-open');
				rail.classList.toggle('is-open', open);
				this.setAttribute('aria-expanded', open ? 'true' : 'false');
			});

			// Place the order or pay: every section checked first; then busy until the next page opens. The
			// controller freezes a fresh order per submit, so a second press would create a second one.
			form.addEventListener('submit', function(event) {

				// A form of the page that is not this one (the sign-in of "Your details" has forms of its own)
				if (event.target !== form) {
					return;
				}

				const button = form.querySelector('.commerce2-place-order');

				if (button.classList.contains('is-busy')) {
					event.preventDefault();
					return;
				}

				let firstInvalid = null;
				form.querySelectorAll('.commerce2-section').forEach(function(section) {
					if (!module.validateSection(form, section) && !firstInvalid) {
						firstInvalid = section;
					}
				});

				if (firstInvalid) {
					event.preventDefault();
					// The summary at the top lists every problem and takes the focus; without it (a template
					// that leaves the part out) the first problem does
					if (!module.showErrorSummary(form)) {
						module.focusFirstInvalid(firstInvalid);
					}
					return;
				}

				fieldErrors.hideSummary(form.querySelector('[data-cb-error-summary]'));

				button.classList.add('is-busy');
				button.setAttribute('aria-busy', 'true');

				// A visitor's address may have an account already: said at the field, nothing is sent
				if (guestDetails.getBlock(form)) {
					event.preventDefault();
					module.sendAsGuest(form, button);
				}
			});

			// Back from the browser's cache after the order page: the button is no longer busy
			window.addEventListener('pageshow', function() {
				const button = form.querySelector('.commerce2-place-order');
				button.classList.remove('is-busy');
				button.removeAttribute('aria-busy');
			});

			// A new address starts in the store's country (the template preselects it): its states, where it has any
			// (only a select that has a state list beside it: aria-controls names it)
			form.querySelectorAll('.commerce2-country-select').forEach((select) => {
				if (select.value !== '' && document.getElementById(select.getAttribute('aria-controls') ?? '')) {
					module.fillSubdivisions(form, select);
				}
			});

			guestDetails.init(view, form);
			const restored = guestDetails.restore(form, (field) => {
				if (field.matches('.commerce2-country-select')) {
					module.fillSubdivisions(form, field);
				}
				else {
					module.fillCounties(form, field);
				}
			});
			if (restored) {
				form.querySelector('.commerce2-billing-fields').hidden = form.querySelector('#same_as_billing')?.checked ?? true;
			}

			// After the kept entries: a visitor sent back has their choice again
			buyerType.initBlocks(form);

			module.showMissingFields(form);
			module.populateReview(form);
			module.updateButton(view);
			if (restored) {
				// A new address typed before the sign-in stays the choice, also beside saved ones
				form.querySelectorAll('details.commerce2-newaddress').forEach((details) => {
					details.open = details.querySelector('[name$="_line1"]').value !== '' && (details.dataset.addressGroup === 'shipping' || !form.querySelector('#same_as_billing').checked);
				});
				module.refreshSummary(view).then(() => guestDetails.sayPricesChanged(view, form));
			}

			// The handlers are bound: what a script or a test waits for before choosing anything
			view.setAttribute('data-checkout-ready', '1');
		},

		/**
		 * @param {HTMLFormElement} form
		 * @param {HTMLElement} button busy already; stays so when the form is sent
		 * @returns {Promise<void>}
		 */
		sendAsGuest: async function(form, button) {

			if (await guestDetails.check(form)) {
				form.submit();
				return;
			}

			button.classList.remove('is-busy');
			button.removeAttribute('aria-busy');
			if (!module.showErrorSummary(form)) {
				fieldErrors.focusFirstInvalid(form);
			}
		},

		/**
		 * The error summary at the top of the checkout (part 'errorsummary'): every field marked wrong, and the
		 * payment method when none is chosen (its message line's words, a link to the first method).
		 *
		 * @param {HTMLFormElement} form
		 * @returns {boolean} Whether the summary shows and has the focus
		 */
		showErrorSummary: function(form) {
			const summary = form.querySelector('[data-cb-error-summary]');
			if (!summary) {
				return false;
			}
			const extra = [];
			const paymentMessage = form.querySelector('.commerce2-payment-message')?.textContent.trim() ?? '';
			if (paymentMessage !== '') {
				extra.push({ target: form.querySelector('.commerce2-payment-method input[type="radio"]'), message: paymentMessage });
			}
			return fieldErrors.showSummary(summary, form, extra);
		},

		/**
		 * @param {Element} field a form control
		 * @returns {boolean} Whether the customer can see and use it: not in a closed "add a new address", not
		 *          in the billing fields while "same as shipping" is ticked, not an unused state list.
		 */
		isInUse: function(field) {
			const box = field.closest('.commerce2-field');
			if (field.disabled || box?.classList.contains('is-unused')) {
				return false;
			}
			if (field.closest('[hidden]')) {
				return false;
			}
			const details = field.closest('details');
			return !details || details.open;
		},

		/**
		 * Checks one section's fields - those in use and marked data-required, an e-mail field for its form too.
		 * A field that is missing or wrong is marked (aria-invalid) and says so under itself (its
		 * data-message-missing / data-message-invalid); the payment section says it in its message line. An
		 * open new address is the group's choice, so its fields are asked for.
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLElement} section
		 * @returns {boolean} true when the section is complete
		 */
		validateSection: function(form, section) {

			let complete = true;

			section.querySelectorAll('input[data-required], select[data-required], textarea[data-required]').forEach(function(field) {

				if (field.type === 'radio') {
					return;
				}

				if (!module.isInUse(field)) {
					fieldErrors.setMark(field, '');
					return;
				}

				const message = fieldErrors.getProblem(field);
				fieldErrors.setMark(field, message);
				complete = complete && message === '';
			});

			// "I'm buying as": one of the two options (configbox/buyertype)
			complete = buyerType.validate(section) && complete;

			// Payment: one method has to be chosen. A store that offers none takes no order (placeOrder refuses
			// it): the section stays open with its notice
			const methods = section.querySelector('.commerce2-payment-methods');
			const paymentMissing = methods !== null && !methods.querySelector('input:checked');
			const noMethods = section.querySelector('.commerce2-no-payment') !== null;

			const message = section.querySelector('.commerce2-payment-message');
			if (message) {
				message.textContent = paymentMissing ? form.dataset.textPayment : '';
			}

			return complete && !paymentMissing && !noMethods;
		},

		/**
		 * Puts the focus into the first field of a section that is marked wrong, or on the notice that the store
		 * offers no payment method.
		 *
		 * The first missing payment method takes the focus on its first radio.
		 *
		 * @param {HTMLElement} section
		 * @returns {boolean} Whether something took the focus
		 */
		focusFirstInvalid: function(section) {
			if (fieldErrors.focusFirstInvalid(section)) {
				return true;
			}
			const target = section.querySelector('.commerce2-no-payment') ?? section.querySelector('.commerce2-payment-method input');
			target?.focus();
			return target !== null;
		},

		/**
		 * The button's words follow the method chosen: "Place order", or "Pay" and the summary's total for a method
		 * that pays online; the busy words likewise.
		 *
		 * @param {HTMLElement} view the checkout view
		 */
		updateButton: function(view) {
			const button = view.querySelector('.commerce2-place-order');
			if (!button) {
				return;
			}
			const paysOnline = view.querySelector('.commerce2-payment-method input:checked')?.dataset.paysOnline === '1';
			const total = view.querySelector('.commerce2-summary-toggle-total')?.textContent.trim() ?? '';
			const idle = button.querySelector('.cb-btn-label-idle');
			const busy = button.querySelector('.cb-btn-label-busy');
			idle.textContent = paysOnline ? button.dataset.labelPay.replace('%s', total) : button.dataset.labelPlace;
			// The words as clicked go along with the order, for the record of what the customer accepted
			const sent = view.querySelector('[data-cb-order-button]');
			if (sent) {
				sent.value = idle.textContent;
			}
			busy?.setAttribute('data-label', paysOnline ? button.dataset.busyPay : button.dataset.busyPlace);
			// "You pay € … incl. VAT" beside the button, from the summary; not where the words name the amount
			const youPay = view.querySelector('.commerce2-place-order-total');
			if (youPay) {
				const text = view.querySelector('.commerce2-summary-figures')?.dataset.youPay ?? '';
				youPay.textContent = text;
				youPay.hidden = paysOnline || text === '';
			}
		},

		/**
		 * @param {Element} element an element of a group's addresses (a saved address's radio, the new address)
		 * @returns {HTMLDetailsElement|null} The group's "Add a new address" next to its saved addresses
		 */
		getNewAddressBlock: function(element) {
			const group = element.closest('[data-address-group]')?.dataset.addressGroup;
			return group ? element.form.querySelector(`details.commerce2-newaddress[data-address-group="${group}"]`) : null;
		},

		/**
		 * Makes a group's new address its choice, or gives the choice back to the saved addresses: the group's
		 * *_address_new follows, an opened new address takes the saved choice away, and a closed one with no
		 * saved address chosen gives the choice to the first saved one.
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLDetailsElement} details
		 * @param {boolean} useNew
		 */
		useNewAddress: function(form, details, useNew) {
			const group = details.dataset.addressGroup;
			form.querySelector(`input[name="${group}_address_new"]`).value = useNew ? '1' : '0';

			const radios = form.querySelectorAll(`.commerce2-address-cards[data-address-group="${group}"] input[type="radio"]`);
			if (useNew) {
				radios.forEach((radio) => { radio.checked = false; });
			}
			else if (radios.length && !Array.from(radios).some((radio) => radio.checked)) {
				radios[0].checked = true;
			}
		},

		/**
		 * Shows the fields a chosen saved address lacks (the store's own required ones, part 'addressmissing') and hides
		 * those of the others. An address that is delivered to and billed is asked once, under the delivery.
		 *
		 * @param {HTMLFormElement} form
		 */
		showMissingFields: function(form) {

			const chosen = (group) => form.querySelector(`input[name="${group}_address_id"]:checked`)?.value ?? '';
			const shippingId = chosen('shipping');
			const billingId = chosen('billing');

			form.querySelectorAll('[data-address-missing]').forEach(function(block) {
				const id = block.dataset.addressMissing;
				const isBilling = block.closest('.commerce2-section').dataset.section === 'billing';
				block.hidden = isBilling ? (id !== billingId || id === shippingId) : id !== shippingId;
			});
		},

		/**
		 * @param {HTMLFormElement} form
		 * @param {string} group 'shipping' or 'billing'
		 * @returns {boolean} Whether the group's choice is its new address
		 */
		usesNewAddress: function(form, group) {
			return form.querySelector(`input[name="${group}_address_new"]`)?.value === '1';
		},

		/**
		 * The state or province list of a new address follows its country: a list where the store knows the
		 * country's states (the form's data-subdivisions, ISO 3166-2 codes), nothing where it does not. The
		 * field's place is kept either way, so the form does not move.
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLSelectElement} countrySelect
		 */
		fillSubdivisions: function(form, countrySelect) {

			const lists = JSON.parse(form.dataset.subdivisions || '{}');
			const states = lists[countrySelect.value] ?? [];
			const select = document.getElementById(countrySelect.getAttribute('aria-controls'));
			const box = select.closest('.commerce2-field');
			const placeholder = select.options[0].cloneNode(true);

			select.tomselect?.destroy();
			select.replaceChildren(placeholder);
			states.forEach(function(state) {
				select.add(new Option(state[1], state[0]));
			});
			// The state geolocation knows (data-start-value) is chosen once, with the country it belongs to
			const start = select.dataset.startValue;
			select.value = states.some((state) => state[0] === start) ? start : '';
			delete select.dataset.startValue;

			const used = states.length > 0;
			select.disabled = !used;
			box.classList.toggle('is-unused', !used);
			box.inert = !used;

			if (used) {
				tomselect.enhance(select);
			}

			module.fillCounties(form, select);
		},

		/**
		 * The county list of a new address follows its state: there where the store keeps counties for it (the form's
		 * data-counties, by the state's code), hidden otherwise. A store without counties has no such field.
		 *
		 * @param {HTMLFormElement} form
		 * @param {HTMLSelectElement} stateSelect
		 */
		fillCounties: function(form, stateSelect) {

			const select = document.getElementById(stateSelect.id.replace(/_subdivision_code$/, '_county_id'));
			if (!select || select === stateSelect) {
				return;
			}

			const counties = JSON.parse(form.dataset.counties || '{}')[stateSelect.value] ?? [];
			const placeholder = select.options[0].cloneNode(true);

			select.tomselect?.destroy();
			select.replaceChildren(placeholder);
			counties.forEach(([id, name]) => select.add(new Option(name, id)));
			select.value = '';

			const used = counties.length > 0;
			select.disabled = !used;
			select.closest('.commerce2-county-row').hidden = !used;

			if (used) {
				tomselect.enhance(select);
			}
		},

		/**
		 * Ask the server for the order summary priced for the addresses now chosen, and put it in place.
		 * The summary is marked busy meanwhile; if the request fails, the page keeps what it shows and the
		 * order is still priced by the server when it is placed.
		 *
		 * @param {HTMLElement} view the checkout view
		 * @returns {Promise<void>}
		 */
		refreshSummary: async function(view) {

			const form = view.querySelector('form.commerce2-checkout-grid');
			const figures = view.querySelector('.commerce2-summary-figures');
			if (!form?.dataset.summaryUrl || !figures) {
				return;
			}

			const checkedValue = (name) => form.querySelector(`input[name="${name}"]:checked`)?.value ?? '';
			const params = {
				output_mode: 'view_only',
				shipping_address_id: checkedValue('shipping_address_id'),
				billing_address_id: checkedValue('billing_address_id'),
				same_as_billing: form.querySelector('#same_as_billing')?.checked ? '1' : '0',
				...buyerType.getParams(form),
			};
			// A new address is priced as it stands (its country, state and postal code decide the tax)
			[['shipping', 'ship'], ['billing', 'bill']].forEach(function([group, prefix]) {
				if (!module.usesNewAddress(form, group)) {
					return;
				}
				params[`${group}_address_new`] = '1';
				form.querySelectorAll(`.commerce2-newaddress[data-address-group="${group}"] [name^="${prefix}_"]`).forEach(function(field) {
					params[field.name] = field.value;
				});
			});

			const requestNumber = ++module.summaryRequests;
			figures.classList.add('is-updating');
			figures.setAttribute('aria-busy', 'true');

			let result = null;
			try {
				result = await server.requestUrl(form.dataset.summaryUrl, params);
			}
			catch (error) {
				result = null;
			}

			if (requestNumber !== module.summaryRequests) {
				return;
			}

			const current = view.querySelector('.commerce2-summary-figures');
			if (!result?.ok || typeof result.data?.html !== 'string') {
				current?.classList.remove('is-updating');
				current?.removeAttribute('aria-busy');
				return;
			}

			const fresh = document.createElement('div');
			fresh.innerHTML = result.data.html.trim();
			const replacement = fresh.querySelector('.commerce2-summary-figures');
			if (current && replacement) {
				// The reserved line stays the same element, so a screen reader reads out its new words (aria-live)
				const note = current.querySelector('[data-cb-price-note]');
				const newNote = replacement.querySelector('[data-cb-price-note]');
				if (note && newNote) {
					note.textContent = newNote.textContent;
					note.classList.toggle('is-shown', newNote.textContent.trim() !== '');
					newNote.replaceWith(note);
				}
				current.replaceWith(replacement);
			}
			if (typeof result.data.buyerVatNotice === 'string') {
				buyerType.setVatNotice(form, result.data.buyerVatNotice);
			}
			// The review's line prices follow the summary: net, or with VAT for a private person
			const linePrices = result.data.linePrices ?? {};
			view.querySelectorAll('.commerce2-review-line-price[data-cb-line-key]').forEach((price) => {
				const text = linePrices[price.dataset.cbLineKey];
				if (typeof text === 'string') {
					price.textContent = text;
				}
			});
			const toggleTotal = view.querySelector('.commerce2-summary-toggle-total');
			if (toggleTotal && typeof result.data.gross === 'string') {
				toggleTotal.textContent = result.data.gross;
			}
			if (typeof result.data.consumer === 'boolean') {
				module.applyConsumer(view, result.data.consumer);
			}
			module.updateButton(view);
		},

		/**
		 * Shows what is for consumers only, or what is for businesses only.
		 *
		 * @param {HTMLElement} view the checkout view
		 * @param {boolean} consumer whether the buyer counts as a consumer
		 */
		applyConsumer: function(view, consumer) {
			view.querySelectorAll('[data-cb-consumer-only]').forEach((element) => { element.hidden = !consumer; });
			view.querySelectorAll('[data-cb-business-only]').forEach((element) => { element.hidden = consumer; });
			view.dataset.cbConsumer = consumer ? '1' : '0';
		},

		/**
		 * Reflects the shipping, billing and payment choices into the review section, and the trust line
		 * into the method chosen: "billed by invoice" only for invoice, the neutral line for any other.
		 *
		 * @param {HTMLFormElement} form
		 */
		populateReview: function(form) {

			const ship = module.describeAddress(form, 'shipping', 'ship');
			const sameAsShipping = form.querySelector('#same_as_billing')?.checked ?? true;
			const bill = sameAsShipping ? ship : module.describeAddress(form, 'billing', 'bill');
			const method = form.querySelector('.commerce2-payment-method input:checked');
			// On account there is no method to choose: the payment section names how it is paid
			const onAccount = form.querySelector('[data-review-payment]');
			const payment = method?.closest('.commerce2-payment-method').querySelector('.commerce2-payment-name').textContent.trim() ?? onAccount?.dataset.reviewPayment ?? '';

			const shipRow = form.querySelector('[data-review="shipping"]');
			const billRow = form.querySelector('[data-review="billing"]');
			shipRow.textContent = ship || shipRow.dataset.reviewNone || '—';
			// Billed to the delivery address: it is entered in the delivery step
			billRow.textContent = bill || (sameAsShipping ? shipRow.dataset.reviewNone : billRow.dataset.reviewNone) || '—';
			const paymentRow = form.querySelector('[data-review="payment"]');
			paymentRow.textContent = payment || paymentRow.dataset.reviewNone || '—';

			const trustNote = form.querySelector('.commerce2-trust-note');
			if (onAccount) {
				return;
			}
			const byInvoice = method?.dataset.billedByInvoice === '1';
			const online = method?.dataset.paysOnline === '1';
			// Before a method is chosen the payment row says where to choose it; the reassurance waits
			if (trustNote) {
				trustNote.hidden = !method;
			}
			const trustText = trustNote?.getAttribute(byInvoice ? 'data-trust-invoice' : (online ? 'data-trust-online' : 'data-trust-other'));
			if (trustText) {
				trustNote.querySelector('.commerce2-trust-text').textContent = trustText;
			}
		},

		/**
		 * @param {HTMLFormElement} form
		 * @param {string} group 'shipping' or 'billing'
		 * @param {string} prefix the new-address fields' prefix ('ship' or 'bill')
		 * @returns {string} For the review: the group's new address where it is the choice (its street and city),
		 *          else the chosen saved address's title with its short address ("Billing · Lagergasse 57, 8020 Graz")
		 */
		describeAddress: function(form, group, prefix) {

			if (!module.usesNewAddress(form, group)) {
				const card = form.querySelector(`.commerce2-address-cards[data-address-group="${group}"] input:checked`)?.closest('.commerce2-address-card');
				// The title and a short address (data-review-text, the server's getAddressReviewText()); the title alone
				// on a card of a copied template without it
				return card?.dataset.reviewText || (card?.querySelector('.commerce2-address-card-title')?.textContent.replace(/\s+/g, ' ').trim() ?? '');
			}

			const value = (name) => form.querySelector(`#${prefix}_${name}`)?.value.trim() ?? '';
			return [value('line1'), [value('postal_code'), value('city')].filter(Boolean).join(' ')].filter(Boolean).join(', ');
		}

	};

	return module;
});
