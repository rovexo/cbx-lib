/**
 * @module configbox/payments/saferpayfields
 *
 * Saferpay on the Commerce payment page (views/commerce2payment/tmpl/saferpayfields.php): Saferpay Fields - card number,
 * expiry and code, each an input of Saferpay's in a frame of its own, so the card never reaches the shop. Pay submits them
 * (SaferpayFields.submit()) and sends the Fields token to /confirm with what 3-D Secure asks of the browser; the shop
 * initializes the transaction at Saferpay.
 *
 * Where Saferpay wants the bank's check, /confirm answers `pending` with payload.step `threeds` and Saferpay's RedirectUrl:
 * it loads in a frame in .commerce2-bank-check instead of the form. Its end comes back to the shop's address in that frame
 * (sfp_frame=1), whose page tells this one ({cbxSaferpay: 'threeds'}); the shop authorizes then. The page then asks
 * /confirm for the end (data.step `finish`): paid, or declined with the form open for another try.
 *
 * The fields take their colours from the page's tokens and are made anew when the page turns light or dark
 * ([data-saferpay-form] carries data-saferpay-drawn, counted up each time they stand).
 *
 * Events, bubbling from [data-saferpay-form]:
 *   - `cbx:saferpay-options` before the fields are made (again after a change of the colour scheme): a store's script
 *     changes `detail.options`, what SaferpayFields.init() gets - style (CSS text by selector), placeholders,
 *     paymentMethods, language, cssUrl. accessToken, url and the callbacks are set afterwards. See Saferpay's Fields
 *     documentation and docs/customization/storefront/checkout-and-quotes.md.
 */
import cbj from 'cbj';
import elements from 'configbox/payments/stripeelements';

/** The fields as Saferpay names them, by the id of their place */
const PLACES = { cardnumber: 'fields-card-number', expiration: 'fields-expiration', cvc: 'fields-cvc' };

/**
 * @exports configbox/payments/saferpayfields
 */
const module = {

	/** @type {Object} the payment page (configbox/commerce2payment) */
	page: null,
	/** @type {Object<string, string>} fields Saferpay says are wrong, by name: the reason */
	invalid: {},
	/** @type {Object<string, boolean>} the fields Saferpay found right when they were left */
	valid: {},
	/** @type {number} how often the fields were made */
	drawn: 0,
	/** @type {Function|null} ends the bank's check, when its frame says it is over */
	frameDone: null,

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
		if (!payload.sdk || !payload.fieldsUrl || !payload.accessToken || document.querySelector('[data-saferpay-form]') === null) {
			page.showNotStarted();
			return;
		}

		window.addEventListener('message', function(event) {
			const frame = document.querySelector('.commerce2-saferpay-challenge');
			if (frame && event.source === frame.contentWindow && event.data && typeof event.data === 'object' && event.data.cbxSaferpay && module.frameDone) {
				module.frameDone(event.data.state);
			}
		});

		// Saferpay's script is no AMD module: it sets window.SaferpayFields. Not an async function: RequireJS never calls one.
		window.cbrequire([payload.sdk], function() {

			if (typeof window.SaferpayFields?.init !== 'function') {
				page.showNotStarted();
				return;
			}

			module.draw(function() {
				page.enablePayButton();
			});

			let drawn = JSON.stringify(module.getStyle());
			elements.followColorScheme(function() {
				const style = JSON.stringify(module.getStyle());
				if (style !== drawn && module.page.isBusy === false) {
					drawn = style;
					module.draw(null);
				}
			});

		}, page.showNotStarted);

	},

	/** @returns {HTMLElement} the panel of the fields */
	getRoot: function() {
		return document.querySelector('[data-saferpay-form]');
	},

	/**
	 * Has Saferpay put its fields in their places, anew where they stand already.
	 *
	 * @param {Function|null} ready called once they stand
	 */
	draw: function(ready) {

		const root = module.getRoot();
		root.removeAttribute('data-saferpay-drawn');

		// Saferpay replaces each place with its frame, which takes the place's id: the places come back for another drawing
		root.querySelectorAll('[data-saferpay-field]').forEach(function(box) {
			const id = PLACES[box.dataset.saferpayField];
			if (id && document.getElementById(id)?.tagName !== 'DIV') {
				box.querySelectorAll('iframe').forEach((frame) => frame.remove());
				const place = document.createElement('div');
				place.id = id;
				place.className = 'cb-hosted-field-input commerce2-saferpay-input';
				place.title = box.querySelector('.cb-label')?.textContent || '';
				box.appendChild(place);
			}
		});
		module.invalid = {};
		module.valid = {};
		module.showFieldError();

		const payload = module.page.data.payload;
		const detail = {
			options: {
				style: module.getStyle(),
				language: payload.language || 'EN',
				placeholders: { cardnumber: '0000 0000 0000 0000', expiration: 'MM/YY', cvc: '123' }
			}
		};
		root.dispatchEvent(new CustomEvent('cbx:saferpay-options', { bubbles: true, detail: detail }));

		const box = (event) => root.querySelector('[data-saferpay-field="' + (event?.fieldType || '') + '"]');

		// Saferpay calls onSuccess only after the page's first init(): a later drawing counts once its frames have loaded
		let stood = false;
		const standing = function() {
			if (stood) {
				return;
			}
			stood = true;
			module.drawn++;
			root.setAttribute('data-saferpay-drawn', String(module.drawn));
			if (ready) {
				ready();
				ready = null;
			}
		};
		if (module.drawn > 0) {
			const loaded = new Set();
			const watch = new MutationObserver(function() {
				const frames = root.querySelectorAll('[data-saferpay-field] iframe');
				frames.forEach(function(frame) {
					if (frame.dataset.cbWatched) {
						return;
					}
					frame.dataset.cbWatched = '1';
					frame.addEventListener('load', function() {
						loaded.add(frame);
						if (loaded.size >= root.querySelectorAll('[data-saferpay-field]').length) {
							watch.disconnect();
							standing();
						}
					});
				});
			});
			watch.observe(root, { childList: true, subtree: true });
		}

		window.SaferpayFields.init({
			...detail.options,
			accessToken: payload.accessToken,
			url: payload.fieldsUrl,
			onSuccess: standing,
			onError: function() {
				module.page.showNotStarted();
			},
			onFocus: (event) => box(event)?.classList.add('is-focused'),
			onBlur: (event) => box(event)?.classList.remove('is-focused'),
			onValidated: function(event) {
				if (!event?.fieldType) {
					return;
				}
				if (event.isValid) {
					delete module.invalid[event.fieldType];
					module.valid[event.fieldType] = true;
				}
				else {
					module.invalid[event.fieldType] = event.reason || 'invalid';
					delete module.valid[event.fieldType];
				}
				box(event)?.classList.toggle('is-invalid', !event.isValid);
				module.showFieldError();
			}
		});

		// A click on our frame around the input puts the cursor into Saferpay's
		root.querySelectorAll('[data-saferpay-field]').forEach(function(field) {
			field.onclick = () => field.querySelector('iframe')?.focus();
		});

	},

	/** @returns {Object} the fields' look as SaferpayFields.init() takes it (CSS text by selector), from the page's tokens */
	getStyle: function() {

		const root = module.getRoot();
		const probe = document.createElement('span');
		probe.hidden = true;
		root.appendChild(probe);
		const colour = function(token) {
			probe.style.color = 'var(' + token + ')';
			return elements.getPlainColour(getComputedStyle(probe).color);
		};
		const text = colour('--cb-text');
		const muted = colour('--cb-text-muted');
		const danger = colour('--cb-danger');
		probe.remove();

		const input = 'color: ' + text + '; background: transparent; border: none; box-shadow: none; outline: none; padding: 0; margin: 0; height: 32px; font-size: 16px;';
		return {
			'body': 'background: transparent; margin: 0;',
			// Saferpay wraps each input in an element of its own: inline-block for number and expiry (the input then shrinks to
			// its text and sits on the line's baseline), inline for the code (the input fills the frame). Blocks of the frame's
			// height make all three inputs as tall as the frame, so their texts stand on one line.
			'sfp-card-number, sfp-card-exp, sfp-card-cvc': 'display: block; height: 100%;',
			'input': input,
			'.form-control': input,
			'input::placeholder': 'color: ' + muted + ';',
			'.form-control::placeholder': 'color: ' + muted + ';',
			'.form-control.is-invalid, input.is-invalid': 'color: ' + danger + ';'
		};

	},

	/** The line under the fields: what is wrong with the first field Saferpay found wrong, '' for nothing */
	showFieldError: function() {
		const root = cbj(module.getRoot());
		const texts = JSON.parse(root.attr('data-errors') || '{}');
		const name = Object.keys(PLACES).find((field) => module.invalid[field]);
		let text = '';
		if (name) {
			const reason = module.invalid[name];
			text = (reason === 'expired' && texts.expired) || (reason === 'unsupported' && texts.unsupported) || texts[name] || texts.other || '';
		}
		root.toggleClass('is-invalid', text !== '');
		root.find('.commerce2-saferpay-field-error').text(text);
	},

	/** @returns {Object} what 3-D Secure asks of the browser; the server adds the address, the user agent and the Accept header */
	getBrowserData: function() {
		return {
			colorDepth: window.screen?.colorDepth || 24,
			screenHeight: window.screen?.height || 0,
			screenWidth: window.screen?.width || 0,
			timezone: new Date().getTimezoneOffset()
		};
	},

	/** @returns {Promise<Object|null>} the Fields' answer to submit(): {token, ...}, null where Saferpay refused */
	submit: function() {
		return new Promise(function(resolve) {
			try {
				window.SaferpayFields.submit({
					onSuccess: (event) => resolve(event?.token ? event : null),
					onError: () => resolve(null)
				});
			}
			catch (e) {
				resolve(null);
			}
		});
	},

	pay: async function() {

		const page = module.page;
		if (page.isReady === false || page.isBusy) {
			return;
		}

		page.hideError();
		page.setBusy(true);

		const submitted = await module.submit();
		if (!submitted) {
			if (Object.keys(PLACES).every((field) => module.valid[field])) {
				// Saferpay found every field right when it was left: it failed itself, the card's details are not to blame
				page.setBusy(false);
				page.showError(page.data.texts.notStartedTitle, page.data.texts.notStartedText);
				return;
			}
			// An entry missing or wrong: Saferpay marks its field, our line says what to do
			if (Object.keys(module.invalid).length === 0) {
				module.invalid.cardnumber = 'invalid';
			}
			module.showFieldError();
			page.setBusy(false);
			return;
		}
		module.invalid = {};
		module.showFieldError();

		const answer = await page.send({ token: submitted.token, data: JSON.stringify({ step: 'pay', browser: module.getBrowserData() }) });

		if (answer?.status === 'pending' && answer.payload?.step === 'threeds' && answer.payload.url) {
			await module.runChallenge(answer.payload.url);
			page.handleAnswer(await page.send({ data: JSON.stringify({ step: 'finish' }) }));
			return;
		}

		page.handleAnswer(answer);

	},

	/**
	 * Saferpay's page of the bank's check in a frame of the page, instead of the form, until the shop's page in it says
	 * that it is over.
	 *
	 * @param {string} url
	 * @returns {Promise<string>} the state the frame's page said: done or unknown
	 */
	runChallenge: function(url) {
		return new Promise(function(resolve) {
			const container = document.getElementById('commerce2-3ds-container');
			const section = cbj(container).closest('.commerce2-bank-check');
			const formCard = cbj('.commerce2-payment-form-card');
			container.textContent = '';

			const frame = document.createElement('iframe');
			frame.name = 'commerce2-saferpay-threeds';
			frame.className = 'commerce2-saferpay-challenge';
			frame.title = section.find('.cb-title').text();

			module.frameDone = function(state) {
				module.frameDone = null;
				frame.remove();
				container.hidden = true;
				section.removeClass('is-active');
				formCard.removeAttr('hidden');
				resolve(state || 'done');
			};

			formCard.attr('hidden', 'hidden');
			container.hidden = false;
			section.addClass('is-active');
			container.appendChild(frame);
			frame.src = url;
			section.get(0)?.scrollIntoView({ block: 'start' });
		});
	}

};

export default module;
