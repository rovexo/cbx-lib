/**
 * @module configbox/payments/molliecomponents
 *
 * Mollie on the Commerce payment page (views/commerce2payment/tmpl/mollie.php): the customer chooses a method, and a
 * card is entered into Mollie Components - each field an input of Mollie's in a frame of its own, so the card's data
 * never reaches the shop. Pay sends the card's token, or just the method, to the page's confirm(). Apple Pay has Apple's
 * button in place of Pay (configbox/payments/applepaysession).
 *
 * The frames take their look as values: the colours are read as the page draws them, and the fields are made anew when
 * the page turns light or dark (Mollie cannot restyle a field). `cbx:mollie-options` bubbles from the fields' panel
 * before that: a store's script changes `detail.styles` (Mollie's base/valid/invalid) and `detail.options` (of Mollie(),
 * first time only).
 * See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, elements) {

	"use strict";

	const CARD = 'creditcard';
	const APPLEPAY = 'applepay';

	/**
	 * @exports configbox/payments/molliecomponents
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {Object} Mollie(profileId) */
		mollie: null,
		/** @type {Object[]} the mounted fields */
		components: [],

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			const form = cbj('.commerce2-card-form');

			form.on('change', 'input[name="method"]', module.showMethod);
			form.on('submit', function(event) {
				event.preventDefault();
				module.pay();
			});
			module.showMethod();

			if (document.querySelector('[data-method-panel="' + APPLEPAY + '"]') !== null) {
				// Not an async function: RequireJS does not take one for a function and never calls it
				window.cbrequire(['configbox/payments/applepaysession'], function(applepay) {
					applepay.mount(page).then((isAvailable) => isAvailable || module.dropMethod(APPLEPAY));
				}, () => module.dropMethod(APPLEPAY));
			}

			if (document.querySelector('.commerce2-mollie-card') === null) {
				page.enablePayButton();
				return;
			}

			window.cbrequire([page.data.config.sdk], function(Mollie) {

				module.mountFields(Mollie);

				let drawn = JSON.stringify(module.getStyles());
				elements.followColorScheme(function() {
					const styles = JSON.stringify(module.getStyles());
					if (styles !== drawn) {
						drawn = styles;
						module.mountFields(Mollie);
					}
				});
				page.enablePayButton();

			}, module.dropCard);

		},

		/** Mollie's script did not load (blocked, offline): the other methods still work. */
		dropCard: function() {
			if (module.dropMethod(CARD)) {
				module.page.enablePayButton();
				return;
			}
			module.page.showNotStarted();
		},

		/**
		 * Takes a method that does not work in this browser out of the choice.
		 *
		 * @param {string} method
		 * @returns {boolean} false where it is the only one: it stays, and its panel says why it cannot be used
		 */
		dropMethod: function(method) {
			const others = cbj('.commerce2-mollie-methods [data-method]').not('[data-method="' + method + '"]');
			if (others.length === 0) {
				return false;
			}
			const wasChosen = (module.getMethod() === method);
			cbj('.commerce2-mollie-methods [data-method="' + method + '"]').remove();
			if (wasChosen) {
				others.first().find('input').prop('checked', true);
				module.showMethod();
			}
			return true;
		},

		/** @returns {string} Mollie's id of the method chosen */
		getMethod: function() {
			return cbj('.commerce2-mollie-methods input[name="method"]:checked').val();
		},

		showMethod: function() {
			const method = module.getMethod();
			const panel = [CARD, APPLEPAY].includes(method) ? method : 'other';
			cbj('[data-method-panel]').each((index, element) => { element.hidden = (element.dataset.methodPanel !== panel); });
			cbj('.commerce2-card-trust').prop('hidden', method !== CARD);
			cbj('.commerce2-pay-button').prop('hidden', method === APPLEPAY);
			module.page.hideError();
		},

		/**
		 * @param {Function} Mollie Mollie's script
		 */
		mountFields: function(Mollie) {

			module.components.forEach((component) => component.unmount());

			const panel = document.querySelector('.commerce2-mollie-card');
			const detail = {
				options: { locale: module.page.data.config.locale, testmode: module.page.data.payload.testMode },
				styles: module.getStyles()
			};
			panel.dispatchEvent(new CustomEvent('cbx:mollie-options', { bubbles: true, detail: detail }));

			// Once per page, as Mollie asks; only the fields are made anew
			module.mollie = module.mollie || Mollie(module.page.data.payload.profileId, detail.options);

			module.components = Array.from(panel.querySelectorAll('[data-mollie-field]')).map(function(field) {

				const component = module.mollie.createComponent(field.dataset.mollieField, { styles: detail.styles });
				const message = cbj(field).siblings('.cb-error-text').text('');
				field.classList.remove('is-invalid', 'is-focused');
				component.mount(field.querySelector('.cb-hosted-field-input'));

				component.addEventListener('change', function(event) {
					const error = (event.error && event.touched) ? event.error : '';
					message.text(error);
					field.classList.toggle('is-invalid', error !== '');
				});
				component.addEventListener('focus', () => field.classList.add('is-focused'));
				component.addEventListener('blur', () => field.classList.remove('is-focused'));

				return component;

			});

		},

		/** @returns {Object} the fields' look as Mollie takes it */
		getStyles: function() {

			const panel = document.querySelector('.commerce2-mollie-card');
			const probe = document.createElement('span');
			probe.hidden = true;
			panel.appendChild(probe);
			const colour = function(token) {
				probe.style.color = 'var(' + token + ')';
				return elements.getPlainColour(getComputedStyle(probe).color);
			};
			const styles = {
				base: {
					backgroundColor: colour('--cb-surface'),
					color: colour('--cb-text'),
					fontSize: '16px',
					lineHeight: '24px',
					'::placeholder': { color: colour('--cb-text-muted') }
				},
				valid: { color: colour('--cb-text') },
				invalid: { color: colour('--cb-danger') }
			};
			probe.remove();
			return styles;

		},

		pay: async function() {

			const page = module.page;
			if (page.isReady === false || page.isBusy) {
				return;
			}

			const method = module.getMethod();
			if (method === APPLEPAY) {
				return; // Enter in the form: Apple's button pays
			}
			if (method !== CARD) {
				page.confirm({ method: method });
				return;
			}

			page.hideError();
			page.setBusy(true);

			let answer = {};
			try {
				answer = await module.mollie.createToken();
			}
			catch (e) {
				answer = { error: {} };
			}

			if (!answer.token) {
				page.setBusy(false);
				// A wrong entry: Mollie says it at its field, in the customer's language
				if (document.querySelector('.commerce2-mollie-card .is-invalid') === null) {
					page.showError(page.data.texts.notStartedTitle, answer.error?.message || page.data.texts.notStartedText);
				}
				return;
			}

			page.confirm({ method: method, token: answer.token });

		}

	};

	return module;

});
