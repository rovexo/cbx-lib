/**
 * @module configbox/adminVisualization
 *
 * "Try it" for generated product images ([data-cb-vis-test], property type visualizationtest), on the product form and in
 * the Settings: has one image or 3D model made with the settings as they are typed, and shows it with what was sent. In
 * the Settings also "Discard all kept images".
 *
 * Handlers are delegated from the document, so they survive the form being drawn again after a save.
 *
 * Event (bubbles): cbVisualizationTried on [data-cb-vis-test], detail {ok, state, message}
 */
define(['cbj', 'configbox/server', 'configbox/visualization'], function(cbj, server, visualization) {

	"use strict";

	const TEST = '[data-cb-vis-test]';
	const RENDERER = '[name="visualization_renderer"]';
	const PREFIX = 'vsetting_';

	/** @type {WeakMap<HTMLElement, string>} The object URL of the model on show */
	const modelUrls = new WeakMap();

	/**
	 * @exports configbox/adminVisualization
	 */
	const module = {

		initOnce: function() {

			cbj(document).on('click', `${TEST} .cb-vis-test-run`, function() {
				module.tryOut(this.closest(TEST), this);
			});

			cbj(document).on('click', `${TEST} .cb-vis-discard`, function() {
				module.discard(this.closest(TEST), this);
			});

			// What is on show belongs to the settings before
			cbj(document).on('change input', `${RENDERER}, [name^="${PREFIX}"]`, function() {
				const test = this.closest('form, .cb-form')?.querySelector(TEST);
				test?.querySelector('.cb-vis-last-problem')?.remove();
				if (test?.querySelector('.cb-vis-test-result')) {
					module.clear(test);
				}
			});
		},

		/**
		 * @param {HTMLElement} test
		 * @returns {{renderer: string, settings: Object}} The fields as they are typed
		 */
		readForm: function(test) {

			const form = test.closest('form, .cb-form');
			const renderer = form?.querySelector(RENDERER)?.value ?? '';
			const start = `${PREFIX}${renderer}_`;
			const settings = {};

			form?.querySelectorAll(`[name^="${start}"]`).forEach((field) => {
				if ((field.type !== 'checkbox' && field.type !== 'radio') || field.checked) {
					settings[field.name.slice(start.length)] = field.value;
				}
			});

			return {renderer, settings};
		},

		/**
		 * @param {HTMLElement} test
		 * @param {string} task
		 * @param {Object} data
		 * @returns {Promise<{ok: boolean, data: Object, errors: string[]}>} A lost connection is an answer that is not ok
		 */
		send: async function(test, task, data) {
			try {
				return await server.request(test.dataset.controller, task, {...data, cb_form_token: server.config.formToken});
			}
			catch (error) {
				window.console.error(error);
				return {ok: false, data: {}, errors: []};
			}
		},

		/**
		 * @param {HTMLElement} test
		 * @param {HTMLButtonElement} button
		 */
		tryOut: async function(test, button) {

			const {renderer, settings} = module.readForm(test);

			module.clear(test);
			module.setBusy(button, true);

			const response = await module.send(test, 'tryVisualization', {
				id: test.dataset.productId,
				renderer: renderer,
				settings: JSON.stringify(settings)
			});

			module.setBusy(button, false);

			const data = response.data ?? {};
			let state = 'failed';
			let message = response.errors?.join(' ') || test.dataset.textFailed;

			if (response.ok) {
				state = data.state;
				message = {
					ready: test.dataset.textDone.replace('%s', (data.milliseconds / 1000).toLocaleString(undefined, {maximumFractionDigits: 1})),
					none: test.dataset.textNone,
					failed: data.problem
				}[state];
			}

			module.showMessage(test, (state === 'failed') ? 'warning' : 'success', message);

			if (response.ok) {
				module.showRequest(test, data.request);
				await module.showPicture(test, data);
			}

			test.dispatchEvent(new CustomEvent('cbVisualizationTried', {bubbles: true, detail: {ok: response.ok, state, message}}));
		},

		/**
		 * @param {HTMLElement} test
		 * @param {HTMLButtonElement} button
		 */
		discard: async function(test, button) {

			module.clear(test);
			module.setBusy(button, true);

			const response = await module.send(test, 'discardVisualizations', {});

			module.setBusy(button, false);
			module.showMessage(test, response.ok ? 'success' : 'warning', response.ok ? button.dataset.textDone : (response.errors?.join(' ') || test.dataset.textFailed));
		},

		/**
		 * @param {HTMLButtonElement} button
		 * @param {boolean} isBusy
		 */
		setBusy: function(button, isBusy) {
			button.closest(TEST).querySelectorAll('.cb-vis-test-line button').forEach((each) => { each.disabled = isBusy; });
			button.classList.toggle('cb-busy', isBusy);
		},

		/**
		 * @param {HTMLElement} test
		 */
		clear: function(test) {
			const picture = test.querySelector('.cb-vis-test-picture');
			test.querySelector('.cb-vis-test-result').replaceChildren();
			test.querySelector('.cb-vis-test-request').hidden = true;
			picture.replaceChildren();
			picture.hidden = true;
			if (modelUrls.has(test)) {
				URL.revokeObjectURL(modelUrls.get(test));
				modelUrls.delete(test);
			}
		},

		/**
		 * @param {HTMLElement} test
		 * @param {string} kind success or warning
		 * @param {string} text
		 */
		showMessage: function(test, kind, text) {
			const message = document.createElement('div');
			message.className = `alert alert-${kind}`;
			message.textContent = text;
			test.querySelector('.cb-vis-test-result').replaceChildren(message);
		},

		/**
		 * @param {HTMLElement} test
		 * @param {?Object} request
		 */
		showRequest: function(test, request) {
			const hasRequest = Boolean(request?.product);
			test.querySelector('.cb-vis-test-json').textContent = hasRequest ? JSON.stringify(request, null, 2) : '';
			test.querySelector('.cb-vis-test-request').hidden = !hasRequest;
		},

		/**
		 * @param {HTMLElement} test
		 * @param {{image: ?{mimeType: string, data: string}, model: ?{mimeType: string, data: string}}} data
		 */
		showPicture: async function(test, data) {

			const picture = test.querySelector('.cb-vis-test-picture');

			if (data.image) {
				const image = document.createElement('img');
				image.src = `data:${data.image.mimeType};base64,${data.image.data}`;
				image.alt = test.dataset.textAlt;
				picture.append(image);
				picture.hidden = false;
			}

			if (data.model) {
				try {
					await visualization.loadViewer();
					const bytes = Uint8Array.from(window.atob(data.model.data), (character) => character.charCodeAt(0));
					const url = URL.createObjectURL(new Blob([bytes], {type: data.model.mimeType}));
					const viewer = visualization.createViewer(test.dataset.textAlt);
					modelUrls.set(test, url);
					viewer.setAttribute('src', url);
					picture.append(viewer);
					picture.hidden = false;
				}
				catch (error) {
					window.console.warn(error);
				}
			}
		}

	};

	return module;

});
