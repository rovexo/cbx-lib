/**
 * @module configbox/adminTaxExample
 *
 * Tax class form (views/admintaxclass): the line under the second tax's fields that works out what the two taxes make
 * of 100.00 - "Example on 100.00: GST 5.00 + PST 7.00 = **112.00**. Compounded it would be 112.35." (the total in
 * <strong class="cb-tax2-example-total">). It follows the
 * default rate, the names, the second rate and the "compounded" choice as they are typed.
 *
 * The line is the property tax2_example ([data-cb-tax2-example]); its sentences come from the server in data-
 * attributes (KText keys TAX2_EXAMPLE_*, overridable in overrides.ini), so the module holds no text of its own.
 * Inputs are found by their names inside the form that holds the line.
 *
 * Bound on the document and drawn again by initEach, so it works on a full page load and after the form is injected
 * by XHR (a modal, a subview).
 *
 * Events (bubble from the line):
 * - cbTaxExampleUpdated (detail object {base, first, second, total, otherTotal}) - after the line was written. A
 *   customization can listen and rewrite the line.
 */
define(['cbj'], function(cbj) {

	"use strict";

	const SELECTOR = '[data-cb-tax2-example]';

	const FIELDS = 'input[name="default_tax_rate"], input[name="tax_name"], input[name="tax2_name"], input[name="tax2_rate"], input[name="tax2_compound"]';

	/** The amount the example is worked out on. */
	const BASE = 100;

	/**
	 * @exports configbox/adminTaxExample
	 */
	const module = {

		initOnce: function() {
			cbj(document).on('input change', FIELDS, function() {
				const form = cbj(this).closest('form');
				form.find(SELECTOR).each(function() {
					module.update(this);
				});
			});
		},

		/**
		 * Draws every example line in the view (a full load or an injected form).
		 *
		 * @param {HTMLElement|jQuery} [view]
		 */
		initEach: function(view) {
			cbj(view || document).find(SELECTOR).each(function() {
				module.update(this);
			});
		},

		/**
		 * Reads a number as typed - with the page's decimal mark - or NaN.
		 *
		 * @param {string} value
		 * @param {string} decimalMark
		 * @returns {number}
		 */
		readNumber: function(value, decimalMark) {
			let text = String(value ?? '').trim();
			if (text === '') {
				return NaN;
			}
			if (decimalMark && decimalMark !== '.') {
				text = text.split('.').join('').replace(decimalMark, '.');
			}
			return Number(text);
		},

		/**
		 * @param {number} amount
		 * @param {string} decimalMark
		 * @returns {string} with two decimals and the page's decimal mark
		 */
		format: function(amount, decimalMark) {
			return amount.toFixed(2).replace('.', decimalMark || '.');
		},

		/**
		 * Writes the example line from the form's current values.
		 *
		 * @param {HTMLElement} line
		 */
		update: function(line) {

			const form = line.closest('form') ?? document;
			const data = line.dataset;
			const mark = data.decimalMark ?? '.';

			const value = (name) => form.querySelector(`input[name="${name}"]`)?.value ?? '';
			const firstRate = module.readNumber(value('default_tax_rate'), mark);
			const secondRate = module.readNumber(value('tax2_rate'), mark);
			const compounded = form.querySelector('input[name="tax2_compound"]:checked')?.value === '1';

			if (Number.isNaN(firstRate) || Number.isNaN(secondRate)) {
				line.textContent = '';
				line.hidden = true;
				return;
			}

			const first = BASE * firstRate / 100;
			const secondPlain = BASE * secondRate / 100;
			const secondCompounded = (BASE + first) * secondRate / 100;
			const second = compounded ? secondCompounded : secondPlain;
			const total = BASE + first + second;
			const otherTotal = BASE + first + (compounded ? secondPlain : secondCompounded);

			const firstName = value('tax_name').trim() || data.nameFirst;
			const secondName = value('tax2_name').trim() || data.nameSecond;

			// The total in bold, as on the board (the fifth value, %5$s)
			const sentence = module.fillNodes(data.textPlain, [firstName, module.format(first, mark), secondName, module.format(second, mark), module.format(total, mark)], [4]);
			const other = module.fill(compounded ? data.textOtherPlain : data.textOtherCompounded, [module.format(otherTotal, mark)]);

			line.replaceChildren(sentence);
			// Where compounding makes no difference (no first tax), the second sentence says nothing
			if (Math.abs(otherTotal - total) >= 0.005) {
				line.append(` ${other}`);
			}
			line.hidden = false;

			line.dispatchEvent(new CustomEvent('cbTaxExampleUpdated', {
				bubbles: true,
				detail: {base: BASE, first, second, total, otherTotal},
			}));
		},

		/**
		 * Puts values into a sprintf-style sentence (%s, %1$s ...).
		 *
		 * @param {string} text
		 * @param {string[]} values
		 * @returns {string}
		 */
		fill: function(text, values) {
			let next = 0;
			return String(text ?? '').replace(/%(?:(\d+)\$)?s/g, (match, position) => {
				const index = position ? Number(position) - 1 : next++;
				return values[index] ?? '';
			});
		},

		/**
		 * Like fill(), but returns nodes: the values at the given indexes go in a <strong>. Values are text, never
		 * markup.
		 *
		 * @param {string} text
		 * @param {string[]} values
		 * @param {number[]} strongIndexes
		 * @returns {DocumentFragment}
		 */
		fillNodes: function(text, values, strongIndexes) {
			const fragment = document.createDocumentFragment();
			const pattern = /%(?:(\d+)\$)?s/g;
			const source = String(text ?? '');
			let next = 0;
			let last = 0;
			let match;
			while ((match = pattern.exec(source)) !== null) {
				fragment.append(source.slice(last, match.index));
				const index = match[1] ? Number(match[1]) - 1 : next++;
				const value = values[index] ?? '';
				if (strongIndexes.includes(index)) {
					const strong = document.createElement('strong');
					strong.className = 'cb-tax2-example-total';
					strong.textContent = value;
					fragment.append(strong);
				}
				else {
					fragment.append(value);
				}
				last = pattern.lastIndex;
			}
			fragment.append(source.slice(last));
			return fragment;
		},

	};

	return module;

});
