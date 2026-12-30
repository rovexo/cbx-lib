/**
 * @module configbox/approvals
 *
 * The storefront page Approvals (view=approvals) and the pricing pages reached from it (view=quotepricing).
 * Opening a row and deciding are configbox/requestRows' job; this module
 *  - works out a quote's totals while somebody changes its prices or its discount - for orientation, the
 *    server works them out again when it is saved or released;
 *  - makes the pickers searchable Tom Selects (configbox/tomselect): the company an account request is
 *    approved for (the list grows with the store), and the pricing list's filters.
 */
import tomselect from 'configbox/tomselect';

/** The pricing list's filters, whose first choice ("Any") has an empty value and is a choice. */
const FILTERS = '.cb-quote-pricing-view .cb-quote-pricing-filters select';
const COMPANIES = '.cb-approvals-view select.cb-approval-company-select';

/**
 * @param {string} value
 * @returns {number} 0 for what is no number
 */
const toNumber = (value) => Number(String(value).trim().replace(',', '.')) || 0;

/**
 * Writes amounts as the server does, read off one it wrote for 1234.56.
 *
 * @param {string} sample "€ 1,234.56"
 * @returns {function(number): string|null} null when the sample cannot be read
 */
const getFormatter = (sample) => {
	const parts = sample.match(/^(.*?)1(\D?)234(?:(\D)56)?(.*)$/);
	if (!parts) {
		return null;
	}
	const [, before, grouping, mark, after] = parts;
	return (amount) => {
		const [whole, decimals] = Math.abs(amount).toFixed(mark ? 2 : 0).split('.');
		const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, grouping);
		return `${before}${grouped}${mark ? mark + decimals : ''}${after}`;
	};
};

/** @param {HTMLElement} quote .cb-approval-quote */
const updateTotals = (quote) => {

	const format = getFormatter(quote.dataset.moneySample);

	if (!format) {
		return;
	}

	let sum = 0;
	let goods = 0;

	quote.querySelectorAll('.cb-approval-line').forEach((line) => {
		const field = line.querySelector('.cb-approval-unit-price');
		if (field) {
			const total = toNumber(field.value) * Number(line.dataset.quantity);
			sum += total;
			if (!line.dataset.delivery) {
				goods += total;
			}
			line.querySelector('[data-line-total]').textContent = format(total);
			line.querySelector('.cb-approval-line-below').hidden = toNumber(field.value) >= toNumber(field.dataset.listPrice);
		}
	});

	const discount = toNumber(quote.querySelector('.cb-approval-discount-input')?.value || '0');
	const totals = quote.querySelector('[data-calculated]');
	const calculated = Number(totals.dataset.calculated);
	// As the server counts it (ConfigboxDocumentDiscount::amountFor): the cart's discount is a fixed amount, the
	// quote's own percentage is of the goods - a delivery line is not discounted.
	const cartDiscount = Number(totals.dataset.cartDiscount || 0);
	const ownDiscount = Math.round(goods * discount) / 100;
	const total = sum - cartDiscount - ownDiscount;
	const difference = total - calculated;

	quote.querySelector('[data-quote-total]').textContent = format(total);
	quote.querySelector('[data-quote-difference]').textContent = `${difference < 0 ? '−' : '+'} ${format(difference)}`;
	quote.querySelectorAll('[data-quote-changed]').forEach((element) => {
		element.hidden = Math.abs(difference) < 0.005;
	});
};

export default {

	initApprovals() {
		document.addEventListener('input', (event) => {
			if (event.target.matches?.('.cb-approvals-view :is(.cb-approval-unit-price, .cb-approval-discount-input)')) {
				updateTotals(event.target.closest('.cb-approval-quote'));
			}
		});
		// Saved for later: the row shows what the quote comes to now
		document.addEventListener('cb:request-saved', (event) => {
			const total = event.target.querySelector('[data-quote-total]');
			const amount = event.target.querySelector('.cb-approval-item-amount');
			if (total && amount) {
				amount.textContent = total.textContent;
			}
		});
	},

	/** Idempotent (tomselect.enhance leaves an enhanced select alone). */
	initSelectsEach() {
		document.querySelectorAll(COMPANIES).forEach((select) => tomselect.enhance(select));
		document.querySelectorAll(FILTERS).forEach((select) => tomselect.enhance(select, { allowEmptyOption: true }));
	},

};
