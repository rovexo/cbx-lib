/**
 * @module configbox/commerceDashboard
 *
 * The trend part of the dashboard's Commerce panel (views/commerce2dashboard): the figures of the
 * chosen range with the change against the period before, two column charts (order value, split into
 * own sales and sales through partners; quotes, split into those that became orders and the rest) and
 * the same numbers as a table. Plain SVG, no chart library.
 *
 * All three ranges arrive with the page (data-trends, ConfigboxCommerce2Dashboard::getTrends()), so
 * the range switch redraws without asking the server. Colours are the --cb-chart-* tokens of
 * admin-theme.css (validated for light and dark, see docs/technical/com_configbox_commerce_dashboard.md).
 *
 * The latest quotes and orders open in a dialog over the panel (openRecord()): the record's own
 * screen without the back office around it (in_modal=1&tmpl=component) in a frame, with a link to the
 * full record. A click with a modifier key, or the middle button, still opens the record the usual way.
 */
define(['bootstrap', 'kenedo'], function(bootstrap, kenedo) {
	'use strict';

	const SVG_NS = 'http://www.w3.org/2000/svg';
	const STORAGE_KEY = 'cbCommerceDashboardRange';
	const PLOT_HEIGHT = 160;
	const AXIS_HEIGHT = 22;
	const LEFT = 48;
	const TOP = 8;
	const BAR_MAX = 24;
	const GAP = 2;
	const RADIUS = 4;

	let resizeBound = false;

	/**
	 * @param {string} name
	 * @param {Object} attributes
	 * @returns {SVGElement}
	 */
	function svgEl(name, attributes) {
		const element = document.createElementNS(SVG_NS, name);
		Object.keys(attributes || {}).forEach((key) => element.setAttribute(key, attributes[key]));
		return element;
	}

	/**
	 * @param {string} tag
	 * @param {string} [className]
	 * @param {string} [text]
	 * @returns {HTMLElement}
	 */
	function htmlEl(tag, className, text) {
		const element = document.createElement(tag);
		if (className) {
			element.className = className;
		}
		if (text !== undefined && text !== null) {
			element.textContent = text;
		}
		return element;
	}

	/** @returns {string} The page's language, for number and date formats */
	function locale() {
		return document.documentElement.lang || 'en';
	}

	/** @param {string} iso YYYY-MM-DD, a store-zone date @returns {Date} that date at local midnight */
	function parseDay(iso) {
		const parts = iso.split('-').map(Number);
		return new Date(parts[0], parts[1] - 1, parts[2]);
	}

	/**
	 * A path for one column segment: square at the bottom, rounded at the top when it is the top one.
	 */
	function segmentPath(x, y, width, height, roundTop) {
		const r = roundTop ? Math.min(RADIUS, width / 2, height) : 0;
		return 'M' + x + ',' + (y + height) +
			'V' + (y + r) +
			(r ? 'Q' + x + ',' + y + ' ' + (x + r) + ',' + y : '') +
			'H' + (x + width - r) +
			(r ? 'Q' + (x + width) + ',' + y + ' ' + (x + width) + ',' + (y + r) : '') +
			'V' + (y + height) + 'Z';
	}

	/** @returns {number[]} Round tick values from 0 to at least max */
	function niceTicks(max, count, wholeNumbers) {
		if (max <= 0) {
			return [0, 1];
		}
		const rough = max / count;
		const magnitude = Math.pow(10, Math.floor(Math.log10(rough)));
		const steps = [1, 2, 2.5, 5, 10];
		let step = magnitude;
		for (const candidate of steps) {
			if (candidate * magnitude >= rough) {
				step = candidate * magnitude;
				break;
			}
		}
		// Counts: no tick between two whole numbers (0, 0.25, 0.5 would print as 0, 0, 1).
		if (wholeNumbers) {
			step = Math.max(1, Math.ceil(step));
		}
		const ticks = [];
		for (let value = 0; value < max + step; value += step) {
			ticks.push(value);
			if (value >= max) {
				break;
			}
		}
		return ticks;
	}

	const module = {

		/**
		 * Sets up every Commerce panel on the page that is not set up yet. Runs each time a view with the
		 * panel is injected (the dashboard, a regional sales manager's home).
		 */
		initPanel: function() {

			document.querySelectorAll('.cb-c2dash:not(.cb-c2dash-ready)').forEach((panel) => module.setUp(panel));

			if (resizeBound === false) {
				resizeBound = true;
				let timer = null;
				window.addEventListener('resize', () => {
					clearTimeout(timer);
					timer = setTimeout(() => {
						document.querySelectorAll('.cb-c2dash.cb-c2dash-ready').forEach((panel) => module.drawCharts(panel));
					}, 150);
				});
			}
		},

		/**
		 * @param {HTMLElement} panel
		 */
		setUp: function(panel) {

			panel.classList.add('cb-c2dash-ready');

			let stored = '';
			try {
				stored = window.localStorage.getItem(STORAGE_KEY) || '';
			}
			catch (e) {
				stored = '';
			}

			panel.cbState = {
				trends: JSON.parse(panel.dataset.trends || '{}'),
				texts: JSON.parse(panel.dataset.texts || '{}'),
				symbol: panel.dataset.currencySymbol || '',
				// The language's CURRENCY_FORMAT_PATTERN (ConfigboxCurrencyHelper::getCurrencyPattern()); a
				// chart label must not break between amount and symbol, so spaces become no-break spaces
				pattern: (panel.dataset.currencyPattern || '{symbol} {amount}').replace(/ /g, '\u00a0'),
				split: panel.dataset.showSplit === '1',
				range: ['days', 'weeks', 'months'].includes(stored) ? stored : 'days',
			};

			panel.querySelectorAll('.cb-c2dash-range button').forEach((button) => {
				button.addEventListener('click', () => {
					module.setRange(panel, button.dataset.range);
				});
			});

			const toggle = panel.querySelector('.cb-c2dash-table-toggle');
			toggle?.addEventListener('click', () => {
				const wrap = panel.querySelector('.cb-c2dash-table-wrap');
				const show = wrap.hidden;
				wrap.hidden = !show;
				toggle.setAttribute('aria-expanded', show ? 'true' : 'false');
				toggle.textContent = show ? toggle.dataset.textHide : toggle.dataset.textShow;
			});

			module.setRange(panel, panel.cbState.range);

			panel.querySelectorAll('.cb-c2dash-recent-link[data-modal-url]').forEach((link) => {
				link.addEventListener('click', (event) => {
					if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
						return;
					}
					event.preventDefault();
					module.openRecord(panel, link);
				});
			});
		},

		/**
		 * Opens a latest quote or order in the dialog: the record's screen in a frame, a heading naming
		 * it, the link to the full record and a close button. One dialog element, reused (see
		 * kenedo.getReusableModal()); the frame is emptied on close so a record never flashes up again.
		 *
		 * Escape closes it also while the frame has the keyboard: key presses inside the frame never
		 * reach Bootstrap on this page, so the frame's own document is listened to (same origin).
		 * Focus goes back to the link the dialog was opened from.
		 *
		 * @param {HTMLElement} panel
		 * @param {HTMLAnchorElement} link
		 */
		openRecord: function(panel, link) {

			const texts = panel.cbState.texts;

			const modal = kenedo.getReusableModal(
				'cb-c2dash-record-modal',
				'<div class="modal cb-modal cb-c2dash-record-modal" tabindex="-1" aria-labelledby="cb-c2dash-record-title" aria-modal="true" role="dialog">' +
					'<div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">' +
						'<div class="modal-content">' +
							'<div class="modal-header">' +
								'<h2 class="modal-title cb-c2dash-record-title" id="cb-c2dash-record-title"></h2>' +
								'<a class="btn btn-sm btn-outline-secondary cb-c2dash-record-full" target="_top" href="#"><span class="fa fa-external-link-alt" aria-hidden="true"></span> <span class="cb-c2dash-record-full-text"></span></a>' +
								'<button type="button" class="btn btn-link cb-c2dash-record-close" data-bs-dismiss="modal"><span class="fa fa-times" aria-hidden="true"></span></button>' +
							'</div>' +
							'<div class="modal-body cb-c2dash-record-body">' +
								'<div class="cb-c2dash-record-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <span class="cb-c2dash-record-loading-text"></span></div>' +
								'<iframe class="cb-c2dash-record-frame" title=""></iframe>' +
							'</div>' +
						'</div>' +
					'</div>' +
				'</div>'
			).get(0);

			const frame = modal.querySelector('.cb-c2dash-record-frame');
			const title = link.dataset.modalTitle || link.textContent;

			modal.querySelector('.cb-c2dash-record-title').textContent = title;
			modal.querySelector('.cb-c2dash-record-full').setAttribute('href', link.getAttribute('href'));
			modal.querySelector('.cb-c2dash-record-full-text').textContent = texts.modalOpenFull || '';
			modal.querySelector('.cb-c2dash-record-close').setAttribute('aria-label', texts.modalClose || '');
			modal.querySelector('.cb-c2dash-record-loading-text').textContent = texts.modalLoading || '';
			frame.setAttribute('title', title);

			const instance = bootstrap.Modal.getOrCreateInstance(modal, { keyboard: true, backdrop: true });

			if (!modal.cbBound) {
				modal.cbBound = true;

				frame.addEventListener('load', () => {
					if (frame.getAttribute('src') === 'about:blank') {
						return;
					}
					modal.classList.remove('cb-c2dash-record-is-loading');
					try {
						frame.contentWindow.document.addEventListener('keydown', (event) => {
							if (event.key === 'Escape') {
								bootstrap.Modal.getInstance(modal)?.hide();
							}
						});
					}
					catch (e) {
						// Not the same origin after a navigation inside the frame: Escape works once the
						// focus is back on this page.
					}
				});

				// The record in the frame closes the dialog itself on Save and Close and on Cancel, and
				// says when it saved (kenedo.isInFrameDialog()) - it cannot reach this dialog directly.
				window.addEventListener('message', (message) => {
					if (message.origin !== window.location.origin || message.source !== frame.contentWindow) {
						return;
					}
					if (message.data === 'cb-iframe-modal-saved') {
						modal.cbSaved = true;
					}
					if (message.data === 'cb-close-iframe-modal') {
						bootstrap.Modal.getInstance(modal)?.hide();
					}
				});

				// Bootstrap 5 dispatches native events.
				modal.addEventListener('hidden.bs.modal', () => {
					frame.setAttribute('src', 'about:blank');
					const opener = modal.cbOpener;
					modal.cbOpener = null;
					opener?.focus();
					// A saved record can change a status or a value: the panel is drawn anew.
					if (modal.cbSaved && modal.cbPanel) {
						modal.cbSaved = false;
						module.refreshPanel(modal.cbPanel, opener);
					}
				});
			}

			modal.cbSaved = false;
			modal.cbPanel = panel;
			modal.cbOpener = link;
			modal.classList.add('cb-c2dash-record-is-loading');
			frame.setAttribute('src', link.dataset.modalUrl);
			instance.show();
		},

		/**
		 * Draws the panel anew after a record was saved in the dialog: the page this panel is on (the
		 * dashboard, a regional sales manager's home) is asked for again without the back office around
		 * it, and its panel takes this one's place. The focus goes to the same record's link. On any
		 * failure the panel simply stays as it was.
		 *
		 * @param {HTMLElement} panel
		 * @param {HTMLElement|null} opener - the link the dialog was opened from
		 */
		refreshPanel: async function(panel, opener) {

			const url = new URL(window.location.href);
			url.hash = '';
			url.searchParams.set('output_mode', 'view_only');

			panel.setAttribute('aria-busy', 'true');
			panel.classList.add('cb-c2dash-refreshing');

			try {
				const response = await fetch(url.toString(), { credentials: 'same-origin' });
				const html = response.ok ? await response.text() : '';
				const fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('.cb-c2dash');

				if (!fresh || !panel.isConnected) {
					return;
				}

				const imported = document.importNode(fresh, true);
				panel.replaceWith(imported);
				module.setUp(imported);

				const row = opener?.closest('.cb-c2dash-recent-item');
				if (row) {
					imported.querySelector('.cb-c2dash-recent-item[data-kind="' + row.dataset.kind + '"][data-id="' + row.dataset.id + '"] .cb-c2dash-recent-link')?.focus();
				}
			}
			catch (e) {
				window.console.warn('The Commerce panel could not be refreshed after a save: ' + e);
			}
			finally {
				panel.removeAttribute('aria-busy');
				panel.classList.remove('cb-c2dash-refreshing');
			}
		},

		/**
		 * @param {HTMLElement} panel
		 * @param {string} range days | weeks | months
		 */
		setRange: function(panel, range) {

			const state = panel.cbState;
			if (!state.trends[range]) {
				return;
			}
			state.range = range;

			try {
				window.localStorage.setItem(STORAGE_KEY, range);
			}
			catch (e) {
				// Private mode: the choice is not remembered, nothing else changes.
			}

			panel.querySelectorAll('.cb-c2dash-range button').forEach((button) => {
				const active = (button.dataset.range === range);
				button.classList.toggle('active', active);
				button.setAttribute('aria-pressed', active ? 'true' : 'false');
			});

			panel.dataset.range = range;
			module.drawKpis(panel);
			module.drawCharts(panel);
			module.drawTable(panel);
		},

		/** @returns {string} An amount with the store currency, no decimals */
		money: function(panel, value) {
			// The minus leads the whole price ("-€ 172"), as ConfigboxCurrencyHelper::applyCurrencyPattern() writes it
			const amount = new Intl.NumberFormat(locale(), {maximumFractionDigits: 0}).format(Math.abs(value));
			const minus = (value < 0 && amount.replace(/[0.,\s  ]/g, '') !== '') ? '-' : '';
			return minus + panel.cbState.pattern.replace('{symbol}', panel.cbState.symbol).replace('{amount}', amount);
		},

		/** @returns {string} A whole number */
		count: function(value) {
			return new Intl.NumberFormat(locale(), {maximumFractionDigits: 0}).format(value);
		},

		/** @returns {string} A share as a percentage */
		percent: function(part, whole) {
			return whole ? new Intl.NumberFormat(locale(), {style: 'percent', maximumFractionDigits: 0}).format(part / whole) : '–';
		},

		/** @returns {string} The axis form of a number: 0, 900, 1.2K, 25K */
		compact: function(value) {
			return new Intl.NumberFormat(locale(), {notation: 'compact', maximumFractionDigits: 1}).format(value);
		},

		/**
		 * @param {Object} bucket
		 * @param {string} range
		 * @param {boolean} long The tooltip's and the table's form
		 * @returns {string} The period a column stands for
		 */
		bucketLabel: function(panel, bucket, range, long) {
			const date = parseDay(bucket.start);
			if (range === 'weeks') {
				const week = panel.cbState.texts.week.replace('%s', bucket.week);
				return long ? week + ' · ' + new Intl.DateTimeFormat(locale(), {day: 'numeric', month: 'short', year: 'numeric'}).format(date) : (panel.cbState.texts.weekShort || 'W%s').replace('%s', bucket.week);
			}
			if (range === 'months') {
				return new Intl.DateTimeFormat(locale(), long ? {month: 'long', year: 'numeric'} : {month: 'short'}).format(date);
			}
			return new Intl.DateTimeFormat(locale(), long ? {weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'} : {day: 'numeric', month: 'short'}).format(date);
		},

		/**
		 * The four figures of the range: order value, orders, quotes, how many quotes became orders -
		 * each against the period before.
		 */
		drawKpis: function(panel) {

			const state = panel.cbState;
			const texts = state.texts;
			const trend = state.trends[state.range];
			const now = trend.current;
			const before = trend.previous;
			const versus = texts['vs' + state.range.charAt(0).toUpperCase() + state.range.slice(1)];

			const kpis = [
				{key: 'value', label: texts.orderValue, now: now.value, before: before.value, format: (v) => module.money(panel, v),
					split: state.split ? texts.own + ' ' + module.money(panel, now.value - now.valuePartner) + ' · ' + texts.partners + ' ' + module.money(panel, now.valuePartner) : ''},
				{key: 'orders', label: texts.orders, now: now.orders, before: before.orders, format: module.count,
					split: state.split ? texts.own + ' ' + module.count(now.orders - now.ordersPartner) + ' · ' + texts.partners + ' ' + module.count(now.ordersPartner) : ''},
				{key: 'quotes', label: texts.quotes, now: now.quotes, before: before.quotes, format: module.count,
					split: state.split ? texts.own + ' ' + module.count(now.quotes - now.quotesPartner) + ' · ' + texts.partners + ' ' + module.count(now.quotesPartner) : ''},
				{key: 'conversion', label: texts.conversion, now: now.quotes ? now.converted / now.quotes : 0, before: before.quotes ? before.converted / before.quotes : 0,
					format: (v) => new Intl.NumberFormat(locale(), {style: 'percent', maximumFractionDigits: 0}).format(v), isRate: true,
					split: module.count(now.converted) + ' / ' + module.count(now.quotes)},
			];

			const target = panel.querySelector('.cb-c2dash-kpis');
			target.textContent = '';

			kpis.forEach((kpi) => {

				const tile = htmlEl('div', 'cb-dash-kpi cb-c2dash-kpi cb-c2dash-kpi-' + kpi.key);
				tile.appendChild(htmlEl('div', 'cb-dash-kpi-label', kpi.label));
				tile.appendChild(htmlEl('div', 'cb-dash-kpi-value', kpi.format(kpi.now)));

				const note = htmlEl('div', 'cb-dash-kpi-note');
				const delta = htmlEl('span', 'cb-dash-kpi-delta');

				if (kpi.isRate) {
					const points = Math.round((kpi.now - kpi.before) * 100);
					delta.textContent = (points > 0 ? '▲ +' : (points < 0 ? '▼ −' : '± ')) + texts.points.replace('%s', String(Math.abs(points)));
					delta.classList.toggle('cb-dash-kpi-delta--up', points > 0);
					delta.classList.toggle('cb-dash-kpi-delta--down', points < 0);
				}
				else if (kpi.before === 0) {
					delta.textContent = (kpi.now === 0) ? texts.noChange : texts.newFigure;
					delta.classList.toggle('cb-dash-kpi-delta--up', kpi.now > 0);
				}
				else {
					const change = (kpi.now - kpi.before) / kpi.before;
					const rounded = Math.round(change * 100);
					delta.textContent = (rounded > 0 ? '▲ +' : (rounded < 0 ? '▼ −' : '± ')) + Math.abs(rounded) + '%';
					delta.classList.toggle('cb-dash-kpi-delta--up', rounded > 0);
					delta.classList.toggle('cb-dash-kpi-delta--down', rounded < 0);
				}

				note.appendChild(delta);
				note.appendChild(document.createTextNode(' ' + versus));
				tile.appendChild(note);

				tile.appendChild(htmlEl('div', 'cb-dash-kpi-note cb-c2dash-kpi-before', texts.previous.replace('%s', kpi.format(kpi.before))));

				if (kpi.split) {
					tile.appendChild(htmlEl('div', 'cb-dash-kpi-note cb-c2dash-kpi-split', kpi.split));
				}

				tile.dataset.now = String(kpi.now);
				tile.dataset.before = String(kpi.before);
				target.appendChild(tile);
			});
		},

		/**
		 * The series of both charts, bottom segment first.
		 * @returns {Object} chart key => {title, series: [{key, label, className, value(bucket)}], tooltip(bucket)}
		 */
		chartDefinitions: function(panel) {

			const state = panel.cbState;
			const texts = state.texts;

			const valueSeries = state.split
				? [
					{key: 'own', label: texts.own, className: 'cb-c2dash-seg--own', value: (b) => b.value - b.valuePartner, format: (v) => module.money(panel, v)},
					{key: 'partners', label: texts.partners, className: 'cb-c2dash-seg--partners', value: (b) => b.valuePartner, format: (v) => module.money(panel, v)},
				]
				: [
					{key: 'value', label: texts.orderValue, className: 'cb-c2dash-seg--own', value: (b) => b.value, format: (v) => module.money(panel, v)},
				];

			return {
				value: {
					title: texts.chartValue,
					series: valueSeries,
					axis: (v) => module.compact(v),
					extra: (b) => [{label: texts.orders, text: module.count(b.orders)}],
					total: state.split ? {label: texts.orderValue, value: (b) => b.value, format: (v) => module.money(panel, v)} : null,
				},
				quotes: {
					title: texts.chartQuotes,
					wholeNumbers: true,
					series: [
						{key: 'converted', label: texts.converted, className: 'cb-c2dash-seg--converted', value: (b) => b.converted, format: module.count},
						{key: 'open', label: texts.notConverted, className: 'cb-c2dash-seg--other', value: (b) => b.quotes - b.converted, format: module.count},
					],
					axis: (v) => module.count(v),
					extra: (b) => [{label: texts.conversionShort, text: module.percent(b.converted, b.quotes)}],
					total: {label: texts.quotes, value: (b) => b.quotes, format: module.count},
				},
			};
		},

		/**
		 * Draws (or redraws, on a resize or a range change) both charts.
		 */
		drawCharts: function(panel) {

			const definitions = module.chartDefinitions(panel);

			panel.querySelectorAll('.cb-c2dash-chart').forEach((figure) => {
				module.drawChart(panel, figure, definitions[figure.dataset.chart]);
			});
		},

		/**
		 * One stacked column chart with its legend, hover and keyboard tooltip.
		 */
		drawChart: function(panel, figure, definition) {

			const state = panel.cbState;
			const range = state.range;
			const buckets = state.trends[range].buckets;

			figure.querySelector('.cb-c2dash-chart-title').textContent = definition.title;

			// Legend for two series and more; one series is named by the title.
			const legend = figure.querySelector('.cb-c2dash-legend');
			legend.textContent = '';
			if (definition.series.length > 1) {
				definition.series.forEach((series) => {
					const item = htmlEl('span', 'cb-c2dash-legend-item');
					const swatch = htmlEl('span', 'cb-c2dash-swatch ' + series.className.replace('seg', 'swatch'));
					item.appendChild(swatch);
					item.appendChild(document.createTextNode(series.label));
					legend.appendChild(item);
				});
			}

			const plot = figure.querySelector('.cb-c2dash-plot');
			plot.textContent = '';

			const totals = buckets.map((bucket) => definition.series.reduce((sum, series) => sum + Math.max(0, series.value(bucket)), 0));
			const max = Math.max(0, ...totals);

			if (max === 0) {
				plot.appendChild(htmlEl('div', 'cb-dash-chart-empty cb-c2dash-empty', state.texts.empty));
				return;
			}

			const width = Math.max(240, plot.clientWidth || 480);
			const plotWidth = width - LEFT - 4;
			const height = TOP + PLOT_HEIGHT + AXIS_HEIGHT;
			const ticks = niceTicks(max, 4, definition.wholeNumbers === true);
			const top = ticks[ticks.length - 1];
			const y = (value) => TOP + PLOT_HEIGHT - (value / top) * PLOT_HEIGHT;
			const band = plotWidth / buckets.length;
			const barWidth = Math.max(2, Math.min(BAR_MAX, band - Math.max(GAP, band * 0.3)));

			const svg = svgEl('svg', {
				width: String(width), height: String(height), viewBox: '0 0 ' + width + ' ' + height,
				class: 'cb-c2dash-svg', role: 'img', tabindex: '0', focusable: 'true',
				'aria-label': definition.title,
			});

			// Grid and y ticks: hairlines, behind everything.
			ticks.forEach((tick) => {
				const lineY = Math.round(y(tick)) + 0.5;
				svg.appendChild(svgEl('line', {x1: String(LEFT), x2: String(width - 4), y1: String(lineY), y2: String(lineY), class: tick === 0 ? 'cb-c2dash-baseline' : 'cb-c2dash-grid'}));
				const label = svgEl('text', {x: String(LEFT - 6), y: String(lineY + 4), 'text-anchor': 'end', class: 'cb-c2dash-tick'});
				label.textContent = definition.axis(tick);
				svg.appendChild(label);
			});

			const highlight = svgEl('rect', {x: '0', y: String(TOP), width: String(band), height: String(PLOT_HEIGHT), class: 'cb-c2dash-hover', visibility: 'hidden'});
			svg.appendChild(highlight);

			// The columns: segments stacked from the baseline, a 2px surface gap between them, the top one rounded.
			const labelEvery = Math.ceil(buckets.length / Math.max(2, Math.floor(plotWidth / 56)));

			buckets.forEach((bucket, index) => {

				const x = LEFT + index * band + (band - barWidth) / 2;
				let base = 0;
				const values = definition.series.map((series) => Math.max(0, series.value(bucket)));
				const lastNonZero = values.reduce((last, value, i) => (value > 0 ? i : last), -1);

				values.forEach((value, i) => {
					if (value <= 0) {
						return;
					}
					const yTop = y(base + value);
					const yBottom = y(base) - (base > 0 ? GAP : 0);
					const segmentHeight = Math.max(1, yBottom - yTop);
					svg.appendChild(svgEl('path', {d: segmentPath(x, yTop, barWidth, segmentHeight, i === lastNonZero), class: 'cb-c2dash-seg ' + definition.series[i].className}));
					base += value;
				});

				if (index % labelEvery === (buckets.length - 1) % labelEvery) {
					const label = svgEl('text', {x: String(LEFT + index * band + band / 2), y: String(TOP + PLOT_HEIGHT + 16), 'text-anchor': 'middle', class: 'cb-c2dash-tick'});
					label.textContent = module.bucketLabel(panel, bucket, range, false);
					svg.appendChild(label);
				}
			});

			// Hit areas: the whole band of a column, taller and wider than the column itself.
			const tooltip = htmlEl('div', 'cb-c2dash-tooltip');
			tooltip.hidden = true;

			const show = (index) => {
				const bucket = buckets[index];
				highlight.setAttribute('x', String(LEFT + index * band));
				highlight.setAttribute('visibility', 'visible');
				module.fillTooltip(panel, tooltip, definition, bucket);
				tooltip.hidden = false;
				const left = LEFT + index * band + band / 2;
				const tooltipWidth = tooltip.offsetWidth;
				tooltip.style.left = Math.max(0, Math.min(width - tooltipWidth, left - tooltipWidth / 2)) + 'px';
				svg.dataset.active = String(index);
			};
			const hide = () => {
				highlight.setAttribute('visibility', 'hidden');
				tooltip.hidden = true;
			};

			buckets.forEach((bucket, index) => {
				const hit = svgEl('rect', {x: String(LEFT + index * band), y: '0', width: String(band), height: String(TOP + PLOT_HEIGHT), class: 'cb-c2dash-hit', 'data-index': String(index)});
				hit.addEventListener('pointerenter', () => show(index));
				svg.appendChild(hit);
			});

			svg.addEventListener('pointerleave', hide);
			svg.addEventListener('blur', hide);
			svg.addEventListener('focus', () => show(svg.dataset.active ? Number(svg.dataset.active) : buckets.length - 1));
			svg.addEventListener('keydown', (event) => {
				const current = svg.dataset.active ? Number(svg.dataset.active) : buckets.length - 1;
				if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
					event.preventDefault();
					show(Math.max(0, Math.min(buckets.length - 1, current + (event.key === 'ArrowLeft' ? -1 : 1))));
				}
				else if (event.key === 'Escape') {
					hide();
				}
			});

			plot.appendChild(svg);
			plot.appendChild(tooltip);
		},

		/**
		 * One period's figures: the values lead, the names follow, each keyed by a short line of its colour.
		 */
		fillTooltip: function(panel, tooltip, definition, bucket) {

			tooltip.textContent = '';
			tooltip.appendChild(htmlEl('div', 'cb-c2dash-tooltip-title', module.bucketLabel(panel, bucket, panel.cbState.range, true)));

			const addRow = (keyClass, valueText, label) => {
				const row = htmlEl('div', 'cb-c2dash-tooltip-row');
				row.appendChild(htmlEl('span', 'cb-c2dash-tooltip-key ' + keyClass));
				row.appendChild(htmlEl('strong', 'cb-c2dash-tooltip-value', valueText));
				row.appendChild(htmlEl('span', 'cb-c2dash-tooltip-label', label));
				tooltip.appendChild(row);
			};

			definition.series.slice().reverse().forEach((series) => {
				addRow(series.className.replace('seg', 'key'), series.format(Math.max(0, series.value(bucket))), series.label);
			});

			if (definition.total) {
				addRow('cb-c2dash-key--none', definition.total.format(definition.total.value(bucket)), definition.total.label);
			}

			definition.extra(bucket).forEach((extra) => addRow('cb-c2dash-key--none', extra.text, extra.label));
		},

		/**
		 * The table view: every figure of the charts, one row per period, the totals at the bottom.
		 */
		drawTable: function(panel) {

			const state = panel.cbState;
			const texts = state.texts;
			const trend = state.trends[state.range];

			const columns = [
				{label: texts.period, cell: (b) => (b.isTotal ? texts.total : module.bucketLabel(panel, b, state.range, true)), head: true},
				{label: texts.orders, cell: (b) => module.count(b.orders)},
				{label: texts.orderValue, cell: (b) => module.money(panel, b.value)},
			];

			if (state.split) {
				columns.push({label: texts.own, cell: (b) => module.money(panel, b.value - b.valuePartner)});
				columns.push({label: texts.partners, cell: (b) => module.money(panel, b.valuePartner)});
			}

			columns.push({label: texts.quotes, cell: (b) => module.count(b.quotes)});
			columns.push({label: texts.conversion, cell: (b) => module.count(b.converted)});
			columns.push({label: texts.conversionShort, cell: (b) => module.percent(b.converted, b.quotes)});

			const table = htmlEl('table', 'table table-sm cb-c2dash-table');
			const head = htmlEl('thead');
			const headRow = htmlEl('tr');
			columns.forEach((column) => headRow.appendChild(htmlEl('th', '', column.label)));
			head.appendChild(headRow);
			table.appendChild(head);

			const body = htmlEl('tbody');
			const rows = trend.buckets.concat([Object.assign({isTotal: true}, trend.current)]);
			rows.forEach((bucket) => {
				const row = htmlEl('tr', bucket.isTotal ? 'cb-c2dash-table-total' : '');
				columns.forEach((column) => row.appendChild(htmlEl(column.head ? 'th' : 'td', '', column.cell(bucket))));
				body.appendChild(row);
			});
			table.appendChild(body);

			const wrap = panel.querySelector('.cb-c2dash-table-wrap');
			wrap.textContent = '';
			wrap.appendChild(table);
		},

	};

	return module;

});
