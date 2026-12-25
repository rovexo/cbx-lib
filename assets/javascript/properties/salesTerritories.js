/**
 * @module configbox/properties/salesTerritories
 *
 * The Kenedo "salesterritories" property (external/kenedo/properties/salesterritories.php): a sales
 * partner's territories inside the company form.
 *
 * Assigning and removing a territory changes the form only - every chip carries a hidden input, so
 * the set is stored when the company is saved and Cancel leaves it as it was. What the set shares
 * with other sales partners is asked from the server each time it changes (the companies
 * controller's `territoryOverlaps` task) and said above the chips; an overlap never blocks.
 *
 * Everything is delegated from the document: the form comes and goes with the admin's navigation.
 * Names of countries and regions are written with textContent.
 */
define(['configbox/tomselect'], function(tomselect) {

	"use strict";

	let bound = false;

	/**
	 * @param {string} tag
	 * @param {string} className
	 * @param {string} [text]
	 * @returns {HTMLElement}
	 */
	const el = (tag, className, text) => {
		const node = document.createElement(tag);
		node.className = className;
		if (text !== undefined) {
			node.textContent = text;
		}
		return node;
	};

	/**
	 * @param {string} url
	 * @param {string} query
	 * @returns {string}
	 */
	const withQuery = (url, query) => `${url}${url.includes('?') ? '&' : '?'}${query}`;

	/**
	 * @param {HTMLElement} root the property's .cb-sales-partner-territories
	 * @returns {{code: string, country: string, region: string, label: string, overlapping: boolean}[]}
	 */
	const readTerritories = (root) => Array.from(root.querySelectorAll('.cb-territory-chip')).map((chip) => ({
		code: chip.dataset.code,
		country: chip.dataset.country,
		region: chip.dataset.region,
		label: chip.querySelector('.cb-territory-label').textContent,
		overlapping: chip.classList.contains('cb-territory-overlapping'),
	}));

	/**
	 * @param {HTMLElement} root
	 * @param {{code: string, country: string, region: string, label: string, overlapping: boolean}[]} territories
	 */
	const renderTerritories = (root, territories) => {

		const list = root.querySelector('.cb-territory-list');
		list.textContent = '';

		territories.forEach((territory) => {

			const chip = el('span', `cb-territory-chip${territory.overlapping ? ' cb-territory-overlapping' : ''}`);
			chip.dataset.code = territory.code;
			chip.dataset.country = territory.country;
			chip.dataset.region = territory.region;

			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = `${root.dataset.name}[]`;
			input.value = territory.code;
			chip.appendChild(input);

			if (territory.overlapping) {
				const mark = el('span', 'cb-territory-overlap-mark', '⚠');
				mark.setAttribute('aria-hidden', 'true');
				chip.appendChild(mark);
			}

			chip.appendChild(el('span', 'cb-territory-label', territory.label));

			const remove = el('button', 'cb-remove-territory', '×');
			remove.type = 'button';
			remove.title = root.dataset.textRemove;
			remove.setAttribute('aria-label', `${root.dataset.textRemove}: ${territory.label}`);
			chip.appendChild(remove);

			list.appendChild(chip);
		});

		root.querySelector('.cb-no-territories').hidden = (territories.length > 0);
	};

	/**
	 * @param {HTMLElement} root
	 * @param {string[]} warnings
	 */
	const renderWarnings = (root, warnings) => {

		const box = root.querySelector('.cb-territory-warnings');
		box.textContent = '';

		warnings.forEach((warning) => {
			const alert = el('div', 'alert alert-warning py-2 px-3 mb-2 cb-territory-warning', `⚠ ${warning}`);
			alert.setAttribute('role', 'status');
			box.appendChild(alert);
		});
	};

	/**
	 * @param {HTMLElement} root
	 * @param {boolean} busy
	 */
	const setBusy = (root, busy) => {
		const button = root.querySelector('.cb-add-territory');
		button.classList.toggle('cb-busy', busy);
		button.querySelector('.spinner-border').classList.toggle('d-none', !busy);
		button.disabled = busy || !root.querySelector('select.cb-territory-country').value;
		root.classList.toggle('cb-territories-checking', busy);
	};

	/**
	 * The set changed: show it at once, then ask the server how it reads (names, order) and what it
	 * shares with other partners. Without an answer the set stands as it was put together here.
	 *
	 * @param {HTMLElement} root
	 * @param {{code: string, country: string, region: string, label: string, overlapping: boolean}[]} territories
	 */
	const applyTerritories = async (root, territories) => {

		renderTerritories(root, territories);
		root.querySelector('.cb-territory-unsaved').hidden = false;
		root.dataset.pending = String((parseInt(root.dataset.pending, 10) || 0) + 1);

		const request = root.dataset.pending;
		const data = new FormData();
		data.append('partner_id', root.dataset.partnerId);
		data.append('codes', territories.map((territory) => territory.code).join(','));

		setBusy(root, true);

		let result = null;

		try {
			const response = await fetch(root.dataset.urlOverlaps, { method: 'POST', body: data, credentials: 'same-origin' });
			result = response.ok ? await response.json() : null;
		}
		catch (error) {
			result = null;
		}

		// An answer that was overtaken by a later change is dropped.
		if (request !== root.dataset.pending || !root.isConnected) {
			return;
		}

		setBusy(root, false);

		if (result && Array.isArray(result.territories) && Array.isArray(result.warnings)) {

			renderTerritories(root, result.territories.map((territory) => ({
				code: String(territory.code),
				country: String(territory.country_code),
				region: String(territory.region_code),
				label: String(territory.label),
				overlapping: !!territory.overlapping,
			})));

			renderWarnings(root, result.warnings.map(String));
		}

		root.classList.add('cb-territories-checked');
	};

	/**
	 * A country's states and provinces are fetched when the country is chosen.
	 *
	 * @param {HTMLElement} root
	 */
	const loadRegions = async (root) => {

		const country = root.querySelector('select.cb-territory-country');
		const region = root.querySelector('select.cb-territory-region');
		const button = root.querySelector('.cb-add-territory');

		region.replaceChildren(new Option(region.dataset.labelAll, ''));
		// The form of a new company makes searchable lists of its selects.
		tomselect.refresh(region);
		button.disabled = !country.value;

		if (!country.value) {
			return;
		}

		const chosen = country.value;
		// Only the latest request fills the list: two for the same country would each add its states.
		const request = String(Date.now()) + Math.random();
		root.dataset.regionsRequest = request;
		region.disabled = true;

		try {
			const response = await fetch(withQuery(root.dataset.urlRegions, `country=${encodeURIComponent(chosen)}`), { credentials: 'same-origin' });
			const regions = response.ok ? await response.json() : {};

			if (root.dataset.regionsRequest !== request) {
				return;
			}

			if (country.value === chosen) {
				Object.keys(regions).forEach((code) => region.add(new Option(regions[code], code)));
			}
		}
		catch (error) {
			// Without the list the whole country can still be assigned.
		}

		region.disabled = false;
		tomselect.refresh(region);
	};

	/**
	 * @param {HTMLElement} root
	 */
	const addChosen = (root) => {

		const country = root.querySelector('select.cb-territory-country');
		const region = root.querySelector('select.cb-territory-region');

		if (!country.value) {
			country.focus();
			return;
		}

		const code = region.value || country.value;
		const territories = readTerritories(root);
		const countryName = country.options[country.selectedIndex].textContent;

		if (!territories.some((territory) => territory.code === code)) {
			territories.push({
				code: code,
				country: country.value,
				region: region.value,
				label: region.value ? `${region.options[region.selectedIndex].textContent}, ${countryName}` : countryName,
				overlapping: false,
			});
		}

		// Ready for the next one: the country stays (several states of one country are the usual case).
		region.value = '';
		tomselect.refresh(region);

		applyTerritories(root, territories);
	};

	const module = {

		/** Per form: nothing to set up - the chips and the picker are rendered by the server. */
		initEach: function() {
			document.querySelectorAll('.cb-sales-partner-territories').forEach((root) => root.classList.add('cb-territories-ready'));
		},

		initOnce: function() {

			if (bound) {
				return;
			}

			bound = true;

			document.addEventListener('change', (event) => {
				if (event.target.matches && event.target.matches('.cb-sales-partner-territories .cb-territory-country')) {
					loadRegions(event.target.closest('.cb-sales-partner-territories'));
				}
			});

			document.addEventListener('click', (event) => {

				if (!event.target.closest) {
					return;
				}

				const add = event.target.closest('.cb-sales-partner-territories .cb-add-territory');
				const remove = event.target.closest('.cb-sales-partner-territories .cb-remove-territory');

				if (add) {
					event.preventDefault();
					addChosen(add.closest('.cb-sales-partner-territories'));
				}
				else if (remove) {
					event.preventDefault();
					const root = remove.closest('.cb-sales-partner-territories');
					const code = remove.closest('.cb-territory-chip').dataset.code;
					applyTerritories(root, readTerritories(root).filter((territory) => territory.code !== code));
				}
			});

			// For whoever drives the page (the E2E suite): the picker answers clicks from here on.
			document.documentElement.classList.add('cb-sales-territories-ready');
		},

	};

	return module;

});
