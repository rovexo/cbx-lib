/* global define: false */
/**
 * The dialog "Add to a quote" on the configurator page, for everybody who may ask for quotes: puts the
 * finished configuration into one of their open quotes (for somebody of a sales partner, the company's) or into
 * a new one, then goes to that quote in their area. The long lists in it are searchable: the customers with
 * configbox/tomselect, the open quotes with the field above them.
 *
 * A button of its own, anywhere on a page that holds the configurator (a host's product page, also one put in
 * later): give it the attribute data-cb-add-to-quote. Pressing it does all of the above; module.addToQuote(button)
 * does the same from a script. It need not know who the visitor is: the server asks for the sign-in where one is
 * missing. After a sign-in the native event `cbFinishButtonsUpdated` (it bubbles up to the document)
 * carries what applies in its `detail`: mayOrder, mayQuote, needsLogin and blockedMessage for buttons the host draws
 * itself, quote, cart and message for ConfigBox's own.
 *
 * The dialog itself is rendered by the server on request (views/commerce2partner/tmpl/quotedialog.php). A new quote of
 * the buyer's own asks "I'm buying as" there (configbox/buyertype, the checkout's block); a partner quoting for a
 * customer is not asked.
 *
 * A visitor who is not signed in gets the button too: the dialog asks for their details (configbox/guestdetails), and
 * sending it makes their account. Signing in in the dialog opens it again as theirs. Where the store wants the sign-in first
 * (ConfigboxGuestAccount::isAllowed()) the button is marked data-needs-login (ConfigboxBuyingOptions::
 * forConfigurator()): pressing it opens the sign-in modal first (configbox/loginModal), and once they are
 * signed in the same steps run on - the configuration on the page is the one that goes in. Who they are is
 * known then, so the page's finish buttons become the ones that apply to them (updateFinishButtons), without
 * a reload; where that leaves no quote, the dialog #cb-dialog-no-quote says what they can do instead, and
 * #cb-dialog-no-quote-cart offers to put the configuration in the cart where that is open.
 *
 * @module configbox/commerce2quotedialog
 */
define(['cbj', 'bootstrap', 'configbox/server', 'configbox/configurator', 'configbox/loginModal', 'configbox/dialogHost', 'configbox/tomselect', 'configbox/dialog', 'configbox/guestdetails', 'configbox/fielderrors', 'configbox/phonefield', 'configbox/buyertype'], function(cbj, bootstrap, server, configurator, loginModal, dialogHost, tomselect, storeDialog, guestDetails, fieldErrors, phonefield, buyerType) {

	"use strict";

	const QUOTE_BUTTONS = '.trigger-add-to-quote, [data-cb-add-to-quote]';

	const module = {

		/** @type {?Promise<?Object>} The update of the finish buttons after the last sign-in on this page */
		finishButtonsUpdate: null,

		initQuoteDialog: function() {

			// Triggered by the sign-in modal once the new session stands, whatever asked for the sign-in
			cbj(document).on('cbLogin', function() {
				module.finishButtonsUpdate = module.updateFinishButtons();
			});

			cbj(document).on('click', QUOTE_BUTTONS, module.onAddToQuote);
			// Beside the sentence a visitor without any button reads; the buttons follow on cbLogin
			cbj(document).on('click', '.trigger-finish-sign-in', () => loginModal.ensureLoggedIn());
			cbj(document).on('change', '.commerce2-quote-dialog input[name=quote_id], .commerce2-quote-dialog select[name=customer_id]', module.onChoiceChange);
			cbj(document).on('submit', '.commerce2-quote-dialog-form', module.onSubmit);

		},

		/**
		 * @param {Event} event
		 */
		onAddToQuote: function(event) {
			event.preventDefault();
			event.stopPropagation();
			module.addToQuote(this);
		},

		/**
		 * The sign-in before a quote, in the modal. The page's finish buttons follow the person then.
		 * @returns {Promise<boolean>} false when the visitor closed it, or may not ask for quotes (said in a dialog)
		 */
		signInForQuote: async function() {

			const signedIn = await loginModal.ensureLoggedIn();

			if (!signedIn) {
				return false;
			}

			const options = await module.finishButtonsUpdate;
			cbj(QUOTE_BUTTONS).removeAttr('data-needs-login');

			if (options && options.quote === false) {
				// Never a dead end: where the cart is open, the dialog's button puts the configuration there
				if (options.cart) {
					if (await storeDialog.open('cb-dialog-no-quote-cart', options.message)) {
						cbj('.trigger-add-to-cart:visible').first().trigger('click');
					}
				}
				else {
					storeDialog.open('cb-dialog-no-quote', options.message);
				}
				return false;
			}

			return true;
		},

		/**
		 * Checks the configuration on the page can be finished (configurator.prepareToFinish, as "Add to cart"
		 * does), then opens the dialog.
		 * @param {HTMLElement} button The button pressed; it shows busy meanwhile
		 * @returns {Promise<void>}
		 */
		addToQuote: async function(button) {

			const btn = cbj(button);

			if (configurator.getBtnState(btn) === 'processing') {
				return;
			}

			configurator.setBtnState(btn, 'processing');

			// Not signed in: the sign-in modal first - outside the configurator's request queue, which
			// would otherwise wait for the visitor. Closed without signing in: nothing happens.
			if (btn.attr('data-needs-login') === '1' && await module.signInForQuote() === false) {
				configurator.setBtnState(btn, 'normal');
				return;
			}

			// What the cart's button checks as well (configurator.prepareToFinish): pending entries sent,
			// a missing answer or a refused entry shown on its question, brought into view.
			const ready = await configurator.prepareToFinish();

			if (ready === false) {
				configurator.setBtnState(btn, 'normal');
				return;
			}

			const data = {cartPositionId: configurator.getCartPositionId(), return_url: window.location.href};

			try {

				let response = await server.makeRequest('commerce2partner', 'getQuoteDialog', data);

				// The button did not know that nobody is signed in (a page out of a cache, a session that ended)
				if (response.needsLogin === true) {
					if (await module.signInForQuote() === false) {
						return;
					}
					response = await server.makeRequest('commerce2partner', 'getQuoteDialog', data);
				}

				if (response.success !== true) {
					storeDialog.open('cb-dialog-error', response.feedback);
					return;
				}

				module.openDialog(response.html, data.cartPositionId);

			}
			finally {
				configurator.setBtnState(btn, 'normal');
			}

		},

		/**
		 * After a sign-in: asks what this person can do with the configuration, takes away the finish buttons that do
		 * not apply and brings those a visitor did not have (the default customer group decided until now).
		 *
		 * @returns {Promise<?{quote: boolean, cart: boolean, message: string, mayOrder: boolean, mayQuote: boolean,
		 *          needsLogin: boolean, blockedMessage: string}>} null when the server could not say - the buttons stay
		 *          then, and the server refuses what does not apply
		 */
		updateFinishButtons: async function() {

			let options = null;

			try {
				const response = await server.request('configuratorpage', 'getFinishOptions', {cartPositionId: configurator.getCartPositionId()});
				options = response.ok ? response.data : null;
			}
			catch (error) {
				// No connection
			}

			if (options === null) {
				return null;
			}

			const phoneCopy = '.cb-page-nav-phone-finish';
			const standing = [...document.querySelectorAll('.cb-finish-blocked, .trigger-add-to-cart, .trigger-add-to-quote')];
			const places = new Set(standing.filter((element) => !element.closest(phoneCopy)).map((element) => element.parentElement));

			document.querySelectorAll('.cb-finish-blocked').forEach((sentence) => sentence.remove());

			// Buttons this person has and a visitor had not
			document.querySelectorAll('.cb-finish-after-sign-in').forEach((others) => {
				const quote = others.content.querySelector('.trigger-add-to-quote');
				const cart = others.content.querySelector('.trigger-add-to-cart');
				if (quote && options.quote === true) {
					others.parentElement.prepend(quote);
				}
				if (cart && options.cart === true) {
					others.before(cart);
				}
				others.remove();
			});

			if (options.cart === false) {
				document.querySelectorAll('.trigger-add-to-cart').forEach((button) => button.remove());
			}

			if (options.quote === false) {
				document.querySelectorAll(QUOTE_BUTTONS).forEach((button) => button.remove());
			}

			// The quote button is the main one on its own, the second one beside the cart's; busy as it was
			document.querySelectorAll('.trigger-add-to-quote[data-alone-class]').forEach((button) => {
				const isBusy = button.classList.contains('is-busy');
				button.className = options.cart ? button.dataset.besideClass : button.dataset.aloneClass;
				button.classList.toggle('is-busy', isBusy);
			});

			if (options.cart === false && options.quote === false) {
				// No button is left: the sentence that says so stands in their place
				places.forEach((place) => {
					const sentence = document.createElement('span');
					sentence.className = 'cb-finish-blocked';
					sentence.textContent = options.message;
					place.append(sentence);
				});
			}

			// A phone's copy under the questions is there only beside a cart button in the bar
			if (options.cart === false || options.quote === false) {
				document.querySelectorAll('.cb-page-nav-phone-finish').forEach((copy) => copy.remove());
			}

			(document.querySelector('.view-configuratorpage') ?? document).dispatchEvent(new CustomEvent('cbFinishButtonsUpdated', { bubbles: true, detail: options }));

			return options;
		},

		/**
		 * @param {String} html The dialog as the server rendered it
		 * @param {Number} cartPositionId The configuration it is about
		 */
		openDialog: function(html, cartPositionId) {

			cbj('.cb-dialog-host:has(> .commerce2-quote-dialog)').remove();

			const dialog = cbj(html).filter('.commerce2-quote-dialog');
			dialog.data('cart-position-id', cartPositionId);

			const element = dialog.get(0);
			const host = dialogHost.add(element);
			const customerSelect = element.querySelector('select[name=customer_id]');

			if (customerSelect && tomselect.wantsSearch(customerSelect)) {
				tomselect.enhance(customerSelect);
			}

			// Bootstrap 5 dispatches native events - jQuery's .on() does not hear them.
			element.addEventListener('hidden.bs.modal', function() {
				bootstrap.Modal.getInstance(element)?.dispose();
				host.remove();
			});

			// On the field itself: the dialog, further up, would take Escape first.
			dialog.find('.commerce2-quote-dialog-search').on('input', module.onSearchQuotes).on('keydown', module.onSearchKey);

			element.addEventListener('shown.bs.modal', function() {
				// Not a searchable select: the focus opens its list, which nobody asked for yet.
				dialog.find('input[name=guest_email], input[name=quote_id]:checked, select[name=customer_id]:not(.tomselected):visible, input[name=customer_name]:visible, input[name=customer_reference]:visible').first().trigger('focus');
			});

			const form = element.querySelector('.commerce2-quote-dialog-form');
			guestDetails.init(element, form, (answer) => module.onSignedInInDialog(element, answer));
			phonefield.init(element);
			guestDetails.restore(form);
			// "I'm buying as" for a new quote of the buyer's own (configbox/buyertype)
			buyerType.initBlocks(element);

			module.onChoiceChange.call(element);

			new bootstrap.Modal(element).show();
			// For whoever follows the way to a quote (configbox/tracking)
			element.dispatchEvent(new CustomEvent('cbQuoteDialogOpened', { bubbles: true }));

		},

		/**
		 * Somebody signed in under the dialog's e-mail field: the page follows them (the buttons, `cbLogin`), and the
		 * dialog opens again as theirs, with the reference and the note typed so far.
		 *
		 * @param {HTMLElement} element the dialog
		 * @param {Object} answer the sign-in's
		 * @returns {Promise<void>}
		 */
		onSignedInInDialog: async function(element, answer) {

			await loginModal.refreshSession(answer);

			const closed = new Promise((resolve) => element.addEventListener('hidden.bs.modal', resolve, { once: true }));
			bootstrap.Modal.getInstance(element).hide();
			await closed;

			const button = document.querySelector('.trigger-add-to-quote, [data-cb-add-to-quote]');
			if (await module.signInForQuote() && button) {
				module.addToQuote(button);
			}
		},

		/**
		 * Shows what a new quote needs only while "a new quote" is chosen, and the name field only
		 * while "a new customer" is.
		 */
		onChoiceChange: function() {

			const dialog = cbj(this).closest('.commerce2-quote-dialog');
			const picked = dialog.find('input[name=quote_id]:checked');
			const isNew = (picked.length === 0 || picked.val() === '0');

			dialog.find('.commerce2-quote-dialog-new-fields').prop('hidden', !isNew);
			dialog.find('.commerce2-quote-dialog-customer-name').prop('hidden', dialog.find('select[name=customer_id]').val() !== 'new');
			if (isNew) {
				// The dialog scrolls on a small screen: what appeared is in sight.
				dialog.find('.commerce2-quote-dialog-new-fields').get(0)?.scrollIntoView({ block: 'nearest' });
			}
			dialog.find('.commerce2-quote-dialog-error').prop('hidden', true);

		},

		/**
		 * Keeps the open quotes whose number or customer has every word typed - and the one chosen, so what is sent
		 * is always in sight. Where the chosen one is no match, it stands at the top under "Selected", apart from the
		 * matches, so nobody takes it for one.
		 */
		onSearchQuotes: function() {

			const words = this.value.toLocaleLowerCase().split(/\s+/).filter((word) => word !== '');
			const list = this.closest('.commerce2-quote-dialog-quotes');
			let matches = 0;

			list.querySelectorAll('.commerce2-quote-dialog-choice').forEach((row) => {
				const text = row.querySelector('.commerce2-quote-dialog-title').textContent.toLocaleLowerCase();
				const isMatch = words.every((word) => text.includes(word));
				const isChosen = row.querySelector('input').checked;
				row.hidden = (!isMatch && !isChosen);
				row.classList.toggle('is-kept-selected', isChosen && !isMatch && words.length > 0);
				matches += isMatch ? 1 : 0;
			});

			const selectedLabel = list.querySelector('.commerce2-quote-dialog-selected-label');
			if (selectedLabel) {
				selectedLabel.hidden = !list.querySelector('.commerce2-quote-dialog-choice.is-kept-selected');
			}

			list.querySelector('.commerce2-quote-dialog-no-match').hidden = (matches !== 0);

		},

		/**
		 * Enter in the search field looks, it does not send the form; Escape empties the field first.
		 * @param {Event} event
		 */
		onSearchKey: function(event) {

			if (event.key === 'Enter') {
				event.preventDefault();
			}

			if (event.key === 'Escape' && this.value !== '') {
				event.preventDefault();
				event.stopPropagation();
				this.value = '';
				module.onSearchQuotes.call(this);
			}

		},

		/**
		 * @param {Event} event
		 */
		onSubmit: async function(event) {

			// The sign-in in the dialog is a form of its own (configbox/loginForm)
			if (event.target !== this) {
				return;
			}

			event.preventDefault();

			const form = cbj(this);
			const dialog = form.closest('.commerce2-quote-dialog');
			const btn = form.find('.button-commerce2-quote-dialog-submit');

			if (btn.hasClass('is-busy')) {
				return;
			}

			const picked = form.find('input[name=quote_id]:checked');

			const data = {
				cartPositionId: dialog.data('cart-position-id'),
				quote_id: (picked.length !== 0) ? picked.val() : '0',
				customer_id: form.find('select[name=customer_id]').val() ?? '',
				customer_name: form.find('input[name=customer_name]').val() ?? '',
				customer_reference: form.find('[name=customer_reference]').val() ?? '',
				buyer_note: form.find('[name=buyer_note]').val() ?? '',
				// The session's form token (ConfigboxFormTokenHelper): the task refuses a request without it.
				cb_form_token: form.find('input[name=cb_form_token]').val() ?? ''
			};

			// A new quote of the buyer's own: "I'm buying as" is answered first, and goes along
			const newFields = this.querySelector('.commerce2-quote-dialog-new-fields');
			if (data.quote_id === '0' && newFields?.querySelector('[data-cb-buyer-type]')) {
				if (!buyerType.validate(newFields)) {
					fieldErrors.focusFirstInvalid(newFields);
					return;
				}
				Object.assign(data, buyerType.getParams(newFields));
			}

			if (guestDetails.getBlock(this)) {
				if (!guestDetails.checkFields(this)) {
					fieldErrors.focusFirstInvalid(this);
					return;
				}
				Object.assign(data, guestDetails.getDetails(this));
			}

			btn.addClass('is-busy').attr('aria-busy', 'true');
			form.find('.commerce2-quote-dialog-error').prop('hidden', true);

			let response;

			try {
				response = await server.makeRequest('commerce2partner', 'putConfigurationInQuote', data);
			}
			catch (error) {
				response = {success: false, feedback: ''};
			}

			if (response.success === true && response.sentMessage) {
				// The host does not sign the visitor in: the quote comes by e-mail
				const done = document.createElement('p');
				done.className = 'cb-notice commerce2-quote-dialog-sent';
				done.setAttribute('role', 'status');
				done.textContent = response.sentMessage;
				dialog.find('.modal-body').get(0).replaceChildren(done);
				btn.remove();
				// The configuration went into the quote: the page starts a new one
				dialog.get(0).addEventListener('hidden.bs.modal', () => window.location.reload(), { once: true });
				return;
			}

			if (response.success === true) {
				// The button stays busy: the page is on its way to the quote. The dialog fades out first, as
				// every dialog does, so its backdrop does not vanish in the frame the page changes. Bootstrap
				// skips the transition under reduced motion; the timer is only a net should hidden never come.
				const element = dialog.get(0);
				let left = false;
				const leave = () => {
					if (!left) {
						left = true;
						window.location.href = response.redirectUrl;
					}
				};
				element.addEventListener('hidden.bs.modal', leave, { once: true });
				window.setTimeout(leave, 800);
				bootstrap.Modal.getOrCreateInstance(element).hide();
				return;
			}

			btn.removeClass('is-busy').removeAttr('aria-busy');

			if (response.guestIssues) {
				guestDetails.showIssues(this, response.guestIssues);
				return;
			}

			form.find('.commerce2-quote-dialog-error').text(response.feedback || form.data('failed')).prop('hidden', false).get(0).scrollIntoView({ block: 'nearest' });

		}

	};

	return module;

});
