/**
 * @module configbox/adminDispatch
 *
 * The back office's Dispatch: ticking orders and parcels, packing with a scanner, and the price of the label.
 *
 * Handlers are delegated from the document, so they survive a part being drawn again.
 *
 * Event (bubbling): cbPackScanned on the item's row, detail {code, scanned, pieces}
 */
import cbj from 'cbj';
import tomselect from 'configbox/tomselect';

/**
 * @exports configbox/adminDispatch
 */
const module = {

	initOnce: function() {

		cbj(document).on('change', '[data-cb-dispatch-all]', function() {
			this.closest('form').querySelectorAll('[data-cb-dispatch-one]').forEach((box) => {
				box.checked = this.checked;
			});
			module.showSelection(this.closest('form'));
		});
		cbj(document).on('change', '[data-cb-dispatch-one]', function() {
			module.showSelection(this.closest('form'));
		});
		cbj(document).on('change', '[data-cb-dispatch-filter]', function() {
			this.form.requestSubmit();
		});

		cbj(document).on('submit', 'form[data-cb-dispatch-confirm]', function(event) {
			if (!window.confirm(this.dataset.cbDispatchConfirm)) {
				event.preventDefault();
				event.stopImmediatePropagation();
			}
		});
		// After every other handler, so that a form somebody stopped does not look busy
		document.addEventListener('submit', module.onSubmit);
		// Back from the next page the browser may show this one as it was left
		window.addEventListener('pageshow', module.stopBusy);

		// Packing
		cbj(document).on('change', '[data-cb-pack-move]', function() {
			if (this.value !== '') {
				this.form.requestSubmit(this.form.querySelector('button[value="save"]'));
			}
		});
		cbj(document).on('keydown', '[data-cb-pack-scan]', function(event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				module.scan(this);
			}
		});
		// Enter in a field would press the form's first button, which removes a parcel
		cbj(document).on('keydown', '[data-cb-pack-form] input:not([data-cb-pack-scan])', function(event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				this.form.requestSubmit(this.form.querySelector('button[value="save"]'));
			}
		});
		cbj(document).on('input change', '[data-cb-pack-measure], [data-cb-pack-pieces]', module.askForNewPrice);
		cbj(document).on('change', '[data-cb-pack-service]', function() {
			module.showPrice(this);
		});

		// Another time needs another offer
		cbj(document).on('change', '[data-cb-pickup-field]', function() {
			const panel = this.closest('[data-cb-dispatch-pickup]');
			panel.querySelector('[data-cb-pickup-book]')?.remove();
			panel.querySelector('[data-cb-pickup-offer]').hidden = false;
		});

		document.querySelectorAll('[data-cb-dispatch-search], [data-cb-dispatch-filter]').forEach((select) => {
			if (select.options.length > 10) {
				tomselect.enhance(select, { allowEmptyOption: true });
			}
		});
		const service = document.querySelector('[data-cb-pack-service]');
		if (service && service.options.length > 10) {
			tomselect.enhance(service);
		}
		document.querySelectorAll('[data-cb-dispatch-form]').forEach(module.showSelection);
	},

	/**
	 * The bar with the actions is there while something is ticked.
	 * @param {HTMLFormElement} form
	 */
	showSelection: function(form) {
		const boxes = Array.from(form.querySelectorAll('[data-cb-dispatch-one]'));
		const ticked = boxes.filter((box) => box.checked).length;
		const all = form.querySelector('[data-cb-dispatch-all]');
		if (all) {
			all.checked = ticked > 0 && ticked === boxes.length;
			all.indeterminate = ticked > 0 && ticked < boxes.length;
		}
		const bar = form.querySelector('[data-cb-dispatch-selection]');
		if (bar) {
			const count = bar.querySelector('[data-cb-dispatch-count]');
			bar.hidden = ticked === 0;
			count.textContent = (ticked === 1) ? count.dataset.one : count.dataset.many.replace('%s', String(ticked));
		}
	},

	/**
	 * Shows that the pressed button works, and keeps a second press from sending the form again.
	 * @param {SubmitEvent} event
	 */
	onSubmit: function(event) {
		const button = event.submitter;
		if (event.defaultPrevented || !button || !button.matches('[data-cb-dispatch-busy]')) {
			return;
		}
		if (button.classList.contains('cb-busy')) {
			event.preventDefault();
			return;
		}
		button.classList.add('cb-busy');
		button.setAttribute('aria-busy', 'true');
	},

	stopBusy: function() {
		document.querySelectorAll('[data-cb-dispatch-busy].cb-busy').forEach((button) => {
			button.classList.remove('cb-busy');
			button.removeAttribute('aria-busy');
		});
	},

	/**
	 * One piece of what the scanner read is there. Counted on the screen only: it is a check, not a record.
	 * @param {HTMLInputElement} field
	 */
	scan: function(field) {
		const code = field.value.trim();
		field.value = '';
		if (code === '') {
			return;
		}
		const result = document.querySelector('[data-cb-pack-scan-result]');
		const wanted = code.toLowerCase();
		const rows = Array.from(document.querySelectorAll('[data-cb-pack-item]')).filter((row) => {
			return JSON.parse(row.dataset.cbPackCodes).some((known) => known.toLowerCase() === wanted);
		});
		const row = rows.find((candidate) => module.getScanned(candidate) < module.getPieces(candidate));
		result.classList.toggle('is-problem', !row);
		if (!row) {
			result.textContent = ((rows.length > 0) ? result.dataset.enough : result.dataset.unknown).replace('%s', code);
			return;
		}
		const scanned = module.getScanned(row) + 1;
		const pieces = module.getPieces(row);
		const badge = row.querySelector('[data-cb-pack-scanned]');
		row.dataset.scanned = String(scanned);
		row.classList.toggle('cb-pack-scanned-all', scanned >= pieces);
		badge.hidden = false;
		badge.classList.toggle('bg-success-subtle', scanned >= pieces);
		badge.classList.toggle('text-success-emphasis', scanned >= pieces);
		badge.textContent = badge.dataset.text.replace('%1$s', String(scanned)).replace('%2$s', String(pieces));
		result.textContent = code + ': ' + badge.textContent;
		row.dispatchEvent(new CustomEvent('cbPackScanned', { bubbles: true, detail: { code, scanned, pieces } }));
	},

	getScanned: function(row) {
		return Number(row.dataset.scanned ?? 0);
	},

	getPieces: function(row) {
		return Number(row.querySelector('[data-cb-pack-pieces]').value);
	},

	/** The price on the button is for the parcels as they were: changed ones are priced again first */
	askForNewPrice: function() {
		const buy = document.querySelector('[data-cb-pack-buy]');
		const again = document.querySelector('[data-cb-pack-reprice]');
		if (buy && again) {
			buy.hidden = true;
			again.hidden = false;
		}
	},

	/**
	 * @param {HTMLSelectElement} select
	 */
	showPrice: function(select) {
		const option = select.selectedOptions[0];
		const card = select.closest('[data-cb-pack-label]');
		const buy = card.querySelector('[data-cb-pack-buy]');
		card.querySelector('[data-cb-pack-price]').value = option.dataset.price;
		card.querySelector('[data-cb-pack-money]').textContent = option.dataset.money;
		card.querySelector('[data-cb-pack-account]').textContent = option.dataset.account;
		buy.querySelector('.cb-idle').textContent = buy.dataset.text.replace('%s', option.dataset.money);
	},

};

export default module;
