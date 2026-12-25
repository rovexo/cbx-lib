/**
 * @module configbox/payments/redsysinsite
 *
 * Redsys on the Commerce payment page (views/commerce2payment/tmpl/redsys.php).
 *
 * A card is entered into Redsys's inSite fields: number, expiry and code, each an input of Redsys in a frame of its own,
 * so the card never reaches the shop. Redsys's own pay button (a frame as well) is mounted hidden; the page's "Pay" presses
 * it (payFromModule()), Redsys checks the fields and answers with an operation id (idOper) - or with an error code, which
 * is shown under the fields in the page's words. The id goes to /confirm, which charges it. The steps of 3-D Secure come
 * back from /confirm as payload.step and run here:
 *
 *   method     the issuer's 3DS Method: a hidden frame posts to the bank, which answers to our webhook address; at most 10 s
 *   challenge  the bank asks the customer: its page in a frame of ours (.commerce2-bank-check), its answer goes to our
 *              webhook address, which finishes the sale; then /confirm says how it ended
 *   renew      inSite needs a new order number (Redsys refuses one it has seen): the fields are mounted anew
 *   redirect   Bizum or Redsys's own page: a signed form is sent there
 *
 * Bizum and Redsys's page have no fields here: "Pay" sends the form.
 *
 * The fields take their look as CSS text (Redsys's style parameters), read from the page's tokens. `cbx:redsys-options`
 * bubbles from the card panel before they are mounted: a store's script changes detail.styles (box, input, field, button) and
 * detail.placeholders (number, expiry, cvv). See docs/customization/storefront/checkout-and-quotes.md.
 */
define(['cbj', 'configbox/payments/stripeelements'], function(cbj, elements) {

	"use strict";

	const CARD = 'card';

	/**
	 * @exports configbox/payments/redsysinsite
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {boolean} Redsys's script is there */
		hasScript: false,
		/** @type {boolean} "Pay" was pressed and Redsys has not answered yet */
		waitsForRedsys: false,
		/** @type {Promise|null} Redsys's button frame can be pressed: loaded, and told the shop's domain (its script does that 500 ms after the load) */
		buttonReady: null,
		/** @type {number} the timer that ends the wait for Redsys's answer */
		answerTimer: 0,
		/** @type {Function|null} called when our 3-D Secure frame says that its step is over */
		frameDone: null,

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
			window.addEventListener('message', module.onMessage);
			module.showMethod();

			if (document.querySelector('.commerce2-redsys-card') === null) {
				page.enablePayButton();
				return;
			}

			module.loadScript(page.data.payload.scriptUrl).then(async function() {
				module.hasScript = true;
				// Back on the page after its order number went to Redsys (reloaded during a payment): Redsys would refuse it
				if (page.data.payload.used) {
					const answer = await page.send({ method: CARD, data: JSON.stringify({ step: 'renew' }) });
					if (answer?.payload) {
						page.data.payload = answer.payload;
					}
				}
				module.mountFields();
				elements.followColorScheme(module.mountFields);
				page.enablePayButton();
			}, module.dropCard);

		},

		/**
		 * Redsys's script defines plain functions (getCardInput(), storeIdOper() ...), no module: a script tag.
		 *
		 * @param {string} url
		 * @returns {Promise}
		 */
		loadScript: function(url) {
			return new Promise(function(resolve, reject) {
				if (typeof window.getCardInput === 'function') {
					resolve();
					return;
				}
				const script = document.createElement('script');
				script.src = url;
				script.async = true;
				script.onload = () => (typeof window.getCardInput === 'function') ? resolve() : reject();
				script.onerror = reject;
				document.head.appendChild(script);
			});
		},

		/** Redsys's script did not load (blocked, offline): the other methods still work. */
		dropCard: function() {
			const others = cbj('.commerce2-redsys-methods [data-method]').not('[data-method="' + CARD + '"]');
			if (others.length === 0) {
				module.page.showNotStarted();
				return;
			}
			cbj('.commerce2-redsys-methods [data-method="' + CARD + '"]').remove();
			others.first().find('input').prop('checked', true);
			module.showMethod();
			module.page.enablePayButton();
		},

		/** @returns {string} the method chosen: card, bizum or redsys (Redsys's page) */
		getMethod: function() {
			return cbj('.commerce2-redsys-methods input[name="method"]:checked').val() || CARD;
		},

		showMethod: function() {
			const isCard = (module.getMethod() === CARD);
			cbj('[data-method-panel="' + CARD + '"], .commerce2-card-trust').prop('hidden', !isCard);
			cbj('[data-method-panel="other"]').prop('hidden', isCard);
			module.page.hideError();
		},

		/** Redsys's fields and its hidden button, for this try's order number. Mounted anew for every try. */
		mountFields: function() {

			const panel = document.querySelector('.commerce2-redsys-card');
			if (!panel || !module.hasScript) {
				return;
			}

			const payload = module.page.data.payload;
			const detail = {
				styles: module.getStyles(),
				placeholders: { number: '1234 1234 1234 1234', expiry: 'MM/YY', cvv: '123' }
			};
			panel.dispatchEvent(new CustomEvent('cbx:redsys-options', { bubbles: true, detail: detail }));

			panel.querySelectorAll('.commerce2-redsys-input, [data-redsys-button]').forEach((node) => { node.textContent = ''; });
			document.getElementById('redsys-token').value = '';
			document.getElementById('redsys-error').value = '';
			module.showFieldError('');
			module.waitsForRedsys = false;

			window.getCardInput('redsys-card-number', detail.styles.box, detail.placeholders.number, detail.styles.input);
			window.getExpirationInput('redsys-card-expiration', detail.styles.field, detail.placeholders.expiry);
			window.getCVVInput('redsys-cvv', detail.styles.field, detail.placeholders.cvv);
			// Pressed by our "Pay" (payFromModule()); it has to be there, not seen
			window.getPayButton('redsys-pay-button', detail.styles.button, module.encode(cbj('.commerce2-pay-button .cb-btn-label-idle').text() || 'Pay'),
				String(payload.merchantCode), String(payload.terminal), String(payload.order));
			// A press before Redsys's frame knows the domain is ignored without a word
			const button = document.querySelector('#redsys-pay-button iframe');
			module.buttonReady = new Promise(function(resolve) {
				if (!button) {
					resolve();
					return;
				}
				button.addEventListener('load', () => window.setTimeout(resolve, 800), { once: true });
				window.setTimeout(resolve, 15000);
			});

		},

		/**
		 * @returns {{box: string, input: string, field: string, button: string}} CSS text for Redsys's frames, from the page's
		 *          tokens: box and input for the card number's container and input, field for expiry and code, button for
		 *          Redsys's (hidden) button
		 */
		getStyles: function() {

			const panel = document.querySelector('.commerce2-redsys-card');
			const probe = document.createElement('span');
			probe.hidden = true;
			panel.appendChild(probe);
			const colour = function(token) {
				probe.style.color = 'var(' + token + ')';
				return elements.getPlainColour(getComputedStyle(probe).color);
			};
			const font = getComputedStyle(panel).fontFamily.replace(/"/g, '\'');
			// Each frame's page keeps the browser's 8 px margin, which Redsys does not take away: the negative margin
			// lets the field fill the frame. The card number's container holds the card brand's icon and the input.
			const fill = 'display:block;box-sizing:border-box;margin:-8px;width:calc(100% + 16px);height:32px;';
			// Transparent: the field's own box (and its rounded corners) shows through
			const text = 'border:0;outline:0;padding:0;background-color:transparent;color:' + colour('--cb-text') + ';font-family:' + font + ';font-size:16px;line-height:32px;';
			const styles = {
				box: fill + 'display:grid;grid-template-columns:28px 1fr;gap:6px;border:0;background-color:transparent;',
				input: 'width:100%;height:32px;' + text,
				field: fill + text,
				button: 'display:none;'
			};
			probe.remove();
			return styles;

		},

		/**
		 * Redsys's button frame takes its label as HTML entities.
		 *
		 * @param {string} text
		 * @returns {string}
		 */
		encode: function(text) {
			return Array.from(String(text)).map((char) => (char.codePointAt(0) > 127 || '<>&"\''.includes(char)) ? '&#' + char.codePointAt(0) + ';' : char).join('');
		},

		/** @returns {Object} what EMV 3DS asks of the browser; the server adds the user agent and Accept header */
		getBrowserData: function() {
			return {
				language: navigator.language || '',
				colorDepth: window.screen?.colorDepth || 24,
				screenHeight: window.screen?.height || 0,
				screenWidth: window.screen?.width || 0,
				timezone: new Date().getTimezoneOffset()
			};
		},

		// --- Paying ----------------------------------------------------------------------------------------------

		pay: function() {

			const page = module.page;
			if (page.isReady === false || page.isBusy) {
				return;
			}

			page.hideError();
			const method = module.getMethod();

			if (method !== CARD) {
				page.setBusy(true);
				module.run({ method: method, data: JSON.stringify({ step: 'redirect' }) });
				return;
			}

			// Redsys checks the fields and answers with an operation id or an error code (onMessage)
			page.setBusy(true);
			module.showFieldError('');
			document.getElementById('redsys-token').value = '';
			document.getElementById('redsys-error').value = '';
			module.press();

		},

		/** Presses Redsys's hidden button once it can be pressed; no answer in 20 s ends the wait. */
		press: async function() {
			await module.buttonReady;
			module.waitsForRedsys = true;
			window.clearTimeout(module.answerTimer);
			module.answerTimer = window.setTimeout(function() {
				if (module.waitsForRedsys) {
					module.waitsForRedsys = false;
					module.page.setBusy(false);
					module.showFieldError('timeout');
				}
			}, 20000);
			try {
				window.payFromModule();
			}
			catch (e) {
				module.waitsForRedsys = false;
				window.clearTimeout(module.answerTimer);
				module.page.setBusy(false);
				module.page.showNotStarted();
			}
		},

		/**
		 * Messages of Redsys's frames (through its storeIdOper()) and of our 3-D Secure frames.
		 *
		 * @param {MessageEvent} event
		 */
		onMessage: function(event) {

			const payload = module.page?.data?.payload || {};

			if (event.origin === payload.scriptOrigin && typeof window.storeIdOper === 'function') {

				window.storeIdOper(event, 'redsys-token', 'redsys-error', module.validate);

				if (!module.waitsForRedsys) {
					return;
				}
				const token = document.getElementById('redsys-token').value;
				const error = document.getElementById('redsys-error').value;

				if (token !== '' || error !== '') {
					window.clearTimeout(module.answerTimer);
				}
				if (token === '-1') {
					// The order number was used already (the page came back to an old try): a new one, the customer presses Pay again
					module.waitsForRedsys = false;
					module.page.setBusy(false);
					module.run({ method: CARD, data: JSON.stringify({ step: 'renew' }) });
				}
				else if (token !== '') {
					module.waitsForRedsys = false;
					module.run({ method: CARD, token: token, data: JSON.stringify({ step: 'start', browser: module.getBrowserData() }) });
				}
				else if (error !== '') {
					module.waitsForRedsys = false;
					module.page.setBusy(false);
					module.showFieldError(error);
				}
				return;
			}

			// Our frames of 3-D Secure (the webhook address's page): they only say that a step is over
			if (event.data && typeof event.data === 'object' && event.data.cbxRedsys && module.frameDone) {
				const frame = document.querySelector('iframe[name="commerce2-redsys-' + event.data.cbxRedsys + '"]');
				if (frame && event.source === frame.contentWindow) {
					module.frameDone(event.data.cbxRedsys);
				}
			}

		},

		/** @returns {boolean} Redsys asks before it makes the operation id: only when our "Pay" was pressed */
		validate: function() {
			return module.waitsForRedsys;
		},

		/**
		 * Sends a step to /confirm and follows the steps that come back, until the answer is the page's to show.
		 *
		 * @param {Object} credential
		 */
		run: async function(credential) {

			const page = module.page;
			let answer = await page.send(credential);

			while (answer?.payload?.step) {

				const step = answer.payload.step;
				page.data.payload = answer.payload;

				if (step === 'renew') {
					module.mountFields();
					page.setBusy(false);
					return;
				}

				if (step === 'redirect') {
					module.post(answer.payload.action, answer.payload.fields, '_self');
					return;
				}

				if (step === 'method') {
					const done = await module.runMethod(answer.payload.methodUrl, answer.payload.methodData, answer.payload.methodTimeout);
					answer = await page.send({ method: CARD, data: JSON.stringify({ step: 'auth', methodDone: done ? 'Y' : 'N', browser: module.getBrowserData() }) });
					continue;
				}

				if (step === 'challenge') {
					await module.runChallenge(answer.payload.acsUrl, answer.payload.fields);
					answer = await page.send({ method: CARD, data: JSON.stringify({ step: 'finish' }) });
					continue;
				}

				break;

			}

			// Another try after a decline: fields for the new order number
			if (answer?.payload && answer.status !== 'paid') {
				page.data.payload = answer.payload;
				module.mountFields();
			}

			page.handleAnswer(answer);

		},

		/**
		 * The issuer's 3DS Method in a hidden frame.
		 *
		 * @param {string} url
		 * @param {string} data threeDSMethodData
		 * @param {number} timeout
		 * @returns {Promise<boolean>} whether it said it is done in time
		 */
		runMethod: function(url, data, timeout) {
			return new Promise(function(resolve) {
				const frame = module.makeFrame('method', document.body);
				frame.hidden = true;
				let timer = 0;
				const finish = function(done) {
					window.clearTimeout(timer);
					module.frameDone = null;
					frame.remove();
					resolve(done);
				};
				timer = window.setTimeout(() => finish(false), timeout || 10000);
				module.frameDone = () => finish(true);
				module.post(url, { threeDSMethodData: data }, frame.name);
			});
		},

		/**
		 * The bank's check in a frame of the page, until our webhook address's page in it says that it is over.
		 *
		 * @param {string} url
		 * @param {Object} fields creq, or PaReq/MD/TermUrl
		 * @returns {Promise}
		 */
		runChallenge: function(url, fields) {
			return new Promise(function(resolve) {
				const container = document.getElementById('commerce2-3ds-container');
				const section = cbj(container).closest('.commerce2-bank-check');
				const formCard = cbj('.commerce2-payment-form-card');
				container.textContent = '';
				container.hidden = false;
				section.addClass('is-active');
				formCard.attr('hidden', 'hidden');
				const frame = module.makeFrame('challenge', container);
				frame.className = 'commerce2-redsys-challenge';
				module.frameDone = function() {
					module.frameDone = null;
					frame.remove();
					container.hidden = true;
					section.removeClass('is-active');
					formCard.removeAttr('hidden');
					resolve();
				};
				section.get(0)?.scrollIntoView({ block: 'start' });
				module.post(url, fields, frame.name);
			});
		},

		/**
		 * @param {string} kind method | challenge
		 * @param {Element} parent
		 * @returns {HTMLIFrameElement}
		 */
		makeFrame: function(kind, parent) {
			const frame = document.createElement('iframe');
			frame.name = 'commerce2-redsys-' + kind;
			frame.title = cbj('.commerce2-bank-check .cb-title').text();
			parent.appendChild(frame);
			return frame;
		},

		/**
		 * Sends a form by POST (Redsys's page, the bank's frames).
		 *
		 * @param {string} action
		 * @param {Object} fields
		 * @param {string} target
		 */
		post: function(action, fields, target) {
			const form = document.createElement('form');
			form.method = 'POST';
			form.action = action;
			form.target = target;
			form.hidden = true;
			Object.keys(fields || {}).forEach(function(name) {
				const input = document.createElement('input');
				input.type = 'hidden';
				input.name = name;
				input.value = fields[name];
				form.appendChild(input);
			});
			document.body.appendChild(form);
			form.submit();
			form.remove();
		},

		/**
		 * Redsys's error code of the fields (msg1 ... msg18), in the page's words.
		 *
		 * @param {string} code
		 */
		showFieldError: function(code) {
			const texts = JSON.parse(document.querySelector('.commerce2-redsys-card')?.dataset.errors || '{}');
			const number = parseInt(String(code).replace(/\D/g, ''), 10);
			let text = '';
			if (code) {
				if ([1, 2, 3, 4, 15, 16].includes(number)) {
					text = texts.number;
				}
				else if (number >= 5 && number <= 10) {
					text = texts.expiry;
				}
				else if (number >= 11 && number <= 14) {
					text = texts.cvv;
				}
				else {
					text = texts.other;
				}
			}
			cbj('.commerce2-redsys-field-error').text(text || '');
			cbj('.commerce2-redsys-card').toggleClass('is-invalid', text !== '');
		}

	};

	return module;

});
