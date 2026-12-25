/**
 * @module configbox/adminConfigurationCode
 *
 * Configuration codes in the back office:
 *
 * - The example on the product form ([data-cb-code-example]): asks the server what the chosen generator makes of the
 *   product's default answers, with the settings as they are typed. Generators named in data-instant are asked on their
 *   own; any other only at the press of "Make an example".
 * - "Generate the code again" on a quote's or order's line ([data-cb-code-again]): asks for the missing code and puts
 *   the line's code part, as the server renders it, in place of [data-cb-line-code].
 *
 * Bound on the document, so it works on a full page load and after a form or view is injected by XHR.
 *
 * Events (bubble):
 * - cbConfigurationCodeExample (detail {code, problem, warnings}) from the example, after it was written
 * - cbConfigurationCodeGenerated (detail {lineId, code}) from the line's code part, after a code was made ('' when not)
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	const EXAMPLE = '[data-cb-code-example]';
	const LINE = '[data-cb-line-code]';
	const GENERATOR = '[name="configuration_code_generator"]';
	const PATTERN = '[name="configuration_code_pattern"]';
	const PREFIX = 'csetting_';

	/** Milliseconds after the last key before the example is asked for. */
	const TYPING_PAUSE = 400;

	const timers = new WeakMap();
	const requests = new WeakMap();

	/**
	 * @exports configbox/adminConfigurationCode
	 */
	const module = {

		initOnce: function() {

			cbj(document).on('change input', `${GENERATOR}, ${PATTERN}, [name^="${PREFIX}"]`, function() {
				const example = this.closest('form, .cb-form')?.querySelector(EXAMPLE);
				if (example) {
					module.scheduleExample(example);
				}
			});

			cbj(document).on('click', '.cb-code-example-make', function() {
				module.makeExample(this.closest(EXAMPLE));
			});
		},

		initLinesOnce: function() {
			cbj(document).on('click', '[data-cb-code-again]', function() {
				module.generateAgain(this);
			});
		},

		/**
		 * @param {HTMLElement|jQuery} [view]
		 */
		initEach: function(view) {
			cbj(view || document).find(EXAMPLE).addBack(EXAMPLE).each(function() {
				module.scheduleExample(this, 0);
			});
		},

		/**
		 * The form's fields the example depends on.
		 *
		 * @param {HTMLElement} example
		 * @returns {{generator: string, pattern: string, settings: Object}}
		 */
		readForm: function(example) {

			const form = example.closest('form, .cb-form');
			const generator = form?.querySelector(GENERATOR)?.value ?? 'none';
			const start = `${PREFIX}${generator}_`;
			const settings = {};

			form?.querySelectorAll(`[name^="${start}"]`).forEach((field) => {
				if ((field.type !== 'checkbox' && field.type !== 'radio') || field.checked) {
					settings[field.name.slice(start.length)] = field.value;
				}
			});

			return {generator, pattern: form?.querySelector(PATTERN)?.value ?? '', settings};
		},

		/**
		 * The settings changed: an instant generator is asked after a pause, for another the button is offered.
		 *
		 * @param {HTMLElement} example
		 * @param {number} [pause]
		 */
		scheduleExample: function(example, pause = TYPING_PAUSE) {

			window.clearTimeout(timers.get(example));
			// An answer still under way belongs to the settings before
			requests.set(example, (requests.get(example) ?? 0) + 1);

			const {generator} = module.readForm(example);
			const isInstant = example.dataset.instant.split(',').includes(generator);

			example.querySelector('.cb-code-example-make').hidden = isInstant || generator === 'none';

			if (generator === 'none' || !isInstant) {
				module.show(example, {});
				return;
			}

			timers.set(example, window.setTimeout(() => module.makeExample(example), pause));
		},

		/**
		 * @param {HTMLElement} example
		 */
		makeExample: async function(example) {

			const number = (requests.get(example) ?? 0) + 1;
			requests.set(example, number);

			const button = example.querySelector('.cb-code-example-make');
			const {generator, pattern, settings} = module.readForm(example);

			button.disabled = true;
			module.show(example, {busy: true});

			let result = {failed: true};

			try {
				const response = await server.request('adminproducts', 'previewConfigurationCode', {
					id: example.dataset.productId,
					generator: generator,
					pattern: pattern,
					settings: JSON.stringify(settings),
				});
				if (response.ok) {
					result = response.data;
				}
			}
			catch (error) {
				window.console.error(error);
			}

			button.disabled = false;

			if (requests.get(example) !== number) {
				return;
			}

			module.show(example, result);

			example.dispatchEvent(new CustomEvent('cbConfigurationCodeExample', {bubbles: true, detail: result}));
		},

		/**
		 * @param {HTMLElement} example
		 * @param {{code: ?string, problem: ?string, warnings: ?string[], busy: ?boolean, failed: ?boolean}} state
		 */
		show: function(example, state) {

			const put = (selector, text) => {
				const element = example.querySelector(selector);
				element.textContent = text ?? '';
				element.hidden = !text;
			};

			put('.cb-code-example-code', state.code);
			put('.cb-code-example-problem', state.problem);
			example.querySelector('.cb-code-example-busy').hidden = !state.busy;
			example.querySelector('.cb-code-example-failed').hidden = !state.failed;

			const warnings = example.querySelector('.cb-code-example-warnings');
			warnings.replaceChildren(...(state.warnings ?? []).map((text) => {
				const item = document.createElement('li');
				item.textContent = text;
				return item;
			}));
			warnings.hidden = !warnings.children.length;
		},

		/**
		 * @param {HTMLButtonElement} button
		 */
		generateAgain: async function(button) {

			const part = button.closest(LINE);

			button.disabled = true;
			button.classList.add('cb-busy');
			part.setAttribute('aria-busy', 'true');

			let html = '';
			let code = '';

			try {
				const response = await server.request(button.dataset.controller, 'generateConfigurationCode', {
					id: button.dataset.documentId,
					line_id: button.dataset.lineId,
				});
				if (response.ok) {
					html = response.data.html;
					code = response.data.code;
				}
			}
			catch (error) {
				window.console.error(error);
			}

			if (html === '') {
				button.disabled = false;
				button.classList.remove('cb-busy');
				part.removeAttribute('aria-busy');
				part.querySelector('.cb-line-code-failed').hidden = false;
				return;
			}

			const fresh = cbj(html).filter(LINE).get(0);
			part.replaceWith(fresh);
			(fresh.querySelector('[data-cb-code-again]') ?? fresh.querySelector('.cb-line-code-done'))?.focus();
			fresh.dispatchEvent(new CustomEvent('cbConfigurationCodeGenerated', {bubbles: true, detail: {lineId: Number(button.dataset.lineId), code}}));
		},

	};

	return module;

});
