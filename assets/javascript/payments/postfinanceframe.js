/**
 * @module configbox/payments/postfinanceframe
 *
 * PostFinance Checkout on the Commerce payment page. PostFinance's script (its address comes with the attempt) draws
 * the fields of a payment method in a frame of its own: what the customer enters never reaches the shop's page or
 * server. Its handler checks the entries and submits them; the browser then leaves for the bank's or PostFinance's
 * confirmation where one is needed, and comes back to the shop's return URL in every case.
 */
define(['cbj'], function(cbj) {

	"use strict";

	const FRAME_TIMEOUT_MS = 20000;

	/**
	 * @exports configbox/payments/postfinanceframe
	 */
	const module = {

		/** @type {Object.<string, {handler: Object, isLoaded: boolean}>} the methods shown so far, by id */
		frames: {},

		/** @type {Object} see mount() */
		callbacks: {},

		/**
		 * @param {HTMLElement} form       Holds the methods' radio buttons and the places for their fields
		 * @param {string}      scriptUrl  PostFinance's script for this transaction
		 * @param {Object}      callbacks
		 * @param {Function}    callbacks.onLoading  another method's fields are on their way
		 * @param {Function}    callbacks.onReady    the chosen method can be paid with
		 * @param {Function}    callbacks.onInvalid  (string[] messages) the entries are not complete; also when no answer came
		 * @param {Function}    callbacks.onFailed   PostFinance's script or fields did not load
		 */
		mount: async function(form, scriptUrl, callbacks) {

			module.callbacks = callbacks;

			try {
				await module.loadScript(scriptUrl);
			}
			catch (e) {
				callbacks.onFailed();
				return;
			}

			cbj(form).on('change', 'input[name="postfinance_method"]', () => { module.show(form); });
			module.show(form);

		},

		loadScript: function(url) {
			return new Promise((resolve, reject) => {
				const script = document.createElement('script');
				script.src = url;
				script.onload = () => {
					if (typeof window.IframeCheckoutHandler === 'function') {
						resolve();
					}
					else {
						reject(new Error('PostFinance\'s handler is missing'));
					}
				};
				script.onerror = () => { reject(new Error('PostFinance\'s script did not load')); };
				document.head.appendChild(script);
			});
		},

		/** @returns {string} */
		getMethodId: function(form) {
			return String(cbj(form).find('input[name="postfinance_method"]:checked').val() || '');
		},

		/** Shows the chosen method's fields, made when it is chosen first */
		show: function(form) {

			const id = module.getMethodId(form);
			const places = cbj(form).find('.commerce2-postfinance-fields');
			const place = places.filter(`[data-method="${id}"]`);
			places.attr('hidden', 'hidden');
			place.removeAttr('hidden');

			if (module.frames[id]?.isLoaded) {
				module.callbacks.onReady();
				return;
			}

			module.callbacks.onLoading();
			if (module.frames[id] || place.length === 0) {
				return;
			}

			const frame = { handler: window.IframeCheckoutHandler(Number(id)), isLoaded: false, isFinished: () => {} };
			module.frames[id] = frame;

			const timeout = window.setTimeout(() => {
				if (module.getMethodId(form) === id) {
					module.callbacks.onFailed();
				}
			}, FRAME_TIMEOUT_MS);

			frame.handler.setInitializeCallback(() => {
				window.clearTimeout(timeout);
				frame.isLoaded = true;
				if (module.getMethodId(form) === id) {
					module.callbacks.onReady();
				}
			});
			// A method without fields has a frame without height: no gap for it
			frame.handler.setHeightChangeCallback((height) => { place.toggleClass('is-empty', Number(height) === 0); });
			frame.handler.setValidationCallback((result) => { frame.isFinished(result); });
			frame.handler.create(place.attr('id'));

		},

		/** Checks the chosen method's entries and pays: the browser leaves the page, or onInvalid is called. */
		pay: async function(form) {

			const frame = module.frames[module.getMethodId(form)];
			const result = await new Promise((resolve) => {
				frame.isFinished = resolve;
				window.setTimeout(() => { resolve({ success: false, errors: [] }); }, FRAME_TIMEOUT_MS);
				frame.handler.validate();
			});

			if (result.success) {
				frame.handler.submit();
				return;
			}
			module.callbacks.onInvalid([].concat(result.errors || []).map(String));

		}

	};

	return module;

});
