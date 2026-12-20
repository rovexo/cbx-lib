/**
 * @module configbox/salesPartnerMap
 *
 * The sales partner map: the world, who sells where, and what was ordered and quoted there.
 *
 * The outlines are pre-projected SVG path data (assets/geo/world.json, and one file per country with
 * its states / provinces under assets/geo/regions/ - built from Natural Earth, see
 * build/build-map-outlines.py). So there is no projection maths and no mapping library here: the map
 * is an <svg> whose viewBox is moved for zoom and pan.
 *
 * Who sells where comes with the page (ConfigboxCommerce2Territory::getMapData()). The figures belong
 * to a period (getFigures()): those of the opening period come with the page too, another period is
 * fetched. Each figure record carries the period before (`prev`) and a trend line (`series`).
 *
 * Four things can be chosen, independently:
 *   mode    what the colours say - territories (each partner its own colour, ten in a fixed order,
 *           further partners share a neutral one; hatched where partners overlap), value through
 *           partners, value of the store's own sales (both light to dark), or the trend against the period
 *           before (red - blue - green)
 *   level   what a click selects - a country, a state, or the whole territory of the partner there
 *   doc     which documents the figures count - orders or quotes
 *   period  the time span of the figures
 *
 * Partners can be highlighted: hovering one (in the legend, the panel, or on the map when selecting
 * by partner territory) dims everything else for the moment; its checkbox keeps it highlighted, so
 * several can be looked at together.
 */
define(['cbj', 'kenedo', 'configbox/periodPicker', 'configbox/server'], function(cbj, kenedo, periodPicker, server) {

	"use strict";

	const SVG_NS = 'http://www.w3.org/2000/svg';
	/** The partner colours the stylesheet brings, for when it has not loaded yet (see seriesCount()). */
	const SERIES = 10;
	const STEPS = 5;
	const MAX_ZOOM = 60;

	// Below this width of the map a world-wide strip is too flat to hit anything in: the map gets
	// taller and shows a part of the world, the rest is a swipe away.
	const NARROW_WIDTH = 640;
	const NARROW_RATIO = 1.25;
	/** More partners than this, and the legend folds into a list that opens on demand. */
	const LEGEND_INLINE = 8;
	/** How many partners the overview lists before "show all". */
	const OVERVIEW_PARTNERS = 8;
	/** How many places a partner's panel lists before "show all". */
	const PARTNER_PLACES = 10;
	const NO_TERRITORY = { partners: [], regions: {} };

	/**
	 * One map on the page.
	 */
	class PartnerMap {

		/**
		 * @param {HTMLElement} root .cb-partner-map
		 */
		constructor(root) {

			this.root = root;
			this.data = JSON.parse(root.querySelector('.cb-partner-map-data').textContent);
			this.texts = this.data.texts;
			this.figures = this.data.figures;
			this.svg = root.querySelector('.cb-map-svg');
			this.layerCountries = root.querySelector('.cb-map-countries');
			this.layerRegions = root.querySelector('.cb-map-regions');
			this.layerSelection = document.createElementNS(SVG_NS, 'g');
			this.layerSelection.setAttribute('class', 'cb-map-selection');
			this.layerRegions.after(this.layerSelection);
			this.tooltip = root.querySelector('.cb-map-tooltip');
			this.panel = root.querySelector('.cb-map-panel-body');
			this.legend = root.querySelector('.cb-map-legend');
			this.stage = root.querySelector('.cb-map-stage');

			// What the page asked to show first (data-mode: the dashboard opens on the trend).
			this.mode = root.dataset.mode || 'territories';
			this.level = 'country';
			this.doc = 'orders';
			/** null | {type: 'place', country, region} | {type: 'partner', id} */
			this.selected = null;
			/** Partner ids whose territory stays highlighted. */
			this.pinned = new Set();
			/** The partner hovered in the legend or panel, and the one hovered on the map. */
			this.hoverList = 0;
			this.hoverMap = 0;
			this.legendOpen = false;
			this.showAllPartners = false;

			this.world = null;
			/** country code => Promise of its regions file */
			this.regionFiles = {};
			/** country code => true once ALL its regions are drawn (not only the assigned ones) */
			this.regionsShown = {};
			this.animation = 0;

			/** partner id => number of its colour, 0 for the shared one */
			this.slots = {};

			const locale = document.documentElement.lang || 'en';
			try {
				this.money = new Intl.NumberFormat(locale, { style: 'currency', currency: this.data.currency, maximumFractionDigits: 0 });
			}
			catch (error) {
				this.money = new Intl.NumberFormat('en', { style: 'currency', currency: this.data.currency, maximumFractionDigits: 0 });
			}
		}

		async start() {

			try {
				const response = await fetch(this.root.dataset.urlWorld, { credentials: 'same-origin' });
				if (!response.ok) {
					throw new Error(`HTTP ${response.status}`);
				}
				this.world = await response.json();
			}
			catch (error) {
				this.root.querySelector('.cb-map-loading').textContent = this.texts.loadFailed;
				return;
			}

			this.assignColours();

			// Antarctica is not drawn, so the canvas ends below Cape Horn rather than at the pole.
			this.full = { x: 0, y: 0, w: this.world.width, h: Math.min(this.world.height, this.world.width * 0.43) };
			this.layout();
			this.view = await this.startView();
			this.applyView();

			this.drawCountries();
			this.bind();
			this.refresh();

			// The settings open in a dialog; switching territories on there changes this whole page.
			const settings = this.root.parentNode.querySelector('.cb-map-open-settings');

			if (settings) {
				settings.addEventListener('click', () => { this.settingsOpened = true; });
				document.addEventListener('hidden.bs.modal', (event) => {
					if (this.settingsOpened && event.target.classList.contains('cb-iframe-modal')) {
						window.location.reload();
					}
				});
			}

			this.root.querySelector('.cb-map-loading').remove();
			this.root.classList.add('cb-map-ready');

			// Regions somebody is assigned to are part of the picture at any zoom.
			const withRegions = Object.keys(this.data.countries).filter((code) => Object.keys(this.data.countries[code].regions || {}).length > 0);
			await Promise.all(withRegions.map((code) => this.drawRegions(code, false)));
			this.paint();
			this.root.classList.add('cb-map-regions-ready');

			// Opened for one partner (from its record): that one is selected and in view.
			if (this.data.selectPartner) {
				await this.selectPartner(this.data.selectPartner);
			}
		}

		/**
		 * Colour follows the partner, not its rank: colours go to the partners that hold territory, in
		 * id order, and stay with them whatever is filtered, selected or assigned later. One that holds
		 * territory for the first time gets the next free colour; when there is none left, the shared one.
		 */
		assignColours() {

			const taken = new Set(Object.values(this.slots));
			const count = this.seriesCount();

			this.partnerIds()
				.filter((id) => this.data.partners[id].territories > 0 && this.slots[id] === undefined)
				.sort((a, b) => a - b)
				.forEach((id) => {

					let slot = 1;
					while (taken.has(slot)) {
						slot++;
					}

					this.slots[id] = (slot <= count) ? slot : 0;
					taken.add(this.slots[id]);
				});
		}

		/**
		 * @returns {number} how many partner colours there are: the tokens --cbm-series-1, -2 ... without a
		 *          gap. A store's custom.css can add more, or end the row early with `initial`.
		 */
		seriesCount() {

			const style = getComputedStyle(this.root);
			let count = 0;

			while (style.getPropertyValue(`--cbm-series-${count + 1}`).trim() !== '') {
				count++;
			}

			return count || SERIES;
		}

		/**
		 * Asks again who sells where - after a territory was assigned here, or a company was changed
		 * in its dialog - and draws what changed. What is selected stays selected.
		 */
		async reloadData() {

			let fresh = null;

			try {
				const response = await fetch(this.root.dataset.urlData, { credentials: 'same-origin' });
				fresh = response.ok ? await response.json() : null;
			}
			catch (error) {
				fresh = null;
			}

			if (!fresh || !fresh.partners || !fresh.countries) {
				return;
			}

			['partners', 'countries', 'regionNames', 'overlaps'].forEach((key) => {
				if (fresh[key] !== undefined) {
					// An empty list comes as [] - these are looked up by key.
					this.data[key] = (Array.isArray(fresh[key]) && key !== 'overlaps') ? {} : fresh[key];
				}
			});

			this.assignColours();

			if (this.selected && this.selected.type === 'partner' && !this.data.partners[this.selected.id]) {
				this.selected = null;
			}

			const withRegions = Object.keys(this.data.countries).filter((code) => Object.keys(this.data.countries[code].regions || {}).length > 0);
			await Promise.all(withRegions.map((code) => this.drawRegions(code, false)));

			this.refresh();
		}

		/**
		 * The form that assigns a sales partner to the place the panel shows.
		 *
		 * @param {string} countryCode
		 * @param {string} regionCode '' for the whole country
		 * @param {number[]} assigned the partners that hold this very place already
		 * @returns {HTMLElement}
		 */
		assignBlock(countryCode, regionCode, assigned) {

			const block = this.el('div', 'cb-map-assign');

			const open = this.el('button', 'btn btn-sm btn-outline-primary cb-map-assign-open', this.texts.assignHere);
			open.type = 'button';
			block.appendChild(open);

			const form = this.el('form', 'cb-map-assign-form');
			form.hidden = true;

			const id = `cb-map-assign-${countryCode}-${regionCode || 'all'}`;
			const label = this.el('label', 'form-label small mb-1', this.texts.assignTo.replace('%s', this.placeLabel(countryCode, regionCode)));
			label.htmlFor = id;
			form.appendChild(label);

			const select = this.el('select', 'form-select form-select-sm cb-map-assign-partner');
			select.id = id;
			select.required = true;
			select.add(new Option(this.texts.assignChoose, ''));

			this.partnerIds()
				.filter((partnerId) => assigned.indexOf(partnerId) === -1)
				.sort((a, b) => this.data.partners[a].name.localeCompare(this.data.partners[b].name))
				.forEach((partnerId) => {
					const partner = this.data.partners[partnerId];
					const text = (partner.status !== 'approved') ? `${partner.name} (${partner.statusLabel})` : partner.name;
					select.add(new Option(text, String(partnerId)));
				});

			form.appendChild(select);

			if (select.options.length === 1) {
				open.disabled = true;
				open.title = this.texts.assignNobody;
			}

			const error = this.el('div', 'alert alert-danger py-2 px-3 small mt-2 mb-0 cb-map-assign-error');
			error.setAttribute('role', 'alert');
			error.hidden = true;

			const buttons = this.el('div', 'd-flex gap-2 mt-2');
			const go = this.el('button', 'btn btn-sm btn-primary cb-map-assign-go', this.texts.assignGo);
			go.type = 'submit';
			const cancel = this.el('button', 'btn btn-sm btn-outline-secondary cb-map-assign-cancel', this.texts.cancel);
			cancel.type = 'button';
			buttons.appendChild(go);
			buttons.appendChild(cancel);
			form.appendChild(buttons);
			form.appendChild(error);
			block.appendChild(form);

			open.addEventListener('click', () => {
				open.hidden = true;
				form.hidden = false;
				select.focus();
			});

			cancel.addEventListener('click', () => {
				form.hidden = true;
				open.hidden = false;
				error.hidden = true;
			});

			form.addEventListener('submit', async (event) => {

				event.preventDefault();

				if (!select.value) {
					return;
				}

				error.hidden = true;
				go.disabled = true;

				const spinner = this.el('span', 'spinner-border spinner-border-sm me-1');
				spinner.setAttribute('aria-hidden', 'true');
				go.prepend(spinner);

				const data = new FormData();
				data.append('partner_id', select.value);
				data.append('country_code', countryCode);
				data.append('region_code', regionCode || '');

				let result = null;

				try {
					const response = await fetch(this.root.dataset.urlAssign, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-CB-Form-Token': server.config.formToken || '' } });
					result = response.ok ? await response.json() : null;
				}
				catch (failure) {
					result = null;
				}

				if (result && result.success === true) {
					// The panel is drawn again with the partner in it.
					await this.reloadData();
					return;
				}

				spinner.remove();
				go.disabled = false;
				error.textContent = (result && result.message) ? result.message : this.texts.assignFailed;
				error.hidden = false;
			});

			return block;
		}

		/**
		 * Opens a company's record in a dialog over the map; what was changed there is on the map
		 * once the dialog closes.
		 *
		 * @param {number} id
		 */
		editCompany(id) {

			kenedo.openDetailsFormModal(null, null, 'companies', 'edit', id);

			const modal = document.querySelector('.intra-list-modal');

			if (!modal || modal.dataset.mapWatches) {
				return;
			}

			// Bootstrap 5 dispatches native events; the dialog element is reused, so one listener does.
			modal.dataset.mapWatches = '1';
			modal.addEventListener('hidden.bs.modal', () => {
				if (document.body.contains(this.root)) {
					this.reloadData();
				}
			});
		}

		/**
		 * @param {number} id
		 * @param {string} className
		 * @param {string} text
		 * @returns {HTMLAnchorElement} a link that opens the company's record over the map
		 */
		companyLink(id, className, text) {

			const link = this.el('a', className, text);
			link.href = this.data.partners[id].url;

			if (this.data.inDialog) {
				// The dialog is a frame of its own: the company opens in the page around it.
				link.target = '_top';
			}
			else {
				// Over the map, not instead of it.
				link.addEventListener('click', (event) => {
					event.preventDefault();
					this.editCompany(id);
				});
			}

			return link;
		}

		/** Everything that depends on the figures, the mode, the level or the documents counted. */
		refresh() {

			const trend = this.root.querySelector('.cb-map-mode[data-mode="trend"]');
			trend.disabled = !this.figures.hasPrevious;
			trend.title = this.figures.hasPrevious ? '' : this.texts.noComparison;

			if (this.mode === 'trend' && !this.figures.hasPrevious) {
				this.mode = 'territories';
				this.press('.cb-map-mode', 'mode', this.mode);
			}

			this.markFocusable();
			this.paint();
			this.renderLegend();
			this.renderPanel();
			this.renderTable();
		}

		// ---------------------------------------------------------------------------------------
		// Data
		// ---------------------------------------------------------------------------------------

		/** @returns {number[]} */
		partnerIds() {
			return Object.keys(this.data.partners).map((id) => parseInt(id, 10));
		}

		/**
		 * @param {string} code country
		 * @returns {{partners: number[], regions: Object}} who is assigned there
		 */
		territory(code) {
			return this.data.countries[code] || NO_TERRITORY;
		}

		/**
		 * @param {string} countryCode
		 * @param {string} regionCode
		 * @returns {number[]} the partners responsible for a place: a region's own, then the country's
		 */
		partnersAt(countryCode, regionCode) {

			const territory = this.territory(countryCode);
			const ids = regionCode ? (territory.regions[regionCode] || []).concat(territory.partners) : territory.partners;

			return ids.filter((id, index, list) => list.indexOf(id) === index);
		}

		/**
		 * @param {string} kind countries | regions | partners
		 * @param {string|number} code
		 * @returns {Object|null} the figure record, when anything was counted there
		 */
		record(kind, code) {
			return (this.figures[kind] || {})[code] || null;
		}

		/** @returns {{pc: string, pn: string, dc: string, dn: string}} the figure keys for the documents counted */
		keys() {
			return (this.doc === 'quotes')
				? { pc: 'partnerQuotes', pn: 'partnerQuoteNet', dc: 'directQuotes', dn: 'directQuoteNet' }
				: { pc: 'partnerOrders', pn: 'partnerNet', dc: 'directOrders', dn: 'directNet' };
		}

		valueKey() {
			return (this.mode === 'direct') ? this.keys().dn : this.keys().pn;
		}

		countKey() {
			return (this.mode === 'direct') ? this.keys().dc : this.keys().pc;
		}

		/**
		 * @param {number} now
		 * @param {number|undefined} before undefined when there is no period before
		 * @returns {number|string|null} the change as a ratio, 'new' when there was nothing before, null when there is nothing to say
		 */
		change(now, before) {

			if (before === undefined || (!now && !before)) {
				return null;
			}

			if (!before) {
				return 'new';
			}

			return (now - before) / before;
		}

		/**
		 * @param {Object|null} record
		 * @returns {number|string|null} how the place's whole value changed against the period before
		 */
		totalChange(record) {

			if (!record || !record.prev) {
				return null;
			}

			const keys = this.keys();

			return this.change((record[keys.pn] || 0) + (record[keys.dn] || 0), (record.prev[keys.pn] || 0) + (record.prev[keys.dn] || 0));
		}

		/**
		 * @param {number|string|null} change
		 * @returns {string} "▲ 12 %", "▼ 8 %", "new" or ''
		 */
		changeText(change) {

			if (change === null) {
				return '';
			}

			if (change === 'new') {
				return `▲ ${this.texts.isNew}`;
			}

			const percent = Math.round(Math.abs(change) * 100);
			const arrow = (percent === 0) ? '→' : ((change > 0) ? '▲' : '▼');

			return `${arrow} ${(percent > 999) ? '>999' : percent} %`;
		}

		countryName(code) {
			return (this.data.countries[code] && this.data.countries[code].name)
				|| (this.data.countryNames[code])
				|| (this.world.countries[code] ? this.world.countries[code].n : code);
		}

		regionName(countryCode, regionCode, fallback) {

			if (!fallback) {
				const path = this.layerRegions.querySelector(`[data-code="${regionCode}"]`);
				fallback = path ? path.dataset.name : '';
			}

			return ((this.data.regionNames[countryCode] || {})[regionCode])
				|| ((this.figures.regionNames[countryCode] || {})[regionCode])
				|| fallback || regionCode;
		}

		placeLabel(countryCode, regionCode) {
			return regionCode ? `${this.regionName(countryCode, regionCode)}, ${this.countryName(countryCode)}` : this.countryName(countryCode);
		}

		/**
		 * @param {number} count
		 * @param {number} net
		 * @returns {string} "12 orders · €34,500"
		 */
		countAndValue(count, net) {
			const one = (this.doc === 'quotes') ? this.texts.quote : this.texts.order;
			const many = (this.doc === 'quotes') ? this.texts.quotes : this.texts.orders;
			return `${count || 0} ${(count === 1) ? one : many} · ${this.money.format(net || 0)}`;
		}

		docWord() {
			return (this.doc === 'quotes') ? this.texts.quotesWord : this.texts.ordersWord;
		}

		// ---------------------------------------------------------------------------------------
		// Drawing
		// ---------------------------------------------------------------------------------------

		drawCountries() {

			const fragment = document.createDocumentFragment();

			Object.keys(this.world.countries).forEach((code) => {

				const path = document.createElementNS(SVG_NS, 'path');
				path.setAttribute('d', this.world.countries[code].d);
				path.setAttribute('class', 'cb-map-country');
				path.dataset.code = code;

				// Disputed or unrecognised areas have no code of their own and cannot be assigned.
				if (code.charAt(0) === '_') {
					path.classList.add('cb-map-unassignable');
				}

				fragment.appendChild(path);
			});

			this.layerCountries.appendChild(fragment);
		}

		/** Countries with partners or figures can be reached with the keyboard - not all 240. */
		markFocusable() {

			this.layerCountries.querySelectorAll('.cb-map-country').forEach((path) => {

				const code = path.dataset.code;

				if (this.data.countries[code] || this.record('countries', code)) {
					path.setAttribute('tabindex', '0');
					path.setAttribute('role', 'button');
					path.setAttribute('aria-label', this.countryName(code));
				}
				else {
					path.removeAttribute('tabindex');
					path.removeAttribute('role');
					path.removeAttribute('aria-label');
				}
			});
		}

		/**
		 * @param {string} code country
		 * @returns {Promise<Object>} region code => {n, d, b}; empty when the country has no file
		 */
		loadRegions(code) {

			if (!this.regionFiles[code]) {

				const country = this.world.countries[code];

				if (!country || !country.r) {
					this.regionFiles[code] = Promise.resolve({});
				}
				else {
					this.regionFiles[code] = fetch(this.root.dataset.urlRegions.replace('__CODE__', code), { credentials: 'same-origin' })
						.then((response) => response.ok ? response.json() : {})
						.catch(() => ({}));
				}
			}

			return this.regionFiles[code];
		}

		/**
		 * Draws a country's regions: only those somebody is assigned to, or all of them.
		 *
		 * @param {string} code
		 * @param {boolean} all
		 */
		async drawRegions(code, all) {

			const regions = await this.loadRegions(code);
			const assigned = this.territory(code).regions;

			Object.keys(regions).forEach((regionCode) => {

				if (!all && !assigned[regionCode]) {
					return;
				}

				if (this.layerRegions.querySelector(`[data-code="${regionCode}"]`)) {
					return;
				}

				const path = document.createElementNS(SVG_NS, 'path');
				path.setAttribute('d', regions[regionCode].d);
				path.setAttribute('class', 'cb-map-region');
				path.dataset.code = regionCode;
				path.dataset.country = code;
				path.dataset.name = regions[regionCode].n;
				this.layerRegions.appendChild(path);
			});

			if (all) {
				this.regionsShown[code] = true;
			}
		}

		/** Draws the states of every country that has partners or figures - for selecting by state. */
		async drawKnownRegions() {

			const codes = Object.keys(this.data.countries).concat(Object.keys(this.figures.countries || {}))
				.filter((code, index, list) => list.indexOf(code) === index && !this.regionsShown[code]);

			if (codes.length === 0) {
				return;
			}

			this.stage.classList.add('cb-map-busy');
			await Promise.all(codes.map((code) => this.drawRegions(code, true)));
			this.stage.classList.remove('cb-map-busy');
			this.paint();
		}

		/** Colours every outline for the current mode. */
		paint() {

			const scale = this.scaleFor();

			this.layerCountries.querySelectorAll('.cb-map-country').forEach((path) => {
				this.dress(path, this.fillForCountry(path.dataset.code, scale));
			});

			this.layerRegions.querySelectorAll('.cb-map-region').forEach((path) => {
				this.dress(path, this.fillForRegion(path.dataset.country, path.dataset.code, scale));
				path.classList.toggle('cb-map-region-open', !!this.regionsShown[path.dataset.country]);
			});

			this.outlineSelection();
			this.applyHighlight();
		}

		/**
		 * Outlines the selected place. Drawn above all ground, so the states of a country do not cover it,
		 * in two tones: a line and, under it, a wider edge of the opposite lightness. One of the two stands
		 * out from any partner's colour.
		 */
		outlineSelection() {

			this.svg.querySelectorAll('.cb-map-selected').forEach((path) => path.classList.remove('cb-map-selected'));
			this.layerSelection.textContent = '';

			if (!this.selected || this.selected.type !== 'place') {
				return;
			}

			const layer = this.selected.region ? this.layerRegions : this.layerCountries;
			const ground = layer.querySelector(`[data-code="${this.selected.region || this.selected.country}"]`);

			if (!ground) {
				return;
			}

			ground.classList.add('cb-map-selected');

			['cb-map-selection-edge', 'cb-map-selection-line'].forEach((className) => {
				const path = document.createElementNS(SVG_NS, 'path');
				path.setAttribute('d', ground.getAttribute('d'));
				path.setAttribute('class', className);
				this.layerSelection.appendChild(path);
			});
		}

		/**
		 * Dims everything that does not belong to a highlighted partner: the pinned ones, the one
		 * hovered, and the one whose territory is selected.
		 */
		applyHighlight() {

			const lit = new Set(this.pinned);

			[this.hoverList, this.hoverMap, (this.selected && this.selected.type === 'partner') ? this.selected.id : 0]
				.filter((id) => id > 0)
				.forEach((id) => lit.add(id));

			this.root.classList.toggle('cb-map-highlighting', lit.size > 0);
			this.root.classList.toggle('cb-map-hovering', this.hoverList > 0 || this.hoverMap > 0);

			this.layerCountries.querySelectorAll('.cb-map-country').forEach((path) => {
				path.classList.toggle('cb-map-lit', lit.size > 0 && this.territory(path.dataset.code).partners.some((id) => lit.has(id)));
			});

			this.layerRegions.querySelectorAll('.cb-map-region').forEach((path) => {
				path.classList.toggle('cb-map-lit', lit.size > 0 && this.partnersAt(path.dataset.country, path.dataset.code).some((id) => lit.has(id)));
			});

			this.root.querySelectorAll('[data-partner-id]').forEach((node) => {
				node.classList.toggle('cb-map-partner-lit', lit.has(parseInt(node.dataset.partnerId, 10)));
			});
		}

		/**
		 * @param {SVGPathElement} path
		 * @param {string} fill a class suffix: empty | series-N | other | overlap | seq-N | div-N | none
		 */
		dress(path, fill) {

			Array.from(path.classList).forEach((name) => {
				if (name.indexOf('cb-map-fill-') === 0) {
					path.classList.remove(name);
				}
			});

			path.classList.add(`cb-map-fill-${fill}`);
		}

		/**
		 * @param {number[]} partnerIds
		 * @returns {string}
		 */
		fillForPartners(partnerIds) {

			if (!partnerIds || partnerIds.length === 0) {
				return 'empty';
			}

			if (partnerIds.length > 1) {
				return 'overlap';
			}

			const slot = this.slots[partnerIds[0]];

			return slot ? `series-${slot}` : 'other';
		}

		fillForCountry(code, scale) {

			if (this.mode === 'territories') {
				return this.fillForPartners(this.territory(code).partners);
			}

			// Figures are shown as finely as "Select by" says: per partner, per state, or per country.
			if (this.byPartner()) {
				return this.fillForPartnerGround(this.territory(code).partners, scale);
			}

			if (this.level === 'region' && this.regionsShown[code]) {
				return 'empty';
			}

			const record = this.record('countries', code);

			if (this.mode === 'trend') {
				return this.trendClass(record);
			}

			const value = record ? record[this.valueKey()] : 0;

			// Through partners: ground nobody is assigned to is grey whatever was sold there, and a
			// partner's ground without sales is still told apart from it.
			if (this.mode === 'partner' && this.hasTerritories()) {

				if (this.territory(code).partners.length === 0) {
					return 'empty';
				}

				return (value > 0 && scale.length > 0) ? this.stepClass(value, scale) : 'seq-0';
			}

			return this.stepClass(value, scale);
		}

		/** @returns {boolean} whether figures are shown per partner - own sales have no partner to show them by */
		byPartner() {
			return this.level === 'partner' && (this.mode === 'partner' || this.mode === 'trend');
		}

		/**
		 * A partner's ground when figures are shown per partner: every part of its territory carries
		 * the partner's own figure. Ground two partners share cannot say whose, and says that.
		 *
		 * @param {number[]} partnerIds
		 * @param {number[]} scale
		 * @returns {string}
		 */
		fillForPartnerGround(partnerIds, scale) {

			if (!partnerIds || partnerIds.length === 0) {
				return 'empty';
			}

			if (partnerIds.length > 1) {
				return 'overlap';
			}

			const record = this.record('partners', partnerIds[0]);

			if (this.mode === 'trend') {
				return this.trendClass(record);
			}

			const value = record ? record[this.valueKey()] : 0;

			return (value > 0 && scale.length > 0) ? this.stepClass(value, scale) : 'seq-0';
		}

		/** @returns {boolean} whether any partner has a territory - without, value is all there is to show */
		hasTerritories() {
			return Object.keys(this.data.countries).length > 0;
		}

		fillForRegion(countryCode, regionCode, scale) {

			if (this.mode === 'territories') {
				// A region shows who is responsible for it: its own partners and the country's.
				return this.fillForPartners(this.partnersAt(countryCode, regionCode));
			}

			if (this.byPartner()) {
				// A state of its own partner; any other state is the country's ground.
				return ((this.territory(countryCode).regions[regionCode] || []).length > 0)
					? this.fillForPartnerGround(this.partnersAt(countryCode, regionCode), scale)
					: 'none';
			}

			const record = this.record('regions', regionCode);
			const value = record ? record[this.valueKey()] : 0;

			// By state, every state of an opened country carries its own figure.
			if (this.level === 'region' && this.regionsShown[countryCode]) {

				if (this.mode === 'trend') {
					return this.trendClass(record);
				}

				if (this.mode === 'partner' && this.hasTerritories()) {

					if (this.partnersAt(countryCode, regionCode).length === 0) {
						return 'empty';
					}

					return (value > 0 && scale.length > 0) ? this.stepClass(value, scale) : 'seq-0';
				}

				return this.stepClass(value, scale);
			}

			// By country, a state stays see-through so the country's figure shows - except, through
			// partners, a state that is a partner's own ground.
			if (this.mode === 'trend' || this.mode === 'direct') {
				return 'none';
			}

			if (this.mode === 'partner' && this.hasTerritories()) {

				if (this.partnersAt(countryCode, regionCode).length === 0) {
					return 'none';
				}

				if (value > 0 && scale.length > 0) {
					return this.stepClass(value, scale);
				}

				// Its own partner and nothing sold: say so. Covered by the country's partner: the country's shade.
				return ((this.territory(countryCode).regions[regionCode] || []).length > 0) ? 'seq-0' : 'none';
			}

			return (value > 0) ? this.stepClass(value, scale) : 'none';
		}

		/**
		 * The thresholds of the value scale: equal steps up to the largest country value, rounded to
		 * numbers a legend can print.
		 *
		 * @returns {number[]} upper bounds of steps 1..STEPS, or [] when there is nothing to scale
		 */
		scaleFor() {

			if (this.mode !== 'partner' && this.mode !== 'direct') {
				return [];
			}

			const key = this.valueKey();
			const kind = this.byPartner() ? 'partners' : ((this.level === 'region') ? 'regions' : 'countries');
			let records = this.figures[kind] || {};

			// By state, before any state is counted, the countries are all there is.
			if (Object.keys(records).length === 0) {
				records = this.figures.countries || {};
			}

			const max = Math.max(0, ...Object.keys(records).map((code) => records[code][key] || 0));

			if (max <= 0) {
				return [];
			}

			const magnitude = Math.pow(10, Math.floor(Math.log10(max / STEPS)));
			const step = Math.max(1, Math.ceil(max / STEPS / magnitude) * magnitude);

			return Array.from({ length: STEPS }, (unused, index) => step * (index + 1));
		}

		stepClass(value, scale) {

			if (!value || value <= 0 || scale.length === 0) {
				return 'empty';
			}

			const index = scale.findIndex((bound) => value <= bound);

			return `seq-${(index === -1) ? STEPS : index + 1}`;
		}

		/**
		 * @param {Object|null} record
		 * @returns {string} div-1 (down more than 25 %) … div-3 (about the same) … div-5 (up more than 25 %), or empty
		 */
		trendClass(record) {

			const change = this.totalChange(record);

			if (change === null) {
				return 'empty';
			}

			if (change === 'new' || change > 0.25) {
				return 'div-5';
			}

			if (change > 0.05) {
				return 'div-4';
			}

			if (change >= -0.05) {
				return 'div-3';
			}

			return (change >= -0.25) ? 'div-2' : 'div-1';
		}

		// ---------------------------------------------------------------------------------------
		// Zoom and pan
		// ---------------------------------------------------------------------------------------

		/**
		 * Fits the map's shape to the room it has. `home` is the widest view there is: the whole world
		 * on a wide map, the middle of it on a narrow one.
		 *
		 * @returns {boolean} whether the shape changed
		 */
		layout() {

			const width = this.stage.clientWidth;
			const narrow = (width > 0 && width < NARROW_WIDTH);
			const ratio = narrow ? NARROW_RATIO : this.full.w / this.full.h;
			const changed = (ratio !== this.ratio);

			this.ratio = ratio;

			const w = Math.min(this.full.w, this.full.h * ratio);

			// A part of the world: the part the territories are in.
			const boxes = Object.keys(this.data.countries).filter((code) => this.world.countries[code]).map((code) => this.world.countries[code].b);
			const middle = (boxes.length > 0)
				? (Math.min(...boxes.map((box) => box[0])) + Math.max(...boxes.map((box) => box[2]))) / 2
				: this.full.w / 2;

			this.home = { x: Math.min(this.full.w - w, Math.max(0, middle - w / 2)), y: 0, w: w, h: w / ratio };

			this.svg.style.aspectRatio = String(ratio);
			this.root.dataset.narrow = narrow ? '1' : '0';

			return changed;
		}

		/**
		 * The box around a country's main land and what lies close to it. The outline's own box (`b`)
		 * takes in every island: France reaches to the southern Indian Ocean, the USA around the
		 * date line - useless for deciding what to show.
		 *
		 * @param {string} code
		 * @returns {number[]} [left, top, right, bottom]
		 */
		mainBox(code) {

			const country = this.world.countries[code];

			// The outline is `M x,y l dx,dy dx,dy ... z` per piece of land.
			const pieces = country.d.split('M').filter((piece) => piece.trim() !== '').map((piece) => {

				const numbers = piece.replace(/[lz]/g, ' ').split(/[\s,]+/).filter((part) => part !== '').map(Number);
				let x = numbers[0];
				let y = numbers[1];
				const box = [x, y, x, y];

				for (let index = 2; index + 1 < numbers.length; index += 2) {
					x += numbers[index];
					y += numbers[index + 1];
					box[0] = Math.min(box[0], x);
					box[1] = Math.min(box[1], y);
					box[2] = Math.max(box[2], x);
					box[3] = Math.max(box[3], y);
				}

				return box;
			}).filter((box) => box.every((value) => Number.isFinite(value)));

			if (pieces.length === 0) {
				return country.b;
			}

			const area = (box) => (box[2] - box[0]) * (box[3] - box[1]);
			const main = pieces.reduce((largest, box) => (area(box) > area(largest)) ? box : largest);
			const reachX = (main[2] - main[0]) * 0.25;
			const reachY = (main[3] - main[1]) * 0.25;

			return pieces
				.filter((box) => box[0] >= main[0] - reachX && box[2] <= main[2] + reachX && box[1] >= main[1] - reachY && box[3] <= main[3] + reachY)
				.reduce((all, box) => [Math.min(all[0], box[0]), Math.min(all[1], box[1]), Math.max(all[2], box[2]), Math.max(all[3], box[3])], main);
		}

		/**
		 * @returns {Promise<{x: number, y: number, w: number, h: number}>} where the map opens: on the countries
		 *          somebody is assigned to, with some of what lies around them - the whole world when
		 *          nobody is assigned anywhere yet
		 */
		async startView() {

			// A country held as a whole counts with its outline; one of which only states are held
			// counts with those states (three states of the USA are not Alaska to Florida).
			const codes = Object.keys(this.data.countries).filter((code) => this.world.countries[code]);
			const boxes = [];

			await Promise.all(codes.map(async (code) => {

				const territory = this.data.countries[code];
				const regionCodes = Object.keys(territory.regions || {});

				if (territory.partners.length > 0 || regionCodes.length === 0) {
					boxes.push(this.mainBox(code));
					return;
				}

				const regions = await this.loadRegions(code);
				const own = regionCodes.filter((regionCode) => regions[regionCode] && regions[regionCode].b).map((regionCode) => regions[regionCode].b);

				if (own.length > 0) {
					own.forEach((box) => boxes.push(box));
				}
				else {
					boxes.push(this.mainBox(code));
				}
			}));

			if (boxes.length === 0) {
				return Object.assign({}, this.home);
			}

			const box = [
				Math.min(...boxes.map((b) => b[0])), Math.min(...boxes.map((b) => b[1])),
				Math.max(...boxes.map((b) => b[2])), Math.max(...boxes.map((b) => b[3])),
			];
			const margin = 1.5;
			const w = Math.min(this.home.w, Math.max((box[2] - box[0]) * margin, (box[3] - box[1]) * margin * this.ratio, this.full.w / 8));

			return this.clamp({
				x: (box[0] + box[2]) / 2 - w / 2,
				y: (box[1] + box[3]) / 2 - w / this.ratio / 2,
				w: w,
				h: w / this.ratio,
			});
		}

		applyView() {
			this.svg.setAttribute('viewBox', `${this.view.x} ${this.view.y} ${this.view.w} ${this.view.h}`);
			this.applyHatchSize();
			this.root.querySelector('.cb-map-zoom-out').disabled = (this.view.w >= this.home.w - 1);
			this.root.querySelector('.cb-map-zoom-reset').disabled = (this.view.w >= this.home.w - 1);
			this.root.querySelector('.cb-map-zoom-in').disabled = (this.view.w <= this.full.w / MAX_ZOOM + 1);
		}

		/** The stripes of shared ground keep their width on screen, however far the map is zoomed. */
		applyHatchSize() {

			const box = this.svg.getBoundingClientRect();
			const hatch = this.svg.querySelector('#cb-map-hatch');

			if (hatch && box.width > 0 && box.height > 0) {
				const unitsPerPixel = Math.max(this.view.w / box.width, this.view.h / box.height);
				hatch.setAttribute('patternTransform', `rotate(45) scale(${unitsPerPixel})`);
			}
		}

		/**
		 * @param {{x: number, y: number, w: number, h: number}} view
		 * @returns {{x: number, y: number, w: number, h: number}} the view, kept inside the map and its zoom range
		 */
		clamp(view) {

			const ratio = this.ratio;
			const w = Math.min(this.home.w, Math.max(this.full.w / MAX_ZOOM, view.w));
			const h = w / ratio;
			const cx = view.x + view.w / 2;
			const cy = view.y + view.h / 2;

			return {
				x: Math.min(this.full.w - w, Math.max(0, cx - w / 2)),
				y: Math.min(this.full.h - h, Math.max(0, cy - h / 2)),
				w: w,
				h: h,
			};
		}

		/**
		 * @param {{x: number, y: number, w: number, h: number}} target
		 * @param {boolean} animate
		 */
		moveTo(target, animate) {

			cancelAnimationFrame(this.animation);
			target = this.clamp(target);

			const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

			if (!animate || reduce) {
				this.view = target;
				this.applyView();
				return;
			}

			const from = Object.assign({}, this.view);
			const started = performance.now();
			const duration = 420;

			const frame = (now) => {

				const t = Math.min(1, (now - started) / duration);
				const eased = 1 - Math.pow(1 - t, 3);

				this.view = {
					x: from.x + (target.x - from.x) * eased,
					y: from.y + (target.y - from.y) * eased,
					w: from.w + (target.w - from.w) * eased,
					h: from.h + (target.h - from.h) * eased,
				};
				this.applyView();

				if (t < 1) {
					this.animation = requestAnimationFrame(frame);
				}
			};

			this.animation = requestAnimationFrame(frame);
		}

		/**
		 * @param {number} factor above 1 zooms in
		 * @param {{x: number, y: number}|null} around a point in map units that stays where it is
		 * @param {boolean} animate
		 */
		zoomBy(factor, around, animate) {

			const point = around || { x: this.view.x + this.view.w / 2, y: this.view.y + this.view.h / 2 };
			const w = Math.min(this.home.w, Math.max(this.full.w / MAX_ZOOM, this.view.w / factor));
			const applied = this.view.w / w;
			const h = this.view.h / applied;

			this.moveTo({
				x: point.x - (point.x - this.view.x) / applied,
				y: point.y - (point.y - this.view.y) / applied,
				w: w,
				h: h,
			}, animate);
		}

		/**
		 * @param {number[]} box x0, y0, x1, y1 in map units
		 */
		zoomToBox(box) {

			const ratio = this.ratio;
			const margin = 1.35;
			let w = Math.max((box[2] - box[0]) * margin, (box[3] - box[1]) * margin * ratio, this.full.w / MAX_ZOOM);
			w = Math.min(w, this.home.w);

			this.moveTo({
				x: (box[0] + box[2]) / 2 - w / 2,
				y: (box[1] + box[3]) / 2 - w / ratio / 2,
				w: w,
				h: w / ratio,
			}, true);
		}

		/**
		 * @param {MouseEvent|WheelEvent} event
		 * @returns {{x: number, y: number}} the pointer in map units
		 */
		pointOf(event) {
			const rect = this.svg.getBoundingClientRect();
			return {
				x: this.view.x + (event.clientX - rect.left) / rect.width * this.view.w,
				y: this.view.y + (event.clientY - rect.top) / rect.height * this.view.h,
			};
		}

		// ---------------------------------------------------------------------------------------
		// Events
		// ---------------------------------------------------------------------------------------

		/**
		 * Marks one button of a group as the chosen one.
		 *
		 * @param {string} selector the group's buttons
		 * @param {string} name the data attribute that tells them apart
		 * @param {string} value
		 */
		press(selector, name, value) {

			this.root.querySelectorAll(selector).forEach((button) => {
				const active = (button.dataset[name] === value);
				button.classList.toggle('active', active);
				button.setAttribute('aria-pressed', active ? 'true' : 'false');
			});

			this.root.dataset[name] = value;
		}

		bind() {

			this.root.querySelector('.cb-map-zoom-in').addEventListener('click', () => this.zoomBy(1.8, null, true));
			this.root.querySelector('.cb-map-zoom-out').addEventListener('click', () => this.zoomBy(1 / 1.8, null, true));
			this.root.querySelector('.cb-map-zoom-reset').addEventListener('click', () => {
				this.select(null);
				this.moveTo(this.home, true);
			});

			this.root.querySelectorAll('.cb-map-mode').forEach((button) => {
				button.addEventListener('click', () => {
					this.mode = button.dataset.mode;
					this.press('.cb-map-mode', 'mode', this.mode);
					this.refresh();
				});
			});

			this.root.querySelectorAll('.cb-map-doc').forEach((button) => {
				button.addEventListener('click', () => {
					this.doc = button.dataset.doc;
					this.press('.cb-map-doc', 'doc', this.doc);
					this.refresh();
				});
			});

			this.root.querySelectorAll('.cb-map-level').forEach((button) => {
				button.addEventListener('click', () => this.setLevel(button.dataset.level));
			});

			this.bindPeriod();

			this.svg.addEventListener('wheel', (event) => {
				event.preventDefault();
				this.zoomBy(Math.exp(-event.deltaY * 0.0018), this.pointOf(event), false);
			}, { passive: false });

			if (window.ResizeObserver) {
				new ResizeObserver(() => {
					if (this.layout()) {
						this.view = this.clamp(this.view);
						this.applyView();
					}
					else {
						this.applyHatchSize();
					}
				}).observe(this.stage);
			}

			// Drag to pan. A press that barely moves is a click on whatever is under it. Two fingers
			// move and zoom the map (one finger scrolls the page past it on a touch screen).
			let drag = null;
			let pinch = null;
			const touches = new Map();

			const span = () => {
				const [a, b] = Array.from(touches.values());
				return { dist: Math.hypot(a.x - b.x, a.y - b.y) || 1, x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
			};

			this.svg.addEventListener('pointerdown', (event) => {
				if (event.button !== 0) {
					return;
				}

				touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
				this.svg.setPointerCapture(event.pointerId);

				if (touches.size === 2) {
					pinch = Object.assign(span(), { view: Object.assign({}, this.view) });
					drag = null;
					this.leave();
					return;
				}

				drag = { x: event.clientX, y: event.clientY, view: Object.assign({}, this.view), moved: false, target: event.target };
			});

			this.svg.addEventListener('pointermove', (event) => {

				if (touches.has(event.pointerId)) {
					touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
				}

				if (pinch && touches.size >= 2) {

					const now = span();
					const rect = this.svg.getBoundingClientRect();
					const w = Math.min(this.home.w, Math.max(this.full.w / MAX_ZOOM, pinch.view.w * pinch.dist / now.dist));
					const h = w / this.ratio;

					// What was between the fingers stays between them.
					const px = pinch.view.x + (pinch.x - rect.left) / rect.width * pinch.view.w;
					const py = pinch.view.y + (pinch.y - rect.top) / rect.height * pinch.view.h;

					this.moveTo({
						x: px - (now.x - rect.left) / rect.width * w,
						y: py - (now.y - rect.top) / rect.height * h,
						w: w,
						h: h,
					}, false);
					return;
				}

				if (!drag) {
					this.hover(event);
					return;
				}

				const dx = event.clientX - drag.x;
				const dy = event.clientY - drag.y;

				if (!drag.moved && Math.hypot(dx, dy) < 5) {
					return;
				}

				drag.moved = true;
				this.leave();
				this.stage.classList.add('cb-map-dragging');

				const rect = this.svg.getBoundingClientRect();
				this.moveTo({
					x: drag.view.x - dx / rect.width * drag.view.w,
					y: drag.view.y - dy / rect.height * drag.view.h,
					w: drag.view.w,
					h: drag.view.h,
				}, false);
			});

			const release = (event) => {

				touches.delete(event.pointerId);

				if (pinch) {
					// The finger that stays down does not go on as a drag, and is not a click either.
					pinch = null;
					drag = null;
					return;
				}

				if (!drag) {
					return;
				}

				const pressed = drag;
				drag = null;
				this.stage.classList.remove('cb-map-dragging');

				if (this.svg.hasPointerCapture(event.pointerId)) {
					this.svg.releasePointerCapture(event.pointerId);
				}

				if (!pressed.moved && event.type === 'pointerup') {
					this.click(pressed.target, { x: event.clientX, y: event.clientY });
				}
			};

			this.svg.addEventListener('pointerup', release);
			this.svg.addEventListener('pointercancel', release);
			this.svg.addEventListener('pointerleave', () => this.leave());

			this.svg.addEventListener('dblclick', (event) => {
				event.preventDefault();
				this.zoomBy(2, this.pointOf(event), true);
			});

			this.svg.addEventListener('keydown', (event) => {
				if ((event.key === 'Enter' || event.key === ' ') && event.target.dataset && event.target.dataset.code) {
					event.preventDefault();
					this.click(event.target, null);
				}
			});

			// The legend and the panel name partners and places; choosing one there shows it on the map.
			this.root.addEventListener('click', (event) => {

				const partner = event.target.closest('[data-map-partner]');
				const place = event.target.closest('[data-map-country]');

				if (partner) {
					event.preventDefault();
					this.selectPartner(parseInt(partner.dataset.mapPartner, 10));
				}
				else if (place) {
					event.preventDefault();
					this.selectPlace(place.dataset.mapCountry, place.dataset.mapRegion || '');
				}
				else if (event.target.closest('.cb-map-pins-clear')) {
					this.pinned.clear();
					this.syncPins();
					this.applyHighlight();
				}
				else if (event.target.closest('.cb-map-show-all')) {
					this.showAllPartners = true;
					this.renderPanel();
				}
			});

			// A partner's checkbox keeps its territory highlighted.
			this.root.addEventListener('change', (event) => {

				if (!event.target.classList.contains('cb-map-pin')) {
					return;
				}

				const id = parseInt(event.target.value, 10);

				if (event.target.checked) {
					this.pinned.add(id);
				}
				else {
					this.pinned.delete(id);
				}

				this.syncPins();
				this.applyHighlight();

				// What is kept highlighted is what is being looked at: all of it comes into view.
				if (this.pinned.size > 0) {
					this.zoomToPartners(Array.from(this.pinned));
				}
			});

			// Hovering a partner (or tabbing to it) highlights its territory for the moment.
			const over = (event) => {
				const item = event.target.closest ? event.target.closest('.cb-map-legend [data-partner-id], .cb-map-panel [data-partner-id]') : null;
				const id = item ? parseInt(item.dataset.partnerId, 10) : 0;
				if (id !== this.hoverList) {
					this.hoverList = id;
					this.applyHighlight();
				}
			};

			this.root.addEventListener('mouseover', over);
			this.root.addEventListener('focusin', over);
			this.root.addEventListener('mouseleave', () => over({ target: this.root }));

			this.root.addEventListener('input', (event) => {
				if (event.target.classList.contains('cb-map-legend-filter')) {
					this.filterLegend(event.target.value);
				}
			});
		}

		/**
		 * What a click or the pointer on an outline stands for at the current level.
		 *
		 * @param {Element} target
		 * @returns {{country: string, region: string, path: Element}|null}
		 */
		resolve(target) {

			const path = (target && target.closest) ? target.closest('.cb-map-region, .cb-map-country') : null;

			if (!path || path.classList.contains('cb-map-unassignable')) {
				return null;
			}

			if (path.classList.contains('cb-map-region')) {
				return { country: path.dataset.country, region: (this.level === 'country') ? '' : path.dataset.code, path: path };
			}

			return { country: path.dataset.code, region: '', path: path };
		}

		/**
		 * @param {Element} target what was clicked
		 * @param {{x: number, y: number}|null} point where, on the screen - null for the keyboard
		 */
		async click(target, point) {

			const hit = this.resolve(target);

			if (!hit) {
				this.select(null);
				return;
			}

			if (this.level === 'partner') {

				const ids = this.partnersAt(hit.country, hit.region);

				if (ids.length === 1) {
					this.selectPartner(ids[0]);
				}
				else if (ids.length > 1) {
					// Shared ground: the place says who, and each of them can be chosen there.
					this.selectPlace(hit.country, hit.region);
				}
				else {
					this.select(null);
				}

				return;
			}

			// By state, a country that has not shown its states yet shows them first; the click then
			// counts for the state that turned up under it.
			if (this.level === 'region' && !hit.region && !this.regionsShown[hit.country]) {

				this.stage.classList.add('cb-map-busy');
				await this.drawRegions(hit.country, true);
				this.stage.classList.remove('cb-map-busy');
				this.paint();

				const under = point ? document.elementFromPoint(point.x, point.y) : null;
				const region = (under && under.closest) ? under.closest('.cb-map-region') : null;

				if (region && region.dataset.country === hit.country) {
					this.selectPlace(hit.country, region.dataset.code);
					return;
				}
			}

			this.selectPlace(hit.country, hit.region);
		}

		/**
		 * @param {string} countryCode
		 * @param {string} regionCode
		 */
		async selectPlace(countryCode, regionCode) {

			if (!this.world.countries[countryCode]) {
				return;
			}

			this.select({ type: 'place', country: countryCode, region: regionCode });

			if (!regionCode) {
				this.zoomToBox(this.world.countries[countryCode].b);
			}

			// Looking at a country shows what it is made of.
			if (!this.regionsShown[countryCode]) {
				this.stage.classList.add('cb-map-busy');
				await this.drawRegions(countryCode, true);
				this.stage.classList.remove('cb-map-busy');
				this.paint();
			}

			if (regionCode) {
				const regions = await this.loadRegions(countryCode);
				if (regions[regionCode]) {
					this.zoomToBox(regions[regionCode].b);
				}
			}

			this.renderPanel();
		}

		/**
		 * The whole territory of one partner: highlighted, in view, and in the panel.
		 *
		 * @param {number} id
		 */
		async selectPartner(id) {

			if (!this.data.partners[id]) {
				return;
			}

			this.select({ type: 'partner', id: id });

			this.zoomToPartners([id]);
		}

		/**
		 * Brings the territories of some partners into view, all of them at once.
		 *
		 * @param {number[]} ids
		 */
		async zoomToPartners(ids) {

			const boxes = [];

			for (const code of Object.keys(this.data.countries)) {

				const territory = this.data.countries[code];

				if (territory.partners.some((id) => ids.indexOf(id) !== -1) && this.world.countries[code]) {
					boxes.push(this.world.countries[code].b);
				}

				const regionCodes = Object.keys(territory.regions).filter((regionCode) => territory.regions[regionCode].some((id) => ids.indexOf(id) !== -1));

				if (regionCodes.length > 0) {
					const regions = await this.loadRegions(code);
					regionCodes.forEach((regionCode) => {
						if (regions[regionCode]) {
							boxes.push(regions[regionCode].b);
						}
					});
				}
			}

			if (boxes.length > 0) {
				this.zoomToBox([
					Math.min(...boxes.map((box) => box[0])), Math.min(...boxes.map((box) => box[1])),
					Math.max(...boxes.map((box) => box[2])), Math.max(...boxes.map((box) => box[3])),
				]);
			}
		}

		/**
		 * @param {Object|null} selection
		 */
		select(selection) {
			this.selected = selection;
			this.paint();
			this.renderPanel();
		}

		/**
		 * @param {string} level country | region | partner
		 */
		setLevel(level) {

			this.level = level;
			this.press('.cb-map-level', 'level', level);
			this.leave();
			this.paint();
			this.renderLegend();
			this.renderPanel();

			if (level === 'region') {
				this.drawKnownRegions();
			}
		}

		/**
		 * Fetches the figures of another period and shows them.
		 *
		 * @param {string} period
		 */
		async setPeriod(period) {

			const control = this.root.querySelector('.cb-period');
			const problem = this.root.querySelector('.cb-map-figures-error');

			problem.hidden = true;
			periodPicker.setBusy(control, true);
			this.root.classList.add('cb-map-figures-loading');

			try {
				const response = await fetch(this.root.dataset.urlFigures.replace('__PERIOD__', encodeURIComponent(period)), { credentials: 'same-origin' });

				if (!response.ok) {
					throw new Error(`HTTP ${response.status}`);
				}

				const figures = await response.json();

				if (!figures || !figures.total) {
					throw new Error('not figures');
				}

				this.figures = figures;
			}
			catch (error) {
				problem.textContent = this.texts.figuresFailed;
				problem.hidden = false;
			}

			periodPicker.setBusy(control, false);
			this.root.classList.remove('cb-map-figures-loading');
			this.markPeriod();
			this.refresh();
		}

		/** Shows which period the figures on screen are for - a shortcut, or the days chosen. */
		markPeriod() {
			periodPicker.mark(this.root.querySelector('.cb-period'), this.figures.period, this.figures.label);
			this.root.dataset.period = this.figures.period;
		}

		/** The period picker (the shared one): shortcuts, and a pair of days of one's own choosing. */
		bindPeriod() {
			periodPicker.bind(this.root.querySelector('.cb-period'), (period) => this.setPeriod(period));
			this.root.dataset.period = this.figures.period;
		}

		// ---------------------------------------------------------------------------------------
		// Tooltip
		// ---------------------------------------------------------------------------------------

		hover(event) {

			const hit = this.resolve(event.target);

			if (!hit) {
				this.leave();
				return;
			}

			const ids = this.partnersAt(hit.country, hit.region);
			const record = hit.region ? this.record('regions', hit.region) : this.record('countries', hit.country);
			const title = hit.region ? this.placeLabel(hit.country, hit.region) : this.countryName(hit.country);
			let line;
			// Where a sales partner is named: its details are a click away, in the panel.
			let hint = '';

			// By partner territory, the pointer shows whose ground it is on.
			const hoverMap = (this.level === 'partner' && ids.length === 1) ? ids[0] : 0;

			if (hoverMap !== this.hoverMap) {
				this.hoverMap = hoverMap;
				this.applyHighlight();
			}

			if (this.mode === 'territories' || this.level === 'partner') {

				const names = ids.map((id) => this.data.partners[id].name);

				if (names.length > 0) {
					line = names.join(', ');

					const panelBelow = this.panel.getBoundingClientRect().top >= this.stage.getBoundingClientRect().bottom - 1;
					hint = panelBelow ? this.texts.detailsBelow : this.texts.detailsBeside;

					if (this.byPartner() && ids.length === 1) {
						const own = this.record('partners', ids[0]);
						const value = own ? own[this.valueKey()] : 0;
						const change = (this.mode === 'trend')
							? this.changeText(this.totalChange(own))
							: ((own && own.prev) ? this.changeText(this.change(value, own.prev[this.valueKey()])) : '');
						line = `${line} · ${this.money.format(value)}${change ? ` · ${change}` : ''}`;
					}
				}
				else if (!hit.region && Object.keys(this.territory(hit.country).regions).length > 0) {
					line = this.texts.partlyAssigned;
				}
				else {
					line = this.texts.unassigned;
				}

				if (this.level === 'region' && !hit.region && !this.regionsShown[hit.country] && this.world.countries[hit.country].r) {
					line = `${line} · ${this.texts.showStates}`;
				}
			}
			else if (this.mode === 'trend') {
				const keys = this.keys();
				const change = this.changeText(this.totalChange(record));
				line = change
					? `${this.money.format((record[keys.pn] || 0) + (record[keys.dn] || 0))} · ${change}`
					: this.texts.noFigures;
			}
			else {
				const value = record ? record[this.valueKey()] : 0;
				const change = (record && record.prev) ? this.changeText(this.change(value, record.prev[this.valueKey()])) : '';
				line = this.countAndValue(record ? record[this.countKey()] : 0, value) + (change ? ` · ${change}` : '');
			}

			this.tooltip.querySelector('.cb-map-tooltip-title').textContent = title;
			this.tooltip.querySelector('.cb-map-tooltip-line').textContent = line;

			const hintLine = this.tooltip.querySelector('.cb-map-tooltip-hint');
			hintLine.textContent = hint;
			hintLine.hidden = (hint === '');

			this.tooltip.hidden = false;

			const stage = this.stage.getBoundingClientRect();
			const box = this.tooltip.getBoundingClientRect();
			let left = event.clientX - stage.left + 14;
			let top = event.clientY - stage.top + 14;

			if (left + box.width > stage.width - 4) {
				left = event.clientX - stage.left - box.width - 14;
			}
			if (top + box.height > stage.height - 4) {
				top = event.clientY - stage.top - box.height - 14;
			}

			this.tooltip.style.left = `${Math.max(4, left)}px`;
			this.tooltip.style.top = `${Math.max(4, top)}px`;
		}

		/** The pointer left the map, or is busy dragging it. */
		leave() {

			this.tooltip.hidden = true;

			if (this.hoverMap) {
				this.hoverMap = 0;
				this.applyHighlight();
			}
		}

		// ---------------------------------------------------------------------------------------
		// Legend. Everything is built with DOM calls - names come from the store's data.
		// ---------------------------------------------------------------------------------------

		/**
		 * @param {string} tag
		 * @param {string} className
		 * @param {string} [text]
		 * @returns {HTMLElement}
		 */
		el(tag, className, text) {
			const node = document.createElement(tag);
			if (className) {
				node.className = className;
			}
			if (text !== undefined) {
				node.textContent = text;
			}
			return node;
		}

		swatch(fill) {
			return this.el('span', `cb-map-swatch cb-map-fill-${fill}`);
		}

		/**
		 * @param {number} id
		 * @returns {HTMLInputElement} the checkbox that keeps a partner's territory highlighted
		 */
		pin(id) {
			const box = this.el('input', 'cb-map-pin');
			box.type = 'checkbox';
			box.value = String(id);
			box.checked = this.pinned.has(id);
			box.title = this.texts.highlight;
			box.setAttribute('aria-label', `${this.data.partners[id].name}: ${this.texts.highlight}`);
			return box;
		}

		/**
		 * @param {number} id
		 * @returns {HTMLElement} one partner in the legend: checkbox, colour, name
		 */
		legendPartner(id) {
			const item = this.el('label', 'cb-map-legend-item cb-map-legend-partner');
			item.dataset.partnerId = String(id);
			item.appendChild(this.pin(id));
			item.appendChild(this.swatch(this.slots[id] ? `series-${this.slots[id]}` : 'other'));
			item.appendChild(this.el('span', 'cb-map-legend-name', this.data.partners[id].name));
			return item;
		}

		/** @returns {string} " · by state" and the like, for the legend of a figure view */
		grainText() {

			if (this.byPartner()) {
				return ` · ${this.texts.byPartner}`;
			}

			return (this.level === 'region') ? ` · ${this.texts.byState}` : ` · ${this.texts.byCountry}`;
		}

		renderLegend() {

			this.legend.textContent = '';

			const ids = this.partnerIds()
				.filter((id) => this.data.partners[id].territories > 0)
				.sort((a, b) => this.data.partners[a].name.localeCompare(this.data.partners[b].name));

			const row = this.el('div', 'cb-map-legend-row');
			this.legend.appendChild(row);

			// What the colours say.
			if (this.mode === 'territories') {

				if (ids.length === 0) {
					row.appendChild(this.el('span', 'cb-map-legend-item', this.texts.noTerritories));
				}
				else if (ids.length <= LEGEND_INLINE) {
					ids.forEach((id) => row.appendChild(this.legendPartner(id)));
				}

				if (ids.some((id) => this.slots[id] === 0)) {
					const item = this.el('span', 'cb-map-legend-item');
					item.appendChild(this.swatch('other'));
					item.appendChild(document.createTextNode(this.texts.otherPartners.replace('%s', String(ids.filter((id) => this.slots[id] === 0).length))));
					row.appendChild(item);
				}

				if (this.data.overlaps.length > 0) {
					const item = this.el('span', 'cb-map-legend-item');
					item.appendChild(this.swatch('overlap'));
					item.appendChild(document.createTextNode(this.texts.overlapLegend));
					row.appendChild(item);
				}
			}
			else if (this.mode === 'trend') {

				const title = (this.doc === 'quotes') ? this.texts.trendQuotes : this.texts.trendOrders;
				row.appendChild(this.el('span', 'cb-map-legend-item cb-map-legend-title', `${title} ${this.figures.previousLabel}${this.grainText()}`));

				[this.texts.trendDown2, this.texts.trendDown1, this.texts.trendFlat, this.texts.trendUp1, this.texts.trendUp2].forEach((label, index) => {
					const item = this.el('span', 'cb-map-legend-item');
					item.appendChild(this.swatch(`div-${index + 1}`));
					item.appendChild(document.createTextNode(label));
					row.appendChild(item);
				});

				if (this.byPartner() && this.data.overlaps.length > 0) {
					const item = this.el('span', 'cb-map-legend-item');
					item.appendChild(this.swatch('overlap'));
					item.appendChild(document.createTextNode(this.texts.overlapLegend));
					row.appendChild(item);
				}
			}
			else {

				const scale = this.scaleFor();
				const titles = {
					orders: { partner: this.texts.ordersPartner, direct: this.texts.ordersDirect },
					quotes: { partner: this.texts.quotesPartner, direct: this.texts.quotesDirect },
				};

				row.appendChild(this.el('span', 'cb-map-legend-item cb-map-legend-title', `${titles[this.doc][this.mode]} · ${this.figures.label}${this.grainText()}`));

				if (scale.length === 0) {
					row.appendChild(this.el('span', 'cb-map-legend-item', this.texts.noFigures));
				}

				scale.forEach((bound, index) => {
					const item = this.el('span', 'cb-map-legend-item');
					item.appendChild(this.swatch(`seq-${index + 1}`));
					item.appendChild(document.createTextNode(`${this.texts.upTo} ${this.money.format(bound)}`));
					row.appendChild(item);
				});

				if (this.mode === 'partner' && this.hasTerritories()) {
					const extra = [['seq-0', this.texts.partnerNoSales], ['empty', this.texts.noPartnerLegend]];

					if (this.byPartner() && this.data.overlaps.length > 0) {
						extra.push(['overlap', this.texts.overlapLegend]);
					}

					extra.forEach((entry) => {
						const item = this.el('span', `cb-map-legend-item cb-map-legend-${entry[0]}`);
						item.appendChild(this.swatch(entry[0]));
						item.appendChild(document.createTextNode(entry[1]));
						row.appendChild(item);
					});
				}
			}

			// The partners themselves, folded away when they would not fit in a row - or when the row
			// is taken by a scale.
			if (ids.length > 0 && (ids.length > LEGEND_INLINE || this.mode !== 'territories')) {

				const more = this.el('details', 'cb-map-legend-more');
				more.open = this.legendOpen;
				more.addEventListener('toggle', () => { this.legendOpen = more.open; });
				more.appendChild(this.el('summary', 'cb-map-legend-summary', this.texts.partnersCount.replace('%s', String(ids.length))));

				const box = this.el('div', 'cb-map-legend-box');

				if (ids.length > LEGEND_INLINE) {
					const filter = this.el('input', 'form-control form-control-sm cb-map-legend-filter');
					filter.type = 'search';
					filter.placeholder = this.texts.filterPartners;
					filter.setAttribute('aria-label', this.texts.filterPartners);
					box.appendChild(filter);
				}

				const grid = this.el('div', 'cb-map-legend-grid');
				ids.forEach((id) => grid.appendChild(this.legendPartner(id)));
				box.appendChild(grid);

				const none = this.el('div', 'small text-body-secondary cb-map-legend-nomatch', this.texts.noMatch);
				none.hidden = true;
				box.appendChild(none);

				more.appendChild(box);
				row.appendChild(more);
			}

			const clear = this.el('button', 'btn btn-sm btn-link p-0 cb-map-pins-clear', this.texts.clearHighlight);
			clear.type = 'button';
			row.appendChild(clear);

			this.syncPins();
			this.applyHighlight();
		}

		/**
		 * @param {string} needle what was typed into the legend's search field
		 */
		filterLegend(needle) {

			needle = needle.trim().toLowerCase();
			let shown = 0;

			this.legend.querySelectorAll('.cb-map-legend-grid .cb-map-legend-partner').forEach((item) => {
				const match = (needle === '' || item.textContent.toLowerCase().indexOf(needle) !== -1);
				item.hidden = !match;
				shown += match ? 1 : 0;
			});

			this.legend.querySelector('.cb-map-legend-nomatch').hidden = (shown > 0);
		}

		/** Every checkbox of a partner says the same, wherever it is shown. */
		syncPins() {

			this.root.querySelectorAll('.cb-map-pin').forEach((box) => {
				box.checked = this.pinned.has(parseInt(box.value, 10));
			});

			const clear = this.root.querySelector('.cb-map-pins-clear');

			if (clear) {
				clear.hidden = (this.pinned.size === 0);
				clear.textContent = `${this.texts.clearHighlight} (${this.pinned.size})`;
			}
		}

		// ---------------------------------------------------------------------------------------
		// Panel
		// ---------------------------------------------------------------------------------------

		/**
		 * @param {number|string|null} change
		 * @returns {HTMLElement|null} "▲ 12 %" as a small marker - the arrow says the direction, not the colour alone
		 */
		changeMark(change) {

			const text = this.changeText(change);

			if (!text) {
				return null;
			}

			const direction = (change === 'new' || change > 0.005) ? 'up' : ((change < -0.005) ? 'down' : 'flat');
			const mark = this.el('span', `cb-map-delta cb-map-delta-${direction}`, text);
			mark.title = `${this.texts.against} ${this.figures.previousLabel}`;

			return mark;
		}

		/**
		 * @param {number[]} values the period in equal slices, oldest first
		 * @param {string} kind partner | direct
		 * @returns {SVGElement|null} a trend line; null when there is nothing to draw
		 */
		sparkline(values, kind) {

			const max = Math.max(0, ...(values || []));

			if (!values || values.length < 2 || max <= 0) {
				return null;
			}

			const svg = document.createElementNS(SVG_NS, 'svg');
			svg.setAttribute('class', `cb-map-spark cb-map-spark-${kind}`);
			svg.setAttribute('viewBox', '0 0 100 24');
			svg.setAttribute('preserveAspectRatio', 'none');
			svg.setAttribute('role', 'img');
			svg.setAttribute('aria-label', `${this.texts.trendLine}: ${this.figures.label}`);

			const points = values.map((value, index) => `${(index / (values.length - 1) * 100).toFixed(1)},${(22 - value / max * 20).toFixed(1)}`);

			const area = document.createElementNS(SVG_NS, 'polygon');
			area.setAttribute('class', 'cb-map-spark-area');
			area.setAttribute('points', `0,24 ${points.join(' ')} 100,24`);
			svg.appendChild(area);

			const line = document.createElementNS(SVG_NS, 'polyline');
			line.setAttribute('class', 'cb-map-spark-line');
			line.setAttribute('points', points.join(' '));
			svg.appendChild(line);

			return svg;
		}

		/**
		 * @param {Object|null} record
		 * @param {string[]} kinds which rows: partner, direct
		 * @returns {HTMLElement} value, count, change against the period before and trend line, per row
		 */
		figuresBlock(record, kinds) {

			record = record || {};

			const keys = this.keys();
			const block = this.el('dl', 'cb-map-figures');
			const total = (record[keys.pn] || 0) + (record[keys.dn] || 0);
			const one = (this.doc === 'quotes') ? this.texts.quote : this.texts.order;
			const many = (this.doc === 'quotes') ? this.texts.quotes : this.texts.orders;

			const rows = {
				partner: [this.texts.throughPartners, keys.pc, keys.pn],
				direct: [this.texts.direct, keys.dc, keys.dn],
			};

			kinds.forEach((kind) => {

				const count = record[rows[kind][1]] || 0;
				const net = record[rows[kind][2]] || 0;

				const item = this.el('div', `cb-map-figure cb-map-figure-${kind}`);
				item.appendChild(this.el('dt', '', rows[kind][0]));

				const value = this.el('dd', '');
				const head = this.el('div', 'cb-map-figure-head');
				head.appendChild(this.el('strong', 'cb-map-figure-value', this.money.format(net)));
				head.appendChild(this.el('span', 'cb-map-figure-count', `${count} ${(count === 1) ? one : many}`));

				const mark = record.prev ? this.changeMark(this.change(net, record.prev[rows[kind][2]] || 0)) : null;

				if (mark) {
					head.appendChild(mark);
				}

				value.appendChild(head);

				// How the two compare, as a bar of their own - the number stays the statement.
				if (kinds.length > 1) {
					const bar = this.el('span', 'cb-map-figure-bar');
					const fill = this.el('span', 'cb-map-figure-bar-fill');
					fill.style.width = `${total > 0 ? Math.round(net / total * 100) : 0}%`;
					bar.appendChild(fill);
					value.appendChild(bar);
				}

				const spark = this.sparkline((record.series || {})[rows[kind][2]], kind);

				if (spark) {
					value.appendChild(spark);
				}

				item.appendChild(value);
				block.appendChild(item);
			});

			const note = this.figures.hasPrevious
				? `${this.figures.label} · ▲▼ ${this.texts.against} ${this.figures.previousLabel}`
				: this.figures.label;

			block.appendChild(this.el('div', 'cb-map-figures-note', note));

			return block;
		}

		/**
		 * @param {number} id
		 * @returns {HTMLElement} one partner, as the panel lists it
		 */
		partnerCard(id) {

			const partner = this.data.partners[id];
			const record = this.record('partners', id) || {};
			const keys = this.keys();
			const card = this.el('div', 'cb-map-partner');
			card.dataset.partnerId = String(id);

			const head = this.el('div', 'cb-map-partner-head');
			head.appendChild(this.pin(id));
			head.appendChild(this.swatch(this.slots[id] ? `series-${this.slots[id]}` : 'other'));

			const name = this.el('a', 'cb-map-partner-name', partner.name);
			name.href = '#';
			name.dataset.mapPartner = String(id);
			name.title = this.texts.showTerritory;
			head.appendChild(name);

			if (partner.status !== 'approved') {
				head.appendChild(this.el('span', 'badge text-bg-secondary cb-map-partner-status', partner.statusLabel));
			}

			card.appendChild(head);

			if (partner.place) {
				card.appendChild(this.el('div', 'cb-map-partner-fact', partner.place));
			}

			card.appendChild(this.el('div', 'cb-map-partner-fact', partner.manager ? `${this.texts.manager}: ${partner.manager}` : this.texts.noManager));

			const sold = this.el('div', 'cb-map-partner-fact cb-map-partner-figures', this.countAndValue(record[keys.pc], record[keys.pn]));
			const mark = record.prev ? this.changeMark(this.change(record[keys.pn] || 0, record.prev[keys.pn] || 0)) : null;

			if (mark) {
				sold.appendChild(document.createTextNode(' '));
				sold.appendChild(mark);
			}

			card.appendChild(sold);

			return card;
		}

		/**
		 * @param {string} text
		 * @param {Function} action
		 * @returns {HTMLElement} the way back, at the top of the panel
		 */
		backLink(text, action) {
			const back = this.el('button', 'btn btn-sm btn-link p-0 mb-2 cb-map-back', `← ${text}`);
			back.type = 'button';
			back.addEventListener('click', action);
			return back;
		}

		renderPanel() {

			this.panel.textContent = '';

			if (!this.selected) {
				this.renderOverview();
			}
			else if (this.selected.type === 'partner') {
				this.renderPartner(this.selected.id);
			}
			else {
				this.renderPlace(this.selected.country, this.selected.region);
			}

			this.applyHighlight();
		}

		renderPlace(countryCode, regionCode) {

			const territory = this.territory(countryCode);

			this.panel.appendChild(regionCode
				? this.backLink(this.countryName(countryCode), () => this.selectPlace(countryCode, ''))
				: this.backLink(this.texts.overview, () => { this.select(null); this.moveTo(this.home, true); }));

			this.panel.appendChild(this.el('h3', 'h5 cb-map-place-title', regionCode ? this.regionName(countryCode, regionCode) : this.countryName(countryCode)));

			if (regionCode) {
				this.panel.appendChild(this.el('div', 'small text-body-secondary mb-2', this.countryName(countryCode)));
			}

			// Who is responsible here.
			const own = regionCode ? (territory.regions[regionCode] || []) : territory.partners;
			const inherited = regionCode ? territory.partners.filter((id) => own.indexOf(id) === -1) : [];
			const all = own.concat(inherited);

			this.panel.appendChild(this.el('div', 'cb-map-section-title', this.texts.assigned));

			if (all.length > 1) {
				const warning = this.el('div', 'alert alert-secondary py-2 px-3 small cb-map-overlap-warning');
				warning.setAttribute('role', 'status');
				warning.textContent = this.texts.overlapHere;
				this.panel.appendChild(warning);
			}

			if (all.length === 0) {
				this.panel.appendChild(this.el('div', 'small text-body-secondary cb-map-nobody', this.texts.unassigned));
			}

			own.forEach((id) => this.panel.appendChild(this.partnerCard(id)));

			inherited.forEach((id) => {
				const card = this.partnerCard(id);
				card.appendChild(this.el('div', 'cb-map-partner-fact', this.texts.viaCountry));
				this.panel.appendChild(card);
			});

			if (this.root.dataset.urlAssign) {
				this.panel.appendChild(this.assignBlock(countryCode, regionCode, own));
			}

			// The country's regions that have partners of their own.
			if (!regionCode && Object.keys(territory.regions).length > 0) {

				this.panel.appendChild(this.el('div', 'cb-map-section-title', this.texts.regionsAssigned));
				const list = this.el('ul', 'cb-map-region-list');

				Object.keys(territory.regions)
					.sort((a, b) => this.regionName(countryCode, a).localeCompare(this.regionName(countryCode, b)))
					.forEach((code) => {
						const item = this.el('li', '');
						const link = this.el('a', 'cb-map-region-link', this.regionName(countryCode, code));
						link.href = '#';
						link.dataset.mapCountry = countryCode;
						link.dataset.mapRegion = code;
						item.appendChild(link);
						item.appendChild(document.createTextNode(` - ${territory.regions[code].map((id) => this.data.partners[id].name).join(', ')}`));
						list.appendChild(item);
					});

				this.panel.appendChild(list);
			}

			this.panel.appendChild(this.el('div', 'cb-map-section-title', `${this.docWord()} ${this.texts.fromHere}`));
			this.panel.appendChild(this.figuresBlock(regionCode ? this.record('regions', regionCode) : this.record('countries', countryCode), ['partner', 'direct']));
		}

		/**
		 * @param {number} id
		 */
		renderPartner(id) {

			const partner = this.data.partners[id];

			this.panel.appendChild(this.backLink(this.texts.overview, () => { this.select(null); this.moveTo(this.home, true); }));

			const title = this.el('h3', 'h5 cb-map-place-title cb-map-partner-title');
			title.appendChild(this.swatch(this.slots[id] ? `series-${this.slots[id]}` : 'other'));
			title.appendChild(this.el('span', 'cb-map-partner-title-name', partner.name));

			if (partner.status !== 'approved') {
				title.appendChild(this.el('span', 'badge text-bg-secondary cb-map-partner-status', partner.statusLabel));
			}

			this.panel.appendChild(title);

			// What there is to know about the company, as labelled facts.
			const facts = this.el('dl', 'cb-map-facts');
			const fact = (label, value, className) => {
				facts.appendChild(this.el('dt', '', label));
				facts.appendChild(this.el('dd', className || '', value));
			};

			if (partner.code) {
				fact(this.texts.partnerCode, partner.code, 'cb-map-partner-code');
			}

			if (partner.place) {
				fact(this.texts.basedIn, partner.place, 'cb-map-partner-place');
			}

			fact(this.texts.manager, partner.manager || this.texts.nobodyYet, partner.manager ? 'cb-map-partner-manager' : 'cb-map-partner-manager text-warning-emphasis');

			this.panel.appendChild(facts);

			this.panel.appendChild(this.companyLink(id, 'btn btn-sm btn-outline-secondary cb-map-partner-record', this.texts.openRecord));

			const places = [];

			Object.keys(this.data.countries).forEach((code) => {

				const territory = this.data.countries[code];

				if (territory.partners.indexOf(id) !== -1) {
					places.push([code, '']);
				}

				Object.keys(territory.regions).forEach((regionCode) => {
					if (territory.regions[regionCode].indexOf(id) !== -1) {
						places.push([code, regionCode]);
					}
				});
			});

			this.panel.appendChild(this.el('div', 'cb-map-section-title', (places.length > 0) ? `${this.texts.territory} · ${places.length}` : this.texts.territory));

			if (places.length === 0) {
				this.panel.appendChild(this.el('div', 'small text-body-secondary', this.texts.noTerritoryYet));
			}
			else {
				const list = this.el('ul', 'cb-map-region-list cb-map-partner-places');

				places
					.map((place) => ({ country: place[0], region: place[1], label: this.placeLabel(place[0], place[1]) }))
					.sort((a, b) => a.label.localeCompare(b.label))
					.forEach((place, index) => {
						const item = this.el('li', '');
						const link = this.el('a', 'cb-map-place-link', place.label);
						link.href = '#';
						link.dataset.mapCountry = place.country;
						link.dataset.mapRegion = place.region;
						item.appendChild(link);

						if (this.partnersAt(place.country, place.region).length > 1) {
							item.appendChild(this.el('span', 'badge text-bg-secondary ms-1', this.texts.overlapLegend));
						}

						// A long territory is cut after the first few; the rest is one click away.
						if (index >= PARTNER_PLACES) {
							item.classList.add('cb-map-place-extra');
							item.hidden = true;
						}

						list.appendChild(item);
					});

				this.panel.appendChild(list);

				if (places.length > PARTNER_PLACES) {

					const more = this.el('button', 'btn btn-sm btn-link p-0 mt-1 cb-map-places-toggle', this.texts.showAllPlaces.replace('%s', String(places.length)));
					more.type = 'button';
					more.setAttribute('aria-expanded', 'false');

					more.addEventListener('click', () => {
						const open = (more.getAttribute('aria-expanded') !== 'true');
						list.querySelectorAll('.cb-map-place-extra').forEach((item) => { item.hidden = !open; });
						more.setAttribute('aria-expanded', open ? 'true' : 'false');
						more.textContent = open ? this.texts.showFewerPlaces : this.texts.showAllPlaces.replace('%s', String(places.length));
					});

					this.panel.appendChild(more);
				}
			}

			this.panel.appendChild(this.el('div', 'cb-map-section-title', `${this.docWord()} ${this.texts.ofPartner}`));
			this.panel.appendChild(this.figuresBlock(this.record('partners', id), ['partner']));
		}

		renderOverview() {

			const keys = this.keys();

			this.panel.appendChild(this.el('h3', 'h5 cb-map-place-title', this.texts.overview));

			this.panel.appendChild(this.el('div', 'cb-map-section-title', `${this.docWord()}, ${this.texts.everywhere}`));
			this.panel.appendChild(this.figuresBlock(this.figures.total, ['partner', 'direct']));

			if (this.data.overlaps.length > 0) {

				this.panel.appendChild(this.el('div', 'cb-map-section-title', this.texts.overlaps));
				const list = this.el('ul', 'cb-map-overlap-list');

				this.data.overlaps.forEach((overlap) => {
					const item = this.el('li', '');
					const link = this.el('a', 'cb-map-overlap-link', overlap.label);
					link.href = '#';
					link.dataset.mapCountry = overlap.country_code;
					link.dataset.mapRegion = overlap.region_code;
					item.appendChild(link);
					item.appendChild(document.createTextNode(` - ${Object.keys(overlap.partners).map((id) => overlap.partners[id]).join(', ')}`));
					list.appendChild(item);
				});

				this.panel.appendChild(list);
			}

			this.panel.appendChild(this.el('div', 'cb-map-section-title', this.texts.partners));

			const value = (id) => (this.record('partners', id) || {})[keys.pn] || 0;
			const ids = this.partnerIds().sort((a, b) => value(b) - value(a) || this.data.partners[a].name.localeCompare(this.data.partners[b].name));

			if (ids.length === 0) {
				this.panel.appendChild(this.el('div', 'small text-body-secondary', this.texts.noPartners));
			}

			const shown = (this.showAllPartners || ids.length <= OVERVIEW_PARTNERS + 2) ? ids : ids.slice(0, OVERVIEW_PARTNERS);

			shown.forEach((id) => this.panel.appendChild(this.partnerCard(id)));

			if (shown.length < ids.length) {
				const all = this.el('button', 'btn btn-sm btn-outline-secondary mt-2 cb-map-show-all', this.texts.showAll.replace('%s', String(ids.length)));
				all.type = 'button';
				this.panel.appendChild(all);
			}

			const hints = { country: this.texts.hintCountry, region: this.texts.hintRegion, partner: this.texts.hintPartner };
			this.panel.appendChild(this.el('p', 'small text-body-secondary mt-3 mb-0 cb-map-hint', hints[this.level]));
		}

		// ---------------------------------------------------------------------------------------
		// The table below the map: the server wrote its rows, the figures follow the period.
		// ---------------------------------------------------------------------------------------

		renderTable() {

			const view = this.root.parentNode;
			const section = view.querySelector('.cb-map-table');
			const body = view.querySelector('.cb-map-table-rows');

			if (!section || !body) {
				return;
			}

			const keys = this.keys();
			const overlapping = new Set(this.data.overlaps.map((overlap) => `${overlap.country_code}|${overlap.region_code}`));
			const rows = [];

			Object.keys(this.data.countries).forEach((countryCode) => {

				const country = this.data.countries[countryCode];

				if (country.partners.length > 0) {
					rows.push({ country: countryCode, region: '', partners: country.partners });
				}

				Object.keys(country.regions || {}).forEach((regionCode) => {
					rows.push({ country: countryCode, region: regionCode, partners: country.regions[regionCode] });
				});
			});

			rows.forEach((row) => { row.label = this.placeLabel(row.country, row.region); });
			rows.sort((a, b) => a.label.localeCompare(b.label));

			body.textContent = '';
			section.hidden = (rows.length === 0);

			rows.forEach((row) => {

				const line = this.el('tr', 'cb-map-table-row');
				line.dataset.country = row.country;
				line.dataset.region = row.region;

				const place = this.el('td', '', `${row.label} `);

				if (row.partners.length > 1 || overlapping.has(`${row.country}|${row.region}`)) {
					place.appendChild(this.el('span', 'badge text-bg-secondary cb-map-table-overlap', this.texts.overlapBadge));
				}

				line.appendChild(place);

				const names = this.el('td', '');

				row.partners.filter((id) => this.data.partners[id]).forEach((id, index) => {

					if (index > 0) {
						names.appendChild(document.createTextNode(', '));
					}

					names.appendChild(this.companyLink(id, 'cb-map-table-company', this.data.partners[id].name));
				});

				line.appendChild(names);

				const record = (row.region ? this.record('regions', row.region) : this.record('countries', row.country)) || {};

				[['cb-map-table-partner', keys.pc, keys.pn], ['cb-map-table-direct', keys.dc, keys.dn]].forEach((column) => {

					const cell = this.el('td', `text-end ${column[0]}`, `${this.money.format(record[column[2]] || 0)} `);
					cell.appendChild(this.el('span', 'text-body-secondary', `(${record[column[1]] || 0})`));

					const mark = record.prev ? this.changeMark(this.change(record[column[2]] || 0, record.prev[column[2]] || 0)) : null;

					if (mark) {
						cell.appendChild(document.createTextNode(' '));
						cell.appendChild(mark);
					}

					line.appendChild(cell);
				});

				body.appendChild(line);
			});

			const period = view.querySelector('.cb-map-table-period');

			if (period) {
				period.textContent = `${this.docWord()}, ${this.figures.label}.`;
			}
		}

	}

	/**
	 * @exports configbox/salesPartnerMap
	 */
	const module = {

		/** Called each time the map view is put on the page. */
		initMapEach: function() {

			cbj('.cb-partner-map').each(function() {

				if (this.dataset.mapStarted) {
					return;
				}

				this.dataset.mapStarted = '1';
				new PartnerMap(this).start();
			});
		},

	};

	return module;

});
