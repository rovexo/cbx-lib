/**
 * @module configbox/cardfields
 *
 * A card's three fields on a page of ours (the Commerce payment page, DemoPay's on-page form): grouped digits
 * while typing, one message per field, the first wrong field focused. The fields are `input[data-card]`
 * (`number`, `exp`, `cvc`; any other, e.g. `zip`, is taken as typed) with their messages in `data-message-invalid` (and `data-message-past` for the date) and a
 * `.cb-error-text` named by `aria-describedby`. A field without `required` may stay empty.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/cardfields
	 */
	const module = {

		/**
		 * @param {jQuery} form
		 */
		init: function(form) {

			form.on('input', 'input[data-card]', function() {
				// Only at the end of the value: in the middle of it, rewriting would move the caret
				if (this.selectionEnd === this.value.length) {
					const formatted = module.format(this.dataset.card, this.value);
					if (formatted !== this.value) {
						this.value = formatted;
					}
				}
				if (this.getAttribute('aria-invalid') === 'true' && module.getMessage(this) === '') {
					module.setMessage(this, '');
				}
			});

			form.on('change', 'input[data-card]', function() {
				module.setMessage(this, this.value === '' ? '' : module.getMessage(this));
			});

		},

		/**
		 * Says what is wrong at each field and takes the customer to the first one.
		 *
		 * @param {jQuery} form
		 * @returns {boolean} if all of them can be sent
		 */
		validate: function(form) {
			const inputs = form.find('input[data-card]').get();
			inputs.forEach((input) => module.setMessage(input, module.getMessage(input)));
			const firstWrong = inputs.find((input) => input.getAttribute('aria-invalid') === 'true');
			firstWrong?.focus();
			return !firstWrong;
		},

		getMessage: function(input) {

			const value = input.value.trim();
			if (value === '' && !input.required) {
				return '';
			}

			const digits = module.digits(value);
			const invalid = input.dataset.messageInvalid;

			switch (input.dataset.card) {

				case 'number':
					return (digits.length >= 12 && digits.length <= 19) ? '' : invalid;

				case 'cvc':
					return /^\d{3,4}$/.test(value) ? '' : invalid;

				case 'exp': {
					const parts = /^(\d{2})\s*\/?\s*(\d{2})$/.exec(value);
					const month = parts ? Number(parts[1]) : 0;
					if (month < 1 || month > 12) {
						return invalid;
					}
					// Good until the end of its month
					return (new Date(2000 + Number(parts[2]), month, 1) > new Date()) ? '' : input.dataset.messagePast;
				}

				default:
					return '';
			}

		},

		setMessage: function(input, message) {
			if (message === '') {
				input.removeAttribute('aria-invalid');
			}
			else {
				input.setAttribute('aria-invalid', 'true');
			}
			cbj(document.getElementById(input.getAttribute('aria-describedby'))).text(message);
		},

		format: function(kind, value) {

			if (kind === 'number') {
				return module.digits(value).slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
			}
			if (kind === 'cvc') {
				return module.digits(value).slice(0, 4);
			}
			if (kind !== 'exp') {
				return value;
			}

			// "8/" means August; after the second digit the year follows. A slash just deleted stays away.
			const date = value.replace(/^(\d)\s*\//, '0$1/');
			const digits = module.digits(date).slice(0, 4);
			return (digits.length > 2) ? digits.slice(0, 2) + '/' + digits.slice(2) : digits + (/^\d{2}\s*\//.test(date) ? '/' : '');

		},

		digits: function(value) {
			return String(value).replace(/\D/g, '');
		}

	};

	return module;

});
