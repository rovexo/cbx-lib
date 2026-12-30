/**
 * @module configbox/adminCarriers
 *
 * The form of a carrier account, "Try it" ([data-cb-carrier-try], property template carriertry): asks the carrier for
 * one parcel with the settings as they are typed and lists its services. The ticks write the codes of the services
 * buyers can choose into the field `services`; an empty field offers every service.
 *
 * Handlers are delegated from the document, so they survive the form being drawn again after a save.
 *
 * Event (bubbling): cbCarrierTried on [data-cb-carrier-try], detail {ok, message, rates}
 */
import cbj from 'cbj';
import disclosure from 'configbox/disclosure';
import server from 'configbox/server';

const TRY = '[data-cb-carrier-try]';

/**
 * @exports configbox/adminCarriers
 */
const module = {

	initOnce: function() {

		cbj(document).on('click', '[data-cb-carrier-try-run]', function() {
			module.run(this.closest(TRY));
		});

		// Enter would send the whole form
		cbj(document).on('keydown', TRY + ' input', function(event) {
			if (event.key === 'Enter') {
				event.preventDefault();
				module.run(this.closest(TRY));
			}
		});

		cbj(document).on('click', '.cb-carrier-codes-toggle', function() {
			disclosure.toggle(this);
		});

		cbj(document).on('change', '[data-cb-carrier-service]', function() {
			module.takeTicks(this.closest(TRY));
		});

		cbj(document).on('input', TRY + ' textarea[name="services"]', function() {
			const box = this.closest(TRY);
			module.showTicks(box);
			module.showState(box);
		});

		// Another carrier: what the first one answered is not about it, nor are its codes
		cbj(document).on('change', 'select[name="module_key"]', function() {
			const box = this.closest('form')?.querySelector(TRY);
			if (box) {
				module.showAnswer(box, null);
				box.querySelector('textarea[name="services"]').value = '';
				module.showState(box);
			}
		});

		cbj(document).on('cbViewInjected', () => module.showStates());
		module.showStates();
	},

	showStates: function() {
		document.querySelectorAll(TRY).forEach((box) => module.showState(box));
	},

	/**
	 * @param {HTMLElement} box
	 * @returns {string[]}
	 */
	getCodes: function(box) {
		return box.querySelector('textarea[name="services"]').value.split(/[\r\n]+/).map((code) => code.trim()).filter((code) => code !== '');
	},

	/**
	 * @param {HTMLElement} box
	 * @returns {Object} The account and the parcel as they are typed. A secret that is stored and not replaced is a
	 *                   disabled input and is not sent: the server takes the stored one
	 */
	readForm: function(box) {

		const form = box.closest('form');
		const value = (name) => {
			const fields = Array.from(form.querySelectorAll(`[name="${name}"]`));
			const radio = fields.find((field) => field.type === 'radio');
			return (radio ? fields.find((field) => field.checked) : fields[fields.length - 1])?.value ?? '';
		};
		const moduleKey = value('module_key');
		const prefix = `carriersetting_${moduleKey}_`;
		const settings = {};

		form.querySelectorAll(`[name^="${prefix}"]`).forEach((field) => {
			if (!field.disabled && (field.type !== 'radio' || field.checked)) {
				settings[field.name.slice(prefix.length)] = field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value;
			}
		});

		return {
			account_id: value('id'),
			module_key: moduleKey,
			settings: JSON.stringify(settings),
			is_test: value('is_test'),
			markup_percent: value('markup_percent'),
			markup_fixed: value('markup_fixed'),
			country_id: box.querySelector('[data-cb-carrier-try-country]').value,
			zipcode: box.querySelector('[data-cb-carrier-try-zipcode]').value,
			city: box.querySelector('[data-cb-carrier-try-city]').value,
			weight: box.querySelector('[data-cb-carrier-try-weight]').value,
			cb_form_token: server.config.formToken
		};
	},

	/**
	 * @param {HTMLElement} box
	 */
	run: async function(box) {

		const button = box.querySelector('[data-cb-carrier-try-run]');

		if (button.disabled) {
			return;
		}

		button.disabled = true;
		button.classList.add('cb-busy');
		module.showAnswer(box, null);

		let response = {ok: false, errors: []};
		try {
			response = await server.request('admincarrieraccounts', 'tryCarrier', module.readForm(box));
		}
		catch (error) {
			window.console.error(error);
		}

		button.disabled = false;
		button.classList.remove('cb-busy');

		const answer = response.ok ? response.data : {ok: false, message: response.errors?.join(' ') || box.dataset.textFailed, rates: []};

		module.showAnswer(box, answer);
		box.dispatchEvent(new CustomEvent('cbCarrierTried', {bubbles: true, detail: answer}));
	},

	/**
	 * @param {HTMLElement} box
	 * @param {{ok: boolean, message: string, rates: Object[]}|null} answer null: nothing asked
	 */
	showAnswer: function(box, answer) {

		const message = box.querySelector('[data-cb-carrier-try-message]');
		const rates = answer?.rates ?? [];

		message.replaceChildren();
		if (answer) {
			const line = document.createElement('div');
			line.className = `alert alert-${answer.ok ? 'success' : 'warning'}`;
			line.textContent = answer.message;
			message.append(line);
		}

		box.querySelector('[data-cb-carrier-try-rates]').replaceChildren(...rates.map((rate, index) => module.createRow(box, rate, index)));
		box.querySelector('[data-cb-carrier-try-result]').hidden = rates.length === 0;
		module.showTicks(box);
	},

	/**
	 * @param {HTMLElement} box
	 * @param {{service: string, title: string, carrier: string, days: number|null, price: string, sells: string}} rate
	 * @param {number} index
	 * @returns {HTMLTableRowElement}
	 */
	createRow: function(box, rate, index) {

		const row = document.createElement('tr');
		const service = document.createElement('td');
		const check = document.createElement('div');
		const input = document.createElement('input');
		const label = document.createElement('label');

		check.className = 'form-check';
		input.type = 'checkbox';
		input.className = 'form-check-input';
		input.id = `cb-carrier-service-${index}`;
		input.value = rate.service;
		input.dataset.cbCarrierService = '';
		label.className = 'form-check-label';
		label.htmlFor = input.id;
		label.textContent = rate.title;
		check.append(input, label);
		service.append(check);
		row.append(service);

		let days = '';
		if (rate.days !== null) {
			days = rate.days === 1 ? box.dataset.textDay : box.dataset.textDays.replace('%s', String(rate.days));
		}

		[rate.carrier, days, rate.price, rate.sells].forEach((text) => {
			const cell = document.createElement('td');
			cell.textContent = text;
			row.append(cell);
		});

		return row;
	},

	/**
	 * The ticks as the field says.
	 *
	 * @param {HTMLElement} box
	 */
	showTicks: function(box) {
		const codes = module.getCodes(box);
		box.querySelectorAll('[data-cb-carrier-service]').forEach((input) => {
			input.checked = codes.length === 0 || codes.includes(input.value);
		});
	},

	/**
	 * The field as the ticks say. Codes of services this address does not have stay.
	 *
	 * @param {HTMLElement} box
	 */
	takeTicks: function(box) {

		const inputs = Array.from(box.querySelectorAll('[data-cb-carrier-service]'));
		const shown = inputs.map((input) => input.value);
		const ticked = inputs.filter((input) => input.checked).map((input) => input.value);
		const others = module.getCodes(box).filter((code) => !shown.includes(code));

		// Everything ticked and no code besides: every service again, also those of other addresses
		const all = ticked.length === shown.length && others.length === 0;
		// None at all would read as "every service", so the last tick stays
		if (ticked.length + others.length === 0) {
			module.showTicks(box);
			return;
		}

		box.querySelector('textarea[name="services"]').value = all ? '' : [...new Set([...others, ...ticked])].join('\n');
		module.showState(box);
	},

	/**
	 * @param {HTMLElement} box
	 */
	showState: function(box) {
		const count = module.getCodes(box).length;
		box.querySelector('[data-cb-carrier-services-state]').textContent = count === 0 ? box.dataset.textAll : box.dataset.textSome.replace('%s', String(count));
	}

};

export default module;
