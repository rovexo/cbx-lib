/**
 * @module configbox/payments/payusecureform
 *
 * PayU on the Commerce payment page (views/commerce2payment/tmpl/payu.php): PayU's Secure Form, card number, expiry and code,
 * each an input of PayU in a frame of its own, so the card never reaches the shop. Pay turns the card into a single-use token
 * (PayU's tokenize()) and sends it to /confirm with what 3-D Secure asks of the browser; the shop creates the order at PayU.
 *
 * PayU asks the bank for nearly every card: /confirm then answers `pending` with payload.step `threeds` and PayU's page of
 * 3-D Secure, which loads in a hidden frame of the page. Where the bank asks the customer, PayU says DISPLAY_FRAME and the
 * frame shows in .commerce2-bank-check instead of the form; PayU ends it with a message (AUTHENTICATION_SUCCESSFUL, ...).
 * Then the page waits for the shop's word (/status, which asks PayU): paid, or declined with the form open for another try.
 * Where PayU allows no frame, /confirm answers `requires_action`: the customer goes to PayU's page and comes back over the
 * return address.
 *
 * The fields take their colours from the page's tokens and change them when the page turns light or dark.
 *
 * Events, bubbling from [data-payu-form]:
 *   - `cbx:payu-options` before the fields are made: a store's script changes `detail.options` (what every field gets:
 *     style, lang, fonts) and `detail.fields` (per field - number, date, cvv - e.g. placeholder, label, cardIcon). See PayU's
 *     Secure Form documentation and docs/customization/storefront/checkout-and-quotes.md.
 */
import cbj from 'cbj';
import elements from 'configbox/payments/stripeelements';

const FIELDS = ['number', 'date', 'cvv'];

/**
 * @exports configbox/payments/payusecureform
 */
const module = {

	/** @type {Object} the payment page (configbox/commerce2payment) */
	page: null,
	/** @type {Object|null} PayU's SDK for the POS */
	sdk: null,
	/** @type {Object<string, Object>} the mounted fields by name */
	fields: {},
	/** @type {Object<string, boolean>} fields PayU says are wrong or empty */
	invalid: {},

	/**
	 * @param {Object} page configbox/commerce2payment
	 */
	init: function(page) {

		module.page = page;

		cbj('.commerce2-card-form').on('submit', function(event) {
			event.preventDefault();
			module.pay();
		});

		const payload = page.data.payload || {};
		if (!payload.posId || !payload.sdk || document.querySelector('[data-payu-form]') === null) {
			page.showNotStarted();
			return;
		}

		// PayU's script is no AMD module: it sets window.PayU. Not an async function: RequireJS never calls one.
		window.cbrequire([payload.sdk], function() {

			if (typeof window.PayU !== 'function') {
				page.showNotStarted();
				return;
			}

			try {
				module.mount();
			}
			catch (e) {
				page.showNotStarted();
				return;
			}

			let drawn = JSON.stringify(module.getStyle());
			elements.followColorScheme(function() {
				const style = module.getStyle();
				if (JSON.stringify(style) !== drawn) {
					drawn = JSON.stringify(style);
					Object.values(module.fields).forEach((field) => field.update({ style: style }));
				}
			});
			page.enablePayButton();

		}, page.showNotStarted);

	},

	/** Makes PayU's fields in their places. */
	mount: function() {

		const form = document.querySelector('[data-payu-form]');
		const detail = {
			options: { style: module.getStyle(), lang: module.page.data.config?.lang || 'en' },
			fields: { number: {}, date: {}, cvv: {} }
		};
		form.dispatchEvent(new CustomEvent('cbx:payu-options', { bubbles: true, detail: detail }));

		module.sdk = window.PayU(module.page.data.payload.posId);
		const secureForms = module.sdk.secureForms();

		FIELDS.forEach(function(name) {
			const field = secureForms.add(name, { ...detail.options, ...(detail.fields[name] || {}) });
			field.render('#payu-' + name);
			field.on('change', function(state) {
				module.invalid[name] = Boolean(state?.error);
				if (Object.values(module.invalid).some(Boolean) === false) {
					module.showFieldError('');
				}
			});
			module.fields[name] = field;
		});

		// A click on our frame around the input puts the cursor into PayU's
		form.querySelectorAll('[data-payu-field]').forEach(function(box) {
			box.addEventListener('click', () => module.fields[box.dataset.payuField]?.focus());
		});

	},

	/** @returns {Object} the fields' look as PayU takes it, from the page's tokens */
	getStyle: function() {

		const form = document.querySelector('[data-payu-form]');
		const probe = document.createElement('span');
		probe.hidden = true;
		form.appendChild(probe);
		const colour = function(token) {
			probe.style.color = 'var(' + token + ')';
			return elements.getPlainColour(getComputedStyle(probe).color);
		};
		const style = {
			basic: { fontColor: colour('--cb-text'), fontSize: '16px' },
			invalid: { fontColor: colour('--cb-danger') },
			placeholder: { fontColor: colour('--cb-text-muted') }
		};
		probe.remove();
		return style;

	},

	/** @param {string} text what is wrong with the card's fields, '' for nothing */
	showFieldError: function(text) {
		const form = cbj('[data-payu-form]');
		form.toggleClass('is-invalid', text !== '');
		form.find('.commerce2-payu-field-error').text(text);
	},

	/** @returns {Object} what 3-D Secure asks of the browser; the server adds the address, the user agent and the Accept header */
	getBrowserData: function() {
		return {
			language: navigator.language || '',
			colorDepth: window.screen?.colorDepth || 24,
			screenHeight: window.screen?.height || 0,
			screenWidth: window.screen?.width || 0,
			timezone: new Date().getTimezoneOffset()
		};
	},

	pay: async function() {

		const page = module.page;
		if (page.isReady === false || page.isBusy || !module.sdk) {
			return;
		}

		page.hideError();
		page.setBusy(true);

		let result = null;
		try {
			result = await module.sdk.tokenize('SINGLE');
		}
		catch (e) {
			result = null;
		}

		if (result?.status !== 'SUCCESS' || !result.body?.token) {
			page.setBusy(false);
			if ((result?.error?.messages || []).some((message) => message.type === 'validation')) {
				// An entry missing or wrong: PayU marks the field, our line says what to do
				module.showFieldError(document.querySelector('[data-payu-form]').dataset.error || '');
			}
			else {
				// PayU itself failed ("technical", or nothing came back): the card's details are not to blame
				module.showFieldError('');
				page.showError(page.data.texts.notStartedTitle, page.data.texts.notStartedText);
			}
			return;
		}
		module.showFieldError('');

		await module.run({ token: result.body.token, data: JSON.stringify({ browser: module.getBrowserData() }) });

	},

	/**
	 * Sends the token to /confirm and follows the bank's check where PayU asks for it, until the answer is the page's to
	 * show.
	 *
	 * @param {Object} credential
	 */
	run: async function(credential) {

		const page = module.page;
		const answer = await page.send(credential);

		if (answer?.status === 'pending' && answer.payload?.step === 'threeds' && answer.payload.url) {
			await module.runChallenge(answer.payload.url);
			// What the bank decided is PayU's to say: the page asks the shop, which asks PayU
			page.poll();
			return;
		}

		page.handleAnswer(answer);

	},

	/**
	 * PayU's page of 3-D Secure in a frame, hidden until PayU says that the bank asks the customer (DISPLAY_FRAME). It ends
	 * with one of PayU's messages to its parent: AUTHENTICATION_SUCCESSFUL, AUTHENTICATION_NOT_REQUIRED or
	 * AUTHENTICATION_CANCELED - or a refReqId, where PayU wants the card's code again, which this form always sends.
	 *
	 * @param {string} url
	 * @returns {Promise}
	 */
	runChallenge: function(url) {
		return new Promise(function(resolve) {
			const container = document.getElementById('commerce2-3ds-container');
			const section = cbj(container).closest('.commerce2-bank-check');
			const formCard = cbj('.commerce2-payment-form-card');
			container.textContent = '';
			container.hidden = true;

			const frame = document.createElement('iframe');
			frame.name = 'commerce2-payu-threeds';
			frame.className = 'commerce2-payu-challenge';
			frame.title = section.find('.cb-title').text();

			const listen = function(event) {
				if (event.source !== frame.contentWindow || typeof event.data !== 'string') {
					return;
				}
				if (event.data === 'DISPLAY_FRAME') {
					formCard.attr('hidden', 'hidden');
					container.hidden = false;
					section.addClass('is-active');
					section.get(0)?.scrollIntoView({ block: 'start' });
					return;
				}
				if (['AUTHENTICATION_SUCCESSFUL', 'AUTHENTICATION_NOT_REQUIRED', 'AUTHENTICATION_CANCELED'].includes(event.data) || event.data.indexOf('refReqId=') === 0) {
					window.removeEventListener('message', listen);
					frame.remove();
					container.hidden = true;
					section.removeClass('is-active');
					formCard.removeAttr('hidden');
					resolve(event.data);
				}
			};
			window.addEventListener('message', listen);

			container.appendChild(frame);
			frame.src = url;
		});
	}

};

export default module;
