/**
 * @module configbox/invitation
 *
 * The page an invitation's link opens (views/invitation): while the person types their password,
 * each rule ticks off as it is met - the same rules ConfigboxPasswordRules checks on the server.
 * The rules, their numbers and their texts come from the page (`data-rules` on the form), so this
 * file holds no rule of its own and no word.
 *
 * The server has the last word: sending is never blocked here, a refused password comes back with
 * the failed rules marked. What this adds is not having to send to find out.
 *
 * Sending shows that something is happening (creating the account takes a moment) and keeps a second
 * click from sending twice - the link works once.
 */
define([], function() {

	"use strict";

	/**
	 * @param {string} text
	 * @param {RegExp} pattern a global, unicode-aware pattern
	 * @returns {number} how often it matches
	 */
	const count = (text, pattern) => (text.match(pattern) || []).length;

	/**
	 * Whether a password meets one rule.
	 *
	 * @param {{key: string, min: number}} rule
	 * @param {string} password
	 * @param {{email: string, common: string[]}} context
	 * @returns {boolean}
	 */
	const meets = (rule, password, context) => {

		const lower = password.toLowerCase();

		switch (rule.key) {
			case 'length':
				// Counted in characters, as the server does - not in UTF-16 units.
				return Array.from(password).length >= rule.min;
			// Unicode property escapes as RegExp strings: Closure Compiler (ES2016 output) cannot
			// transpile them as literals and refuses the whole file - the package build stops.
			case 'letter':
				return count(password, new RegExp('\\p{L}', 'gu')) >= 1;
			case 'digit':
				return count(password, /\d/g) >= rule.min;
			case 'uppercase':
				return count(password, new RegExp('\\p{Lu}', 'gu')) >= rule.min;
			case 'lowercase':
				return count(password, new RegExp('\\p{Ll}', 'gu')) >= rule.min;
			case 'symbol':
				return count(password, new RegExp('[^\\p{L}\\p{N}\\s]', 'gu')) >= rule.min;
			case 'personal': {
				const email = context.email.toLowerCase();
				const local = email.split('@')[0];
				return !(lower === email || (local !== '' && lower === local));
			}
			case 'common':
				return !context.common.includes(lower);
			default:
				return true;
		}
	};

	/**
	 * @param {HTMLFormElement} form
	 */
	const bindForm = (form) => {

		if (form.dataset.bound === '1') {
			return;
		}

		form.dataset.bound = '1';

		const password = form.querySelector('input[name="password"]');
		const password2 = form.querySelector('input[name="password2"]');
		const button = form.querySelector('.cb-invitation-submit');

		if (password && password2) {

			const rules = JSON.parse(form.dataset.rules || '[]');
			const context = { email: form.dataset.email || '', common: JSON.parse(form.dataset.common || '[]') };

			const setState = (key, state) => {
				const item = form.querySelector(`.cb-invitation-rule[data-rule="${key}"]`);
				if (item) {
					item.dataset.state = state;
				}
			};

			const update = () => {

				const value = password.value;

				rules.forEach((rule) => {
					// Nothing typed yet: nothing is right or wrong.
					setState(rule.key, (value === '') ? 'open' : (meets(rule, value, context) ? 'met' : 'failed'));
				});

				setState('repeat', (password2.value === '') ? 'open' : ((password2.value === value) ? 'met' : 'failed'));
			};

			password.addEventListener('input', update);
			password2.addEventListener('input', update);

			const toggle = form.querySelector('.cb-invitation-show-toggle');

			if (toggle) {
				toggle.addEventListener('change', () => {
					const type = toggle.checked ? 'text' : 'password';
					password.type = type;
					password2.type = type;
				});
			}

			// A page that came back with a refused password keeps the server's marks until the person types.
			if (password.value !== '') {
				update();
			}
		}

		form.addEventListener('submit', (event) => {

			if (form.dataset.sending === '1') {
				event.preventDefault();
				return;
			}

			form.dataset.sending = '1';
			form.classList.add('cb-invitation-sending');

			if (button) {
				// Not `disabled`: a disabled button would be fine here (it carries no value), but the
				// busy look must stay readable - aria-busy says it to everybody.
				button.setAttribute('aria-busy', 'true');
				button.querySelector('.cb-invitation-spinner')?.removeAttribute('hidden');
				button.querySelector('.cb-invitation-submit-idle')?.setAttribute('hidden', 'hidden');
				button.querySelector('.cb-invitation-submit-busy')?.removeAttribute('hidden');
			}
		});

		form.classList.add('cb-invitation-ready');
	};

	return {

		/** Each time the view is on the page. */
		initEach: function() {
			document.querySelectorAll('.cb-invitation-form').forEach(bindForm);
		},

	};

});
