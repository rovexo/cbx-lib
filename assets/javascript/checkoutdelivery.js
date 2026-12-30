/**
 * @module configbox/checkoutdelivery
 *
 * The Delivery section of the Commerce checkout (part 'deliverymethods', [data-cbx-delivery]) - there only where the
 * store offers delivery methods in the checkout (Settings, Shipping). configbox/commerce2checkout calls in here; on
 * a page without the section every function does nothing.
 *
 *  - The options depend on the delivery address, the cart and the buyer: the server renders them (part
 *    'deliverybody') with every answer of the summary's request, and applyAnswer() puts them in place. The choice
 *    goes along with that request (getParams()), so the summary's delivery line and total follow it.
 *  - While the address is looked up the section shows its busy block, the summary's delivery line says "Checking…",
 *    the total "Updating…", and the order button says "Updating your total…" (setBusy()). The button stays on:
 *    a press during the lookup is remembered by configbox/commerce2checkout, which decides when the answer is
 *    there (isBusy() tells it): the same total and method, the order is sent; anything else, the buyer is asked to
 *    press again. After a lookup that failed a dash stands for the amounts (showUnknown()). A button switched off during its own click would lose the press - leaving the
 *    last address field starts the lookup, and that is the moment a buyer presses.
 *  - Nothing chosen where the buyer has to choose: validate() says so in the section's message line, marks the
 *    group (aria-invalid) and the first method takes the focus. No method for the address: the order button is off.
 *  - A chosen pick-up turns the review's "Ship to" row into "Pick-up at" with the pick-up address (applyReview()).
 *
 * Hooks: [data-cbx-delivery], [data-cbx-delivery-body], [data-cbx-delivery-busy], [data-cbx-delivery-state],
 * [data-cbx-delivery-message], [data-cbx-delivery-none], [data-cbx-delivery-later], [data-cbx-delivery-gone], input[name="delivery_option"]
 * (data-title, data-pickup, data-pickup-at), [data-cbx-summary-delivery-value], [data-review="delivery"].
 *
 * Event: `cbxDeliveryChanged` on the section - native, bubbling - whenever the chosen method or the section's state
 * changed, the buyer's own click and a new address alike. detail: {key, title, isPickup, state} with state one of
 * no_address | none | later | offered | quoted. `later`: no method for the address, and the store takes the order
 * and tells the delivery cost later - the order button stays on.
 */
import fieldErrors from 'configbox/fielderrors';

const module = {

	/**
	 * @param {ParentNode} scope the form or the view
	 * @returns {HTMLElement|null}
	 */
	getSection: function(scope) {
		return scope.querySelector('[data-cbx-delivery]');
	},

	/**
	 * @param {HTMLElement} section
	 * @returns {HTMLInputElement|null} The chosen method's field: the checked radio, or the hidden field of a single method
	 */
	getChosen: function(section) {
		return section.querySelector('input[name="delivery_option"]:checked') ?? section.querySelector('input[type="hidden"][name="delivery_option"]');
	},

	/**
	 * @param {HTMLFormElement} form
	 * @returns {string} How the delivery stands, to compare with later: the section's state and the chosen method's
	 *          key ("offered method-12"); '' without the section
	 */
	getChoice: function(form) {
		const section = module.getSection(form);
		return section ? `${module.getState(section)} ${module.getChosen(section)?.value ?? ''}` : '';
	},

	/**
	 * @param {HTMLFormElement} form
	 * @returns {string} The chosen method's name; '' for none, or without the section
	 */
	getChosenTitle: function(form) {
		const section = module.getSection(form);
		return section ? (module.getChosen(section)?.dataset.title ?? '') : '';
	},

	/**
	 * @param {HTMLElement} section
	 * @returns {string} no_address | none | later | offered | quoted
	 */
	getState: function(section) {
		return section.querySelector('[data-cbx-delivery-state]')?.dataset.cbxDeliveryState ?? '';
	},

	/**
	 * Binds the section: a method chosen asks for the summary again.
	 *
	 * @param {HTMLElement} view the checkout view
	 * @param {HTMLFormElement} form
	 * @param {function(): Promise<void>} refresh asks the server for the summary (and the options) again
	 */
	init: function(view, form, refresh) {

		const section = module.getSection(form);
		if (!section || section.dataset.cbxDeliveryBound === '1') {
			return;
		}
		section.dataset.cbxDeliveryBound = '1';

		section.addEventListener('change', function(event) {
			if (!event.target.matches('input[type="radio"][name="delivery_option"]')) {
				return;
			}
			module.setMessage(section, '');
			delete section.dataset.keptKey;
			// The buyer chose: what was said about a method that went away has been read
			section.querySelector('[data-cbx-delivery-gone]')?.remove();
			const title = section.querySelector('[data-cbx-delivery-title]');
			if (title) {
				title.value = event.target.dataset.title ?? '';
			}
			module.applyReview(form);
			refresh();
		});

		module.applyOrderButton(view, section);
		module.applyReview(form);
	},

	/**
	 * @param {HTMLFormElement} form
	 * @returns {Object<string, string>} What the summary's request says about the choice; empty without the section
	 */
	getParams: function(form) {

		const section = module.getSection(form);
		if (!section) {
			return {};
		}

		// A method that went away is named again until the buyer has chosen (the notice is taken away then): the
		// section keeps saying so however often the summary is asked for, also on a page the server sent back
		const gone = section.querySelector('[data-cbx-delivery-gone][data-gone-key]');
		if (gone && gone.dataset.goneKey !== '') {
			return {
				delivery_option: gone.dataset.goneKey,
				delivery_option_title: gone.dataset.goneTitle ?? '',
			};
		}

		const chosen = module.getChosen(section);
		// A buyer the server sent back, whose typed address the page puts back before it asks for the options: what
		// they had chosen is named once, so a method that does not fit is said at the section
		const keptKey = section.dataset.keptKey ?? '';
		if (!chosen && keptKey !== '') {
			delete section.dataset.keptKey;
			return {
				delivery_option: keptKey,
				delivery_option_title: section.dataset.keptTitle ?? '',
			};
		}

		return {
			delivery_option: chosen?.value ?? '',
			delivery_option_title: chosen?.dataset.title ?? section.querySelector('[data-cbx-delivery-title]')?.value ?? '',
		};
	},

	/**
	 * Shows that the options and the total are worked out again, or ends that.
	 *
	 * @param {HTMLElement} view the checkout view
	 * @param {boolean} busy
	 * @param {{options: boolean, country: string}} [how] options: the address changed, so the options themselves are
	 *        looked up (the section's busy block); country: its name, for "Finding delivery options for France…"
	 */
	setBusy: function(view, busy, how = { options: false, country: '' }) {

		const section = module.getSection(view);
		if (!section) {
			return;
		}

		const block = section.querySelector('[data-cbx-delivery-busy]');
		const body = section.querySelector('[data-cbx-delivery-body]');
		const showBlock = busy && how.options === true;

		if (showBlock) {
			const text = block.querySelector('[data-cbx-delivery-busy-text]');
			text.textContent = how.country ? section.dataset.textFindingFor.replace('%s', how.country) : section.dataset.textFinding;
		}
		block.hidden = !showBlock;
		body.hidden = showBlock;
		section.setAttribute('aria-busy', busy ? 'true' : 'false');
		section.classList.toggle('is-busy', busy);

		if (!busy) {
			return;
		}

		// The summary and the button say that the total is not the final one yet (the answer replaces all three)
		const value = view.querySelector('[data-cbx-summary-delivery-value]');
		if (value && showBlock) {
			value.textContent = section.dataset.textChecking;
			// The method's name under it goes with the amount
			view.querySelector('[data-cbx-summary-delivery] .commerce2-summary-delivery-note')?.remove();
		}
		const total = view.querySelector('.commerce2-summary-grand dd');
		if (total) {
			total.textContent = section.dataset.textUpdating;
		}
		// The button stays on (see the top): only its words say that the total is on its way
		const idle = view.querySelector('.commerce2-place-order .cb-btn-label-idle');
		if (idle) {
			idle.textContent = section.dataset.textUpdatingTotal;
		}
	},

	/**
	 * @param {ParentNode} scope the form or the view
	 * @returns {boolean} true while the options or the total are worked out again (between setBusy(true) and the answer)
	 */
	isBusy: function(scope) {
		return module.getSection(scope)?.getAttribute('aria-busy') === 'true';
	},

	/**
	 * The lookup failed: what the busy state wrote over is not known for the address as it is now, so a dash stands
	 * for the delivery, the total and the phone's folded total. The next answer replaces them.
	 *
	 * @param {HTMLElement} view the checkout view
	 */
	showUnknown: function(view) {
		view.querySelectorAll('[data-cbx-summary-delivery-value], .commerce2-summary-grand dd, .commerce2-summary-toggle-total').forEach((amount) => {
			amount.textContent = '—';
		});
	},

	/**
	 * Puts the server's answer in place: the options for the address as it is now, the chosen one, the review's row.
	 *
	 * @param {HTMLElement} view the checkout view
	 * @param {HTMLFormElement} form
	 * @param {{html: string, state: string, chosen: string}|undefined} delivery data.delivery of the summary's answer;
	 *        undefined when the request failed (the section keeps what it shows)
	 * @param {boolean} [pressWaits] the buyer pressed the order button meanwhile: they look at the button, so only an
	 *        address without a method brings the section into view
	 */
	applyAnswer: function(view, form, delivery, pressWaits = false) {

		const section = module.getSection(form);
		if (!section) {
			return;
		}

		const before = module.getChosen(section)?.value ?? '';
		const stateBefore = module.getState(section);
		const hadFocus = section.contains(document.activeElement) && document.activeElement.matches('input[name="delivery_option"]');

		if (typeof delivery?.html === 'string') {
			section.querySelector('[data-cbx-delivery-body]').innerHTML = delivery.html;
		}

		module.setBusy(view, false);
		module.applyOrderButton(view, section);
		module.applyReview(form);

		const chosen = module.getChosen(section);
		const state = module.getState(section);

		if (chosen) {
			module.setMessage(section, '');
		}
		// The keyboard stays where it was: on the method chosen
		if (hadFocus && chosen?.type === 'radio') {
			chosen.focus({ preventScroll: true });
		}

		// A method that went away, or no method at all, is said where the buyer looks next
		const notice = section.querySelector('[data-cbx-delivery-gone]')
			?? ((state === 'none' && stateBefore !== 'none') ? section.querySelector('[data-cbx-delivery-none]') : null)
			?? ((state === 'later' && stateBefore !== 'later') ? section.querySelector('[data-cbx-delivery-later]') : null);
		if (notice && typeof delivery?.html === 'string' && (!pressWaits || state === 'none')) {
			notice.scrollIntoView({ block: 'nearest', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
			// A buyer the server sent back because of the delivery: the notice takes the focus, as a field's message does
			if (section.dataset.cbxFocusNotice === '1') {
				fieldErrors.focusField(notice);
			}
		}
		delete section.dataset.cbxFocusNotice;

		if ((chosen?.value ?? '') !== before || state !== stateBefore) {
			module.fireChanged(section);
		}
	},

	/**
	 * Tells a store's script what is chosen now (the event `cbxDeliveryChanged`, see the top).
	 *
	 * @param {HTMLElement} section
	 */
	fireChanged: function(section) {
		const chosen = module.getChosen(section);
		section.dispatchEvent(new CustomEvent('cbxDeliveryChanged', {
			bubbles: true,
			detail: {
				key: chosen?.value ?? '',
				title: chosen?.dataset.title ?? '',
				isPickup: chosen?.dataset.pickup === '1',
				state: module.getState(section),
			},
		}));
	},

	/**
	 * The order button is off while there is no method for the address: the section says what to do instead.
	 *
	 * @param {HTMLElement} view
	 * @param {HTMLElement} section
	 */
	applyOrderButton: function(view, section) {
		const button = view.querySelector('.commerce2-place-order');
		if (button) {
			button.disabled = module.getState(section) === 'none';
		}
	},

	/**
	 * The review follows the choice: its Delivery row, and for a pick-up the row "Ship to", which becomes
	 * "Pick-up at" with the pick-up address. Call it after the review's rows were filled.
	 *
	 * @param {HTMLFormElement} form
	 */
	applyReview: function(form) {

		const section = module.getSection(form);
		if (!section) {
			return;
		}

		const chosen = module.getChosen(section);
		const state = section.querySelector('[data-cbx-delivery-state]');

		const row = form.querySelector('[data-review="delivery"]');
		if (row && state) {
			// The server's words (method and price); a method chosen just now shows its own until the answer is there
			const price = chosen?.closest('.cbx-delivery-option, .cbx-delivery-single')?.querySelector('.cbx-delivery-price')?.firstChild?.textContent.trim() ?? '';
			row.textContent = (chosen && chosen.value !== state.dataset.chosen)
				? [chosen.dataset.title ?? '', price].filter((part) => part !== '').join('\u00A0· ')
				: state.dataset.review;
		}

		const shipTo = form.querySelector('[data-review="shipping"]');
		const label = shipTo?.closest('tr')?.querySelector('th');
		if (!shipTo || !label) {
			return;
		}
		const pickupAt = (chosen?.dataset.pickup === '1') ? (chosen.dataset.pickupAt ?? '') : '';
		label.textContent = (chosen?.dataset.pickup === '1') ? section.dataset.labelPickupAt : section.dataset.labelShipTo;
		if (pickupAt !== '') {
			shipTo.textContent = pickupAt;
		}
	},

	/**
	 * @param {HTMLElement} section
	 * @param {string} message '' takes it away
	 */
	setMessage: function(section, message) {
		const line = section.querySelector('[data-cbx-delivery-message]');
		if (line) {
			line.textContent = message;
		}
		const group = section.querySelector('[data-cbx-delivery-options]');
		if (group) {
			if (message === '') {
				group.removeAttribute('aria-invalid');
			}
			else {
				group.setAttribute('aria-invalid', 'true');
			}
		}
		section.classList.toggle('is-invalid', message !== '');
	},

	/**
	 * Checks the section before the order is sent.
	 *
	 * @param {HTMLElement} section any section of the checkout; one that is not the Delivery section is fine
	 * @returns {boolean} false when a method has to be chosen and none is, or when there is none for the address
	 */
	validate: function(section) {

		if (!section.matches('[data-cbx-delivery]')) {
			return true;
		}

		const state = module.getState(section);
		if (state === 'none') {
			return false;
		}
		if (state !== 'offered' || module.getChosen(section)) {
			module.setMessage(section, '');
			return true;
		}

		module.setMessage(section, section.dataset.textChoose);
		return false;
	},

	/**
	 * @param {HTMLElement} section
	 * @returns {boolean} Whether the section's problem took the focus: the first method, or the notice
	 */
	focusProblem: function(section) {
		if (!section.matches('[data-cbx-delivery]')) {
			return false;
		}
		const target = section.querySelector('[data-cbx-delivery-none]') ?? section.querySelector('[data-cbx-delivery-gone]') ?? section.querySelector('input[type="radio"][name="delivery_option"]');
		const line = section.querySelector('[data-cbx-delivery-message]');
		const block = section.querySelector('.commerce2-section-body');
		if (target?.matches('input') && line && line.textContent !== '' && block && block.getBoundingClientRect().height < window.innerHeight * 0.8) {
			// The methods and the line under them that says what is missing come into view together: with the first
			// method in the middle, a phone cuts that line off at its lower edge
			target.focus({ preventScroll: true });
			block.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
			return true;
		}
		fieldErrors.focusField(target);
		return target !== null;
	},

	/**
	 * What the server said about the delivery before it sent the buyer back (the issue of the field delivery_option).
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} message
	 * @returns {boolean} true: said here
	 */
	showServerIssue: function(form, message) {

		const section = module.getSection(form);
		if (!section) {
			return false;
		}
		// A method that went away, or none at all: the section's notice says it already
		if (!section.querySelector('[data-cbx-delivery-gone], [data-cbx-delivery-none]')) {
			module.setMessage(section, message);
		}
		if (!module.focusProblem(section) || section.getAttribute('aria-busy') === 'true') {
			// The options are still on their way (the typed address was put back): the notice gets the focus when they come
			section.dataset.cbxFocusNotice = '1';
		}
		return true;
	},

};

export default module;
