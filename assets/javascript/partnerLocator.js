/**
 * @module configbox/partnerLocator
 *
 * The storefront's dealer locator (views/partnerlocator, ConfigboxPartnerLocator).
 *
 * The page arrives complete: the search form, every listed sales partner with its details, and one
 * contact form. This script adds what needs a browser:
 *
 *   the map     OwnMap - an SVG world map drawn from the outlines the back office's territory map uses
 *               (assets/geo/world.json, pre-projected to Equal Earth; state borders from
 *               assets/geo/regions/<CC>.json once zoomed in). Pins keep their size at every zoom and
 *               gather into numbered circles where they would overlap. Or GoogleMap - Google Maps with
 *               the store's key. Both offer the same few methods, so the rest does not care which.
 *   the search  a postal code (and country) is located by the server (task locate, which asks the
 *               store's geocoder and caches); the list is then sorted by distance. Without an answer,
 *               the partners' postal codes are compared with the one searched for. The browser's own
 *               location sorts directly, and fills in the country and postal code (task reverse).
 *   details     a partner's card replaces the list (with its logo, address, phone, website and the
 *               contact form); #dealer-<id> in the address opens it directly.
 *   messages    the contact form is sent as JSON (task sendMessage; the form token is in the form).
 *
 * The projection constants are those of build/build-map-outlines.py - change one, change both.
 */
define(['configbox/tomselect', 'configbox/fielderrors', 'configbox/dialogHost', 'bootstrap', 'configbox/consent'], function(tomselect, fieldErrors, dialogHost, bootstrap, consent) {

	"use strict";

	// Equal Earth, scaled to the 10000 unit wide canvas of assets/geo/world.json.
	const A1 = 1.340264, A2 = -0.081106, A3 = 0.000893, A4 = 0.003796;
	const M = Math.sqrt(3) / 2;
	const XMAX = 2.70663, YMAX = 1.31736;
	const WIDTH = 10000;
	const SCALE = WIDTH / (2 * XMAX);
	const HEIGHT = Math.round(2 * YMAX * SCALE);

	/** Countries whose people think in miles */
	const MILES = ['US', 'GB', 'LR', 'MM'];

	/** Pins closer than this (screen pixels) are shown as one numbered circle */
	const CLUSTER_PX = 30;

	/** Narrowest view (map units, ~1 unit = 4 km): about a city and its surroundings */
	const MIN_VIEW_W = 36;

	/** Narrowest view a search or a selection zooms to by itself (~1500 km): the outlines are simplified,
	 *  so closer in there is little to see but one colour - the neighbouring countries give the place. */
	const MIN_FIT_W = 380;

	/** Below this view width the state borders of the countries in view are drawn */
	const REGIONS_BELOW_W = 1400;

	const SVG_NS = 'http://www.w3.org/2000/svg';

	/**
	 * @param {number} lng
	 * @param {number} lat
	 * @returns {{x: number, y: number}} map units
	 */
	function project(lng, lat) {
		const lam = Math.max(-180, Math.min(180, lng)) * Math.PI / 180;
		const phi = Math.max(-90, Math.min(90, lat)) * Math.PI / 180;
		const t = Math.asin(M * Math.sin(phi));
		const t2 = t * t;
		const t6 = t2 * t2 * t2;
		const x = lam * Math.cos(t) / (M * (A1 + 3 * A2 * t2 + t6 * (7 * A3 + 9 * A4 * t2)));
		const y = t * (A1 + A2 * t2 + t6 * (A3 + A4 * t2));
		return { x: (x + XMAX) * SCALE, y: (YMAX - y) * SCALE };
	}

	function distanceKm(lat1, lng1, lat2, lng2) {
		const rad = Math.PI / 180;
		const a = Math.sin((lat2 - lat1) * rad / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lng2 - lng1) * rad / 2) ** 2;
		return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
	}

	function format(text, value) {
		return String(text).replace('%s', value);
	}

	function svg(name, attributes) {
		const element = document.createElementNS(SVG_NS, name);
		Object.keys(attributes || {}).forEach((key) => element.setAttribute(key, attributes[key]));
		return element;
	}

	function easeInOut(t) {
		return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
	}

	function prefersReducedMotion() {
		return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	}

	/**
	 * @param {HTMLButtonElement} button
	 * @param {boolean} busy
	 */
	function setBusy(button, busy) {
		button.classList.toggle('is-busy', busy);
		button.disabled = busy;
		button.setAttribute('aria-busy', busy ? 'true' : 'false');
	}

	/**
	 * GET or POST to one of the page's JSON tasks.
	 *
	 * @param {string} url
	 * @param {Object<string, string>|FormData} data
	 * @param {string} method
	 * @returns {Promise<{status: number, json: Object}>}
	 */
	async function request(url, data, method) {

		const target = new URL(url, window.location.href);
		const options = { method: method || 'GET', credentials: 'same-origin', headers: { 'Accept': 'application/json' } };

		if (options.method === 'GET') {
			Object.keys(data || {}).forEach((key) => target.searchParams.set(key, data[key]));
		}
		else {
			options.body = data;
		}

		target.searchParams.set('output_mode', 'view_only');

		const response = await fetch(target.toString(), options);
		let json = null;
		try {
			json = await response.json();
		}
		catch (e) {
			json = null;
		}

		return { status: response.status, json: json };
	}

	// =============================================================================================
	// The built-in map
	// =============================================================================================

	class OwnMap {

		/**
		 * @param {HTMLElement} element .cb-locator-map
		 * @param {Object} config the page's map config
		 * @param {Object} handlers onSelect(id)
		 */
		constructor(element, config, handlers) {
			this.element = element;
			this.config = config;
			this.handlers = handlers;
			this.svg = element.querySelector('.cb-locator-svg');
			this.viewport = this.svg.querySelector('.cb-locator-viewport');
			this.overlay = this.svg.querySelector('.cb-locator-overlay');
			this.tip = element.querySelector('.cb-locator-tip');
			this.world = null;
			this.view = { x: 0, y: 0, w: WIDTH, h: HEIGHT };
			this.ratio = 1.6;
			this.pins = [];
			this.origin = null;
			this.selected = 0;
			this.hovered = 0;
			this.regionsLoaded = {};
			this.partnerCountries = {};
			this.animation = 0;
		}

		async load() {

			const response = await fetch(this.config.urlWorld, { credentials: 'same-origin' });

			if (!response.ok) {
				throw new Error('world.json: HTTP ' + response.status);
			}

			this.world = await response.json();
			this.layout();
			this.drawBackground();
			this.drawCountries();
			this.bind();
			this.view = this.clamp({ x: 0, y: 0, w: WIDTH, h: WIDTH / this.ratio });
			this.apply();
		}

		/** @returns {boolean} whether the stage changed its proportions */
		layout() {
			const rect = this.svg.getBoundingClientRect();
			const ratio = (rect.width > 0 && rect.height > 0) ? rect.width / rect.height : this.ratio;
			const changed = Math.abs(ratio - this.ratio) > 0.001;
			this.ratio = ratio;
			this.pixelWidth = rect.width || 600;
			return changed;
		}

		drawBackground() {

			// The outline of the projected world - the sea - and a graticule every 30 degrees.
			const edge = [];
			for (let lat = -90; lat <= 90; lat += 2) {
				const p = project(-180, lat);
				edge.push(p.x.toFixed(1) + ',' + p.y.toFixed(1));
			}
			for (let lat = 90; lat >= -90; lat -= 2) {
				const p = project(180, lat);
				edge.push(p.x.toFixed(1) + ',' + p.y.toFixed(1));
			}
			this.svg.querySelector('.cb-locator-globe').setAttribute('d', 'M' + edge.join('L') + 'Z');

			const graticule = this.svg.querySelector('.cb-locator-graticule');
			for (let lat = -60; lat <= 60; lat += 30) {
				const points = [];
				for (let lng = -180; lng <= 180; lng += 5) {
					const p = project(lng, lat);
					points.push(p.x.toFixed(1) + ',' + p.y.toFixed(1));
				}
				graticule.appendChild(svg('polyline', { points: points.join(' ') }));
			}
			for (let lng = -150; lng <= 150; lng += 30) {
				const points = [];
				for (let lat = -90; lat <= 90; lat += 5) {
					const p = project(lng, lat);
					points.push(p.x.toFixed(1) + ',' + p.y.toFixed(1));
				}
				graticule.appendChild(svg('polyline', { points: points.join(' ') }));
			}
		}

		drawCountries() {

			const group = this.svg.querySelector('.cb-locator-countries');
			const fragment = document.createDocumentFragment();

			Object.keys(this.world.countries).forEach((code) => {
				const country = this.world.countries[code];
				const path = svg('path', { d: country.d, 'data-code': code });
				path.classList.add('cb-locator-country');
				fragment.appendChild(path);
			});

			group.appendChild(fragment);
			this.markPartnerCountries();
		}

		markPartnerCountries() {
			if (!this.world) {
				return;
			}
			this.svg.querySelectorAll('.cb-locator-country').forEach((path) => {
				path.classList.toggle('has-partners', !!this.partnerCountries[path.dataset.code]);
			});
		}

		/**
		 * @param {Object[]} partners id, name, lat, lng, country
		 */
		setPins(partners) {

			this.pins = partners.filter((p) => p.lat !== null && p.lng !== null).map((p) => {
				const point = project(p.lng, p.lat);
				return { id: p.id, name: p.name, x: point.x, y: point.y };
			});

			this.partnerCountries = {};
			partners.forEach((p) => {
				if (p.country) {
					this.partnerCountries[p.country] = true;
				}
			});

			this.markPartnerCountries();
			this.renderOverlay();
		}

		/** @param {{lat: number, lng: number}|null} origin */
		setOrigin(origin) {
			this.origin = origin ? Object.assign({}, origin, project(origin.lng, origin.lat)) : null;
			this.renderOverlay();
		}

		select(id) {
			this.selected = id || 0;
			this.renderOverlay();
		}

		hover(id) {
			this.hovered = id || 0;
			this.overlay.querySelectorAll('.cb-locator-pin').forEach((pin) => {
				pin.classList.toggle('is-hovered', Number(pin.dataset.id) === this.hovered);
			});
		}

		/**
		 * Moves the view so all these points are in it, with room around them.
		 *
		 * @param {Array<{lat: number, lng: number}>} points
		 * @param {boolean} animate
		 */
		fit(points, animate) {

			const projected = points.filter((p) => p && p.lat !== null && p.lng !== null).map((p) => project(p.lng, p.lat));

			if (projected.length === 0) {
				this.moveTo(this.clamp({ x: 0, y: 0, w: WIDTH, h: WIDTH / this.ratio }), animate);
				return;
			}

			const box = [
				Math.min(...projected.map((p) => p.x)), Math.min(...projected.map((p) => p.y)),
				Math.max(...projected.map((p) => p.x)), Math.max(...projected.map((p) => p.y)),
			];

			// Room for the pins (they stand up from their point) and the map around them.
			const margin = 1.9;
			let w = Math.max((box[2] - box[0]) * margin, (box[3] - box[1]) * margin * this.ratio, MIN_FIT_W);
			w = Math.min(w, WIDTH);
			const h = w / this.ratio;

			this.moveTo(this.clamp({
				x: (box[0] + box[2]) / 2 - w / 2,
				y: (box[1] + box[3]) / 2 - h / 2 - h * 0.04,
				w: w,
				h: h,
			}), animate);
		}

		/**
		 * @param {string} code
		 * @param {boolean} animate
		 */
		fitCountry(code, animate) {
			const country = this.world && this.world.countries[code];
			if (!country || !country.b) {
				return false;
			}
			const b = country.b;
			const w = Math.min(WIDTH, Math.max((b[2] - b[0]) * 1.3, (b[3] - b[1]) * 1.3 * this.ratio, MIN_FIT_W));
			const h = w / this.ratio;
			this.moveTo(this.clamp({ x: (b[0] + b[2]) / 2 - w / 2, y: (b[1] + b[3]) / 2 - h / 2, w: w, h: h }), animate);
			return true;
		}

		/**
		 * @param {number} lng
		 * @param {number} lat
		 * @returns {string} the country code at a point, '' over the sea
		 */
		countryAt(lng, lat) {
			if (!this.world || typeof this.svg.createSVGPoint !== 'function') {
				return '';
			}
			const p = project(lng, lat);
			const point = this.svg.createSVGPoint();
			point.x = p.x;
			point.y = p.y;
			const match = Array.from(this.svg.querySelectorAll('.cb-locator-country')).find((path) => typeof path.isPointInFill === 'function' && path.isPointInFill(point));
			return match ? match.dataset.code : '';
		}

		clamp(view) {
			const w = Math.max(MIN_VIEW_W, Math.min(WIDTH, view.w));
			const h = w / this.ratio;
			let x = view.x + (view.w - w) / 2;
			let y = view.y + (view.h - h) / 2;
			// Keep the world in view: no panning off into nothing.
			x = (w >= WIDTH) ? (WIDTH - w) / 2 : Math.max(0, Math.min(WIDTH - w, x));
			y = (h >= HEIGHT) ? (HEIGHT - h) / 2 : Math.max(0, Math.min(HEIGHT - h, y));
			return { x: x, y: y, w: w, h: h };
		}

		moveTo(target, animate) {

			cancelAnimationFrame(this.animation);

			if (!animate || prefersReducedMotion()) {
				this.view = target;
				this.apply();
				return;
			}

			const from = Object.assign({}, this.view);
			const started = performance.now();
			const duration = 650;

			// Zooming is smoother in log space: equal steps in apparent scale.
			const step = (now) => {
				const t = Math.min(1, (now - started) / duration);
				const e = easeInOut(t);
				const w = Math.exp(Math.log(from.w) + (Math.log(target.w) - Math.log(from.w)) * e);
				const cx = (from.x + from.w / 2) + ((target.x + target.w / 2) - (from.x + from.w / 2)) * e;
				const cy = (from.y + from.h / 2) + ((target.y + target.h / 2) - (from.y + from.h / 2)) * e;
				this.view = { x: cx - w / 2, y: cy - w / this.ratio / 2, w: w, h: w / this.ratio };
				this.apply();
				if (t < 1) {
					this.animation = requestAnimationFrame(step);
				}
				else {
					this.view = target;
					this.apply();
					this.loadVisibleRegions();
				}
			};

			this.animation = requestAnimationFrame(step);
		}

		zoomBy(factor, around, animate) {
			const center = around || { x: this.view.x + this.view.w / 2, y: this.view.y + this.view.h / 2 };
			const w = this.view.w / factor;
			const h = w / this.ratio;
			const target = this.clamp({
				x: center.x - (center.x - this.view.x) / this.view.w * w,
				y: center.y - (center.y - this.view.y) / this.view.h * h,
				w: w, h: h,
			});
			this.moveTo(target, animate);
		}

		apply() {
			const v = this.view;
			this.svg.setAttribute('viewBox', `${v.x} ${v.y} ${v.w} ${v.h}`);
			// Lines stay hairlines at every zoom.
			this.svg.style.setProperty('--cb-locator-unit', String(v.w / this.pixelWidth));
			this.svg.classList.toggle('is-zoomed', v.w < REGIONS_BELOW_W);
			this.element.querySelector('.cb-locator-zoom-in').disabled = v.w <= MIN_VIEW_W + 0.5;
			this.element.querySelector('.cb-locator-zoom-out').disabled = v.w >= WIDTH - 1;
			this.renderOverlay();
		}

		/** The pins, at a constant size on screen, gathered where they would overlap. */
		renderOverlay() {

			if (!this.world) {
				return;
			}

			const k = this.view.w / this.pixelWidth;
			const fragment = document.createDocumentFragment();

			// Gather, greedily, in screen space - the selected pin always stands alone.
			const clusters = [];
			const ordered = this.pins.slice().sort((a, b) => (b.id === this.selected) - (a.id === this.selected));
			ordered.forEach((pin) => {
				const sx = (pin.x - this.view.x) / k;
				const sy = (pin.y - this.view.y) / k;
				const near = (pin.id === this.selected) ? null : clusters.find((c) => !c.fixed && Math.hypot(c.sx - sx, c.sy - sy) < CLUSTER_PX);
				if (near) {
					near.members.push(pin);
					near.sx = (near.sx * (near.members.length - 1) + sx) / near.members.length;
					near.sy = (near.sy * (near.members.length - 1) + sy) / near.members.length;
				}
				else {
					clusters.push({ sx: sx, sy: sy, members: [pin], fixed: pin.id === this.selected });
				}
			});

			if (this.origin) {
				const you = svg('g', { class: 'cb-locator-origin', transform: `translate(${this.origin.x} ${this.origin.y}) scale(${k})` });
				you.appendChild(svg('circle', { class: 'cb-locator-origin-pulse', r: 9 }));
				you.appendChild(svg('circle', { class: 'cb-locator-origin-dot', r: 6 }));
				fragment.appendChild(you);
			}

			clusters.forEach((cluster) => {

				const x = this.view.x + cluster.sx * k;
				const y = this.view.y + cluster.sy * k;

				if (cluster.members.length > 1) {
					const group = svg('g', { class: 'cb-locator-cluster', transform: `translate(${x} ${y}) scale(${k})`, tabindex: '0', role: 'button' });
					const label = format(this.config.texts.partnersHere, cluster.members.length);
					group.setAttribute('aria-label', label);
					group.dataset.tip = label;
					group.appendChild(svg('circle', { class: 'cb-locator-cluster-halo', r: 19 }));
					group.appendChild(svg('circle', { class: 'cb-locator-cluster-body', r: 14 }));
					const text = svg('text', { 'text-anchor': 'middle', dy: '0.35em' });
					text.textContent = String(cluster.members.length);
					group.appendChild(text);
					group.addEventListener('click', (event) => {
						event.stopPropagation();
						this.fit(cluster.members.map((m) => this.unproject(m)), true);
					});
					group.addEventListener('keydown', (event) => {
						if (event.key === 'Enter' || event.key === ' ') {
							event.preventDefault();
							this.fit(cluster.members.map((m) => this.unproject(m)), true);
						}
					});
					fragment.appendChild(group);
					return;
				}

				const pin = cluster.members[0];
				const group = svg('g', { class: 'cb-locator-pin', transform: `translate(${x} ${y}) scale(${k})`, tabindex: '0', role: 'button', 'aria-label': pin.name });
				group.dataset.id = String(pin.id);
				group.dataset.tip = pin.name;
				group.classList.toggle('is-selected', pin.id === this.selected);
				group.classList.toggle('is-hovered', pin.id === this.hovered);
				group.appendChild(svg('ellipse', { class: 'cb-locator-pin-shadow', cx: 0, cy: 0, rx: 6, ry: 2.2 }));
				group.appendChild(svg('path', { class: 'cb-locator-pin-body', d: 'M0 0C-1.6-5.4-11-11.6-11-20.4A11 11 0 1 1 11-20.4C11-11.6 1.6-5.4 0 0Z' }));
				group.appendChild(svg('circle', { class: 'cb-locator-pin-eye', cx: 0, cy: -20.4, r: 4.2 }));
				group.addEventListener('click', (event) => {
					event.stopPropagation();
					this.handlers.onSelect(pin.id);
				});
				group.addEventListener('keydown', (event) => {
					if (event.key === 'Enter' || event.key === ' ') {
						event.preventDefault();
						this.handlers.onSelect(pin.id);
					}
				});
				fragment.appendChild(group);

				// The open partner's name beside its pin.
				if (pin.id === this.selected) {
					const label = svg('g', { class: 'cb-locator-label', transform: `translate(${x} ${y}) scale(${k})`, 'aria-hidden': 'true' });
					label.appendChild(svg('rect', { x: 16, y: -36, height: 26, rx: 13 }));
					const text = svg('text', { x: 28, y: -18 });
					text.textContent = pin.name;
					label.appendChild(text);
					fragment.appendChild(label);
				}
			});

			this.overlay.replaceChildren(fragment);

			// The label's pill fits its text, which has to be on the page to be measured.
			const label = this.overlay.querySelector('.cb-locator-label');
			if (label) {
				const width = label.querySelector('text').getComputedTextLength();
				const rect = label.querySelector('rect');
				const text = label.querySelector('text');
				const pill = width + 24;
				rect.setAttribute('width', String(pill));
				// The name stays on the map: right of the pin, else left of it, else above it (a phone)
				const box = this.svg.getBoundingClientRect();
				const drawn = label.getBoundingClientRect();
				const unit = drawn.width / pill;
				const pinX = drawn.left - 16 * unit;
				const fits = (start) => pinX + start * unit >= box.left + 8 && pinX + (start + pill) * unit <= box.right - 8;
				let start = 16;
				let top = -36;
				if (!fits(start)) {
					start = -16 - pill;
					if (!fits(start)) {
						start = Math.min(Math.max(-pill / 2, (box.left + 8 - pinX) / unit), (box.right - 8 - pinX) / unit - pill);
						top = -66;
					}
				}
				rect.setAttribute('x', String(start));
				rect.setAttribute('y', String(top));
				text.setAttribute('x', String(start + 12));
				text.setAttribute('y', String(top + 18));
			}
		}

		/** The latitude/longitude of a projected pin, for fit() - kept on the pin when it was made. */
		unproject(pin) {
			const partner = this.handlers.getPartner(pin.id);
			return partner ? { lat: partner.lat, lng: partner.lng } : null;
		}

		/** The state borders of the countries in view, once zoomed in - only those with sales partners. */
		async loadVisibleRegions() {

			if (!this.world || this.view.w >= REGIONS_BELOW_W) {
				return;
			}

			const v = this.view;
			const codes = Object.keys(this.partnerCountries).filter((code) => {
				const country = this.world.countries[code];
				return country && country.r && !this.regionsLoaded[code] && country.b
					&& country.b[0] < v.x + v.w && country.b[2] > v.x && country.b[1] < v.y + v.h && country.b[3] > v.y;
			});

			for (const code of codes) {
				this.regionsLoaded[code] = true;
				try {
					const response = await fetch(this.config.urlRegions.replace('__CODE__', code), { credentials: 'same-origin' });
					if (!response.ok) {
						continue;
					}
					const regions = await response.json();
					const group = this.svg.querySelector('.cb-locator-regions');
					Object.keys(regions).forEach((regionCode) => {
						if (regions[regionCode] && regions[regionCode].d) {
							group.appendChild(svg('path', { d: regions[regionCode].d, class: 'cb-locator-region' }));
						}
					});
				}
				catch (e) {
					// Borders of states are a nicety; the map works without them.
				}
			}
		}

		pointOf(event) {
			const rect = this.svg.getBoundingClientRect();
			return {
				x: this.view.x + (event.clientX - rect.left) / rect.width * this.view.w,
				y: this.view.y + (event.clientY - rect.top) / rect.height * this.view.h,
			};
		}

		showTip(event) {
			const target = event.target.closest('[data-tip]');
			if (!target) {
				this.tip.hidden = true;
				return;
			}
			const rect = this.element.getBoundingClientRect();
			this.tip.textContent = target.dataset.tip;
			this.tip.hidden = false;
			this.tip.style.left = (event.clientX - rect.left) + 'px';
			this.tip.style.top = (event.clientY - rect.top) + 'px';
		}

		bind() {

			this.element.querySelector('.cb-locator-zoom-in').addEventListener('click', () => this.zoomBy(2, null, true));
			this.element.querySelector('.cb-locator-zoom-out').addEventListener('click', () => this.zoomBy(0.5, null, true));
			this.element.querySelector('.cb-locator-zoom-reset').addEventListener('click', () => this.handlers.onReset());

			// The page scrolls past the map; with Ctrl (or ⌘) held, or a pinch on a touchpad, the wheel zooms.
			this.svg.addEventListener('wheel', (event) => {
				if (!event.ctrlKey && !event.metaKey) {
					return;
				}
				event.preventDefault();
				cancelAnimationFrame(this.animation);
				this.zoomBy(Math.exp(-event.deltaY * 0.004), this.pointOf(event), false);
				clearTimeout(this.regionTimer);
				this.regionTimer = setTimeout(() => this.loadVisibleRegions(), 250);
			}, { passive: false });

			this.svg.addEventListener('dblclick', (event) => {
				event.preventDefault();
				this.zoomBy(2, this.pointOf(event), true);
			});

			// Drag to move the map. Two fingers move and zoom it; one finger scrolls the page.
			const touches = new Map();
			let drag = null;
			let pinch = null;

			const span = () => {
				const [a, b] = Array.from(touches.values());
				return { dist: Math.hypot(a.x - b.x, a.y - b.y) || 1, x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
			};

			this.svg.addEventListener('pointerdown', (event) => {
				if (event.pointerType === 'mouse' && event.button !== 0) {
					return;
				}
				touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
				if (event.pointerType === 'mouse') {
					drag = { x: event.clientX, y: event.clientY, view: Object.assign({}, this.view), moved: false };
				}
				else if (touches.size === 2) {
					pinch = Object.assign(span(), { view: Object.assign({}, this.view) });
				}
			});

			this.svg.addEventListener('pointermove', (event) => {

				if (touches.has(event.pointerId)) {
					touches.set(event.pointerId, { x: event.clientX, y: event.clientY });
				}

				if (pinch && touches.size === 2) {
					event.preventDefault();
					const now = span();
					const rect = this.svg.getBoundingClientRect();
					const w = pinch.view.w * pinch.dist / now.dist;
					const ax = pinch.view.x + (pinch.x - rect.left) / rect.width * pinch.view.w;
					const ay = pinch.view.y + (pinch.y - rect.top) / rect.height * pinch.view.h;
					this.view = this.clamp({
						x: ax - (now.x - rect.left) / rect.width * w,
						y: ay - (now.y - rect.top) / rect.height * (w / this.ratio),
						w: w, h: w / this.ratio,
					});
					this.apply();
					return;
				}

				if (drag) {
					const dx = event.clientX - drag.x;
					const dy = event.clientY - drag.y;
					if (!drag.moved && Math.hypot(dx, dy) < 4) {
						return;
					}
					if (!drag.moved) {
						drag.moved = true;
						this.svg.setPointerCapture(event.pointerId);
						this.svg.classList.add('is-dragging');
					}
					const k = this.view.w / this.svg.getBoundingClientRect().width;
					this.view = this.clamp({ x: drag.view.x - dx * k, y: drag.view.y - dy * k, w: drag.view.w, h: drag.view.h });
					this.apply();
					return;
				}

				if (event.pointerType === 'mouse') {
					this.showTip(event);
				}
			});

			const release = (event) => {
				touches.delete(event.pointerId);
				if (touches.size < 2 && pinch) {
					pinch = null;
					this.loadVisibleRegions();
				}
				if (drag && drag.moved) {
					this.loadVisibleRegions();
				}
				drag = null;
				this.svg.classList.remove('is-dragging');
			};

			this.svg.addEventListener('pointerup', release);
			this.svg.addEventListener('pointercancel', release);
			this.svg.addEventListener('pointerleave', () => {
				this.tip.hidden = true;
			});

			if (window.ResizeObserver) {
				new ResizeObserver(() => {
					const center = { x: this.view.x + this.view.w / 2, y: this.view.y + this.view.h / 2 };
					this.layout();
					const w = this.view.w;
					this.view = this.clamp({ x: center.x - w / 2, y: center.y - w / this.ratio / 2, w: w, h: w / this.ratio });
					this.apply();
				}).observe(this.svg);
			}
		}

	}

	// =============================================================================================
	// Google Maps
	// =============================================================================================

	class GoogleMap {

		constructor(element, config, handlers) {
			this.element = element;
			this.config = config;
			this.handlers = handlers;
			this.container = element.querySelector('.cb-locator-google');
			this.markers = {};
			this.partners = [];
			this.originMarker = null;
			this.selected = 0;
		}

		/** Loads the Maps JavaScript API once per page. */
		static loadApi(key, language) {

			if (window.google && window.google.maps && window.google.maps.Map) {
				return Promise.resolve(window.google.maps);
			}

			if (!GoogleMap.loading) {
				GoogleMap.loading = new Promise((resolve, reject) => {
					const callback = 'cbLocatorGoogleReady' + Date.now();
					window[callback] = () => {
						resolve(window.google.maps);
						delete window[callback];
					};
					const script = document.createElement('script');
					script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&language=' + encodeURIComponent(language) + '&loading=async&callback=' + callback;
					script.async = true;
					script.onerror = () => reject(new Error('Google Maps could not be loaded'));
					// A key Google refuses still loads the script; it reports through this hook - before
					// the callback (reject) or after it (GoogleMap.onAuthFailure).
					window.gm_authFailure = () => {
						reject(new Error('Google refused the Maps key'));
						if (GoogleMap.onAuthFailure) {
							GoogleMap.onAuthFailure();
						}
					};
					document.head.appendChild(script);
				});
			}

			return GoogleMap.loading;
		}

		async load() {
			this.maps = await GoogleMap.loadApi(this.config.googleKey, this.config.language);
			this.map = new this.maps.Map(this.container, {
				center: { lat: 48, lng: 10 },
				zoom: 4,
				mapTypeControl: false,
				streetViewControl: false,
				fullscreenControl: true,
				gestureHandling: 'cooperative',
				clickableIcons: false,
			});
		}

		icon(selected) {
			const color = selected ? '#0b1f3a' : (getComputedStyle(this.element).getPropertyValue('--cb-locator-accent').trim() || '#2a5bd7');
			const path = '<path d="M14 36C12.4 30.6 3 24.4 3 15.6A11 11 0 1 1 25 15.6C25 24.4 15.6 30.6 14 36Z" fill="' + color + '" stroke="#fff" stroke-width="2"/><circle cx="14" cy="15.6" r="4.2" fill="#fff"/>';
			return {
				url: 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="28" height="38" viewBox="0 0 28 38">' + path + '</svg>'),
				scaledSize: new this.maps.Size(selected ? 34 : 28, selected ? 46 : 38),
				anchor: new this.maps.Point(selected ? 17 : 14, selected ? 46 : 38),
			};
		}

		setPins(partners) {
			Object.keys(this.markers).forEach((id) => this.markers[id].setMap(null));
			this.markers = {};
			this.partners = partners;
			partners.filter((p) => p.lat !== null && p.lng !== null).forEach((p) => {
				const marker = new this.maps.Marker({ position: { lat: p.lat, lng: p.lng }, map: this.map, title: p.name, icon: this.icon(false), optimized: true });
				marker.addListener('click', () => this.handlers.onSelect(p.id));
				this.markers[p.id] = marker;
			});
		}

		setOrigin(origin) {
			if (this.originMarker) {
				this.originMarker.setMap(null);
				this.originMarker = null;
			}
			if (origin) {
				this.originMarker = new this.maps.Marker({
					position: { lat: origin.lat, lng: origin.lng }, map: this.map, title: origin.label || '', zIndex: 1,
					icon: { path: this.maps.SymbolPath.CIRCLE, scale: 7, fillColor: '#1a73e8', fillOpacity: 1, strokeColor: '#fff', strokeWeight: 2.5 },
				});
			}
		}

		select(id) {
			if (this.selected && this.markers[this.selected]) {
				this.markers[this.selected].setIcon(this.icon(false));
				this.markers[this.selected].setZIndex(undefined);
			}
			this.selected = id || 0;
			if (this.selected && this.markers[this.selected]) {
				this.markers[this.selected].setIcon(this.icon(true));
				this.markers[this.selected].setZIndex(1000);
			}
		}

		hover() {}

		fit(points) {
			const valid = points.filter((p) => p && p.lat !== null && p.lng !== null);
			if (valid.length === 0) {
				this.map.setCenter({ lat: 30, lng: 10 });
				this.map.setZoom(2);
				return;
			}
			if (valid.length === 1) {
				this.map.panTo({ lat: valid[0].lat, lng: valid[0].lng });
				this.map.setZoom(Math.max(this.map.getZoom() || 0, 11));
				return;
			}
			const bounds = new this.maps.LatLngBounds();
			valid.forEach((p) => bounds.extend({ lat: p.lat, lng: p.lng }));
			this.map.fitBounds(bounds, 48);
		}

		fitCountry() {
			return false;
		}

		countryAt() {
			return '';
		}

	}

	// =============================================================================================
	// The page
	// =============================================================================================

	class Locator {

		constructor(root) {
			this.root = root;
			this.config = JSON.parse(root.querySelector('.cb-locator-config').textContent);
			this.texts = this.config.texts;
			this.partners = this.config.partners;
			this.byId = {};
			this.partners.forEach((p) => {
				this.byId[p.id] = p;
			});
			this.origin = null;
			this.openId = 0;
			this.map = null;

			this.form = root.querySelector('.cb-locator-search');
			this.countrySelect = root.querySelector('.cb-locator-country');
			this.postalInput = root.querySelector('.cb-locator-postal');
			this.searchMessage = root.querySelector('.cb-locator-search-message');
			this.list = root.querySelector('.cb-locator-list');
			this.results = root.querySelector('.cb-locator-results');
			this.modal = root.querySelector('.cb-locator-modal');
			this.contact = this.modal ? this.modal.querySelector('.cb-locator-contact') : null;
			this.sent = this.modal ? this.modal.querySelector('.cb-locator-sent') : null;
			this.contactId = 0;
		}

		/**
		 * Tells the page what the visitor did, for conversion tracking: a DOM event
		 * `cbx:dealer-locator:<step>` (bubbling from the locator to the document, details in
		 * event.detail), and - where Google Tag Manager's dataLayer is on the page - an entry with
		 * event `cb_dealer_<step>`. Steps: search, use-location, open, contact-open, contact-sent,
		 * contact-failed. Nothing the visitor typed is passed on, only which partner and country.
		 *
		 * @param {String} step
		 * @param {Object} detail
		 */
		announce(step, detail) {
			const data = Object.assign({}, detail || {});
			this.root.dispatchEvent(new CustomEvent('cbx:dealer-locator:' + step, { detail: data, bubbles: true }));
			if (Array.isArray(window.dataLayer)) {
				window.dataLayer.push(Object.assign({ event: 'cb_dealer_' + step.replace(/-/g, '_') }, data));
			}
		}

		/** @return {Object} What the tracking hooks get to know about a partner */
		partnerFacts(id) {
			const partner = this.byId[id];
			return partner ? { partnerId: partner.id, partnerName: partner.name, partnerCountry: partner.country } : { partnerId: id };
		}

		start() {

			if (this.countrySelect) {
				tomselect.enhance(this.countrySelect, { allowEmptyOption: true });
			}

			// The dialog sits at the end of the page, outside every container that might clip or stack it.
			if (this.modal) {
				dialogHost.add(this.modal);
			}

			this.bind();
			const mapStarted = this.startMap();

			// Somebody pressed Search before this script was ready: the page came back with what they entered.
			if (this.form.dataset.searchAtOnce) {
				mapStarted.finally(() => this.search());
			}

			const match = /^#dealer-(\d+)$/.exec(window.location.hash);
			if (match && this.byId[Number(match[1])]) {
				this.open(Number(match[1]), false);
			}
		}

		/**
		 * The note on the map when a grant the visitor kept for the site ("Always load maps on this site") let Google
		 * load: it says so and offers "Ask me again" (data-cbx-consent-forget, handled by configbox/consent). After
		 * that click the note says that maps wait again from the next page.
		 *
		 * @param {HTMLElement} element The map area
		 */
		showKeptConsent(element) {
			const note = element.querySelector('.cb-locator-map-consent-kept');
			if (!note || this.config.map.provider !== 'google' || !consent.isRequired() || !consent.isKept('external_media')) {
				return;
			}
			note.hidden = false;
			if (note.dataset.cbBound === '1') {
				return;
			}
			note.dataset.cbBound = '1';
			document.addEventListener('cbx:consent-changed', () => {
				if (consent.isKept('external_media')) {
					return;
				}
				const text = note.querySelector('.cb-locator-map-consent-kept-text');
				const forget = note.querySelector('.cb-locator-map-consent-forget');
				const forgotten = note.querySelector('.cb-locator-map-consent-forgotten');
				if (text) text.hidden = true;
				if (forget) forget.hidden = true;
				if (forgotten) forgotten.hidden = false;
			});
		}

		async startMap() {

			const element = this.root.querySelector('.cb-locator-map');
			const handlers = {
				onSelect: (id) => this.open(id, true),
				onReset: () => this.showAll(),
				getPartner: (id) => this.byId[id],
			};
			const mapConfig = Object.assign({}, this.config.map, { texts: this.texts });

			// GOOGLE WAITS FOR CONSENT. Where the store asks for cookie consent, Google is not contacted before the
			// visitor agreed to content from other sites (external_media): the stand-in (template part map_consent)
			// shows instead, its button grants the category (data-cbx-consent-grant), and so may the store's cookie
			// banner (configbox/consent). The search and the list work meanwhile - they never needed the map.
			this.showKeptConsent(element);
			if (this.config.map.provider === 'google' && !consent.isGranted('external_media')) {
				const standIn = element.querySelector('.cb-locator-map-consent');
				if (standIn) {
					standIn.hidden = false;
					element.classList.add('is-waiting-for-consent');
					consent.granted('external_media').then(() => {
						standIn.hidden = true;
						element.classList.remove('is-waiting-for-consent');
						this.showKeptConsent(element);
						this.startMap();
					});
					return;
				}
			}

			try {
				if (this.config.map.provider === 'google') {
					// A key refused after the map was drawn: the built-in map replaces it.
					GoogleMap.onAuthFailure = () => {
						GoogleMap.onAuthFailure = null;
						this.useOwnMap(element, mapConfig, handlers, 'Google refused the Maps key').catch(() => {});
					};
					try {
						const google = new GoogleMap(element, mapConfig, handlers);
						await google.load();
						this.map = google;
					}
					catch (e) {
						GoogleMap.onAuthFailure = null;
						await this.useOwnMap(element, mapConfig, handlers, e.message);
						return;
					}
				}
				else {
					// Assigned once loaded: the page may open a partner (deep link) meanwhile.
					const own = new OwnMap(element, mapConfig, handlers);
					await own.load();
					this.map = own;
				}
				this.map.setPins(this.partners);
				element.classList.add('is-ready');

				if (this.openId) {
					this.map.select(this.openId);
					this.map.fit([this.byId[this.openId]], false);
				}
				else {
					this.map.fit(this.partners, false);
				}
			}
			catch (e) {
				this.map = null;
				element.classList.add('has-failed');
				element.querySelector('.cb-locator-map-loading').textContent = this.texts.mapFailed;
				if (window.console) {
					console.warn('Dealer locator: ' + e.message);
				}
			}
		}

		/**
		 * Google Maps not reachable or its key refused: the built-in map (rendered hidden) takes over,
		 * with the pins and the selection the page has now.
		 */
		async useOwnMap(element, mapConfig, handlers, reason) {

			if (window.console) {
				console.warn('Dealer locator: ' + reason + ' - showing the built-in map');
			}

			element.querySelector('.cb-locator-google')?.remove();
			element.querySelectorAll('.cb-locator-svg, .cb-locator-zoom').forEach((node) => node.removeAttribute('hidden'));
			element.classList.remove('is-ready');

			this.map = null;
			const own = new OwnMap(element, mapConfig, handlers);
			await own.load();
			this.map = own;
			this.map.setPins(this.partners);
			element.classList.add('is-ready');
			element.classList.add('is-fallback');

			if (this.openId) {
				this.map.select(this.openId);
				this.map.fit([this.byId[this.openId]], false);
			}
			else {
				this.map.fit(this.partners, false);
			}
		}

		bind() {

			this.form.addEventListener('submit', (event) => {
				event.preventDefault();
				this.search();
			});

			const locate = this.root.querySelector('.cb-locator-locate');
			if (!navigator.geolocation) {
				locate.hidden = true;
			}
			locate.addEventListener('click', () => this.useLocation(locate));

			this.list.addEventListener('click', (event) => {
				const item = event.target.closest('.cb-locator-item');
				if (item) {
					this.open(Number(item.dataset.partnerId), true);
				}
			});

			this.list.addEventListener('mouseover', (event) => {
				const item = event.target.closest('.cb-locator-item');
				if (this.map) {
					this.map.hover(item ? Number(item.dataset.partnerId) : 0);
				}
			});
			this.list.addEventListener('mouseleave', () => {
				if (this.map) {
					this.map.hover(0);
				}
			});

			this.root.querySelectorAll('.cb-locator-back').forEach((button) => {
				button.addEventListener('click', () => this.close());
			});

			this.root.addEventListener('keydown', (event) => {
				if (event.key === 'Escape' && this.openId) {
					this.close();
				}
			});

			this.root.querySelectorAll('.cb-locator-contact-open').forEach((button) => {
				button.addEventListener('click', () => this.openContact(Number(button.dataset.partnerId)));
			});

			if (this.contact) {
				this.modal.addEventListener('shown.bs.modal', () => {
					const name = this.contact.querySelector('[name="name"]');
					(name.value ? this.contact.querySelector('[name="message"]') : name).focus();
				});
				this.contact.addEventListener('submit', (event) => {
					event.preventDefault();
					this.sendMessage();
				});
				this.contact.addEventListener('input', (event) => fieldErrors.clearMark(event.target));
			}

			window.addEventListener('hashchange', () => {
				const match = /^#dealer-(\d+)$/.exec(window.location.hash);
				if (match && this.byId[Number(match[1])] && Number(match[1]) !== this.openId) {
					this.open(Number(match[1]), true);
				}
				else if (!match && this.openId) {
					this.close();
				}
			});
		}

		say(text) {
			this.searchMessage.textContent = text || '';
			this.searchMessage.hidden = !text;
		}

		// ---------------------------------------------------------------------------------------
		// Searching
		// ---------------------------------------------------------------------------------------

		async search() {

			const country = this.countrySelect.value;
			const postal = this.postalInput.value.trim();
			const button = this.form.querySelector('.cb-locator-submit');

			if (!country && !postal) {
				this.say(this.texts.chooseCountry);
				return;
			}

			this.say('');
			setBusy(button, true);

			try {

				const answer = await request(this.config.urls.locate, { country: country, postal: postal });
				const place = (answer.status === 200 && answer.json && answer.json.data && answer.json.data.found) ? answer.json.data : null;

				if (answer.status === 429 && answer.json) {
					this.say((answer.json.errors || [this.texts.searchFailed])[0]);
				}

				const countryName = country ? this.countryName(country) : '';

				if (postal && place) {
					const label = [postal, place.place].filter(Boolean).join(' ');
					this.setOrigin({ lat: place.lat, lng: place.lng, country: place.countryCode || country, label: label });
					this.sortByDistance(country, false);
					this.setTitle(format(this.texts.resultsNear, label));
					this.fitNearest(3);
				}
				else if (postal) {
					// Not found (or no service): the partners whose postal codes are most like it come first.
					this.setOrigin(null);
					this.sortByPostal(country, postal);
					this.setTitle(format(this.texts.resultsNear, postal));
					if (answer.status !== 429) {
						this.say(this.texts.notFound);
					}
					const top = this.orderedPartners().slice(0, 3);
					if (this.map) {
						this.map.fit(top, true);
					}
				}
				else {
					// A country alone.
					this.setOrigin(place ? { lat: place.lat, lng: place.lng, country: country, label: countryName, quiet: true } : null);
					this.sortByCountry(country);
					this.setTitle(format(this.texts.resultsCountry, countryName));
					const inCountry = this.partners.filter((p) => p.country === country || p.serves.indexOf(country) !== -1);
					if (inCountry.length === 0) {
						this.say(format(this.texts.noneInCountry, countryName));
						this.fitNearest(3);
					}
					else if (this.map) {
						const pinned = inCountry.filter((p) => p.lat !== null);
						if (pinned.length > 0) {
							this.map.fit(pinned, true);
						}
						else {
							this.map.fitCountry(country, true);
						}
					}
				}

				this.close(true);
				this.results.scrollTop = 0;
				this.announce('search', { country: country, withPostalCode: postal !== '', placeFound: Boolean(place) });
			}
			catch (e) {
				this.say(this.texts.searchFailed);
			}
			finally {
				setBusy(button, false);
			}
		}

		useLocation(button) {

			setBusy(button, true);
			this.say(this.texts.locating);

			navigator.geolocation.getCurrentPosition(async (position) => {

				const lat = position.coords.latitude;
				const lng = position.coords.longitude;

				// The map can tell the country at once; the server adds the postal code.
				const country = this.map ? this.map.countryAt(lng, lat) : '';

				this.setOrigin({ lat: lat, lng: lng, country: country, label: this.texts.yourLocation });
				this.sortByDistance(country, false);
				this.setTitle(this.texts.resultsYou);
				this.say('');
				this.fitNearest(3);
				this.close(true);
				this.announce('use-location', { country: country });
				setBusy(button, false);

				if (country) {
					this.setCountry(country);
				}

				try {
					const answer = await request(this.config.urls.reverse, { lat: lat.toFixed(5), lng: lng.toFixed(5) });
					const place = (answer.status === 200 && answer.json && answer.json.data && answer.json.data.found) ? answer.json.data : null;
					if (place) {
						if (place.countryCode) {
							this.setCountry(place.countryCode);
							if (this.origin) {
								this.origin.country = place.countryCode;
								this.markServes();
							}
						}
						if (place.postalCode) {
							this.postalInput.value = place.postalCode;
						}
					}
				}
				catch (e) {
					// The list is sorted already; the fields stay as they were.
				}

			}, (error) => {
				setBusy(button, false);
				this.say(error && error.code === 1 ? this.texts.locateDenied : this.texts.locateUnavailable);
			}, { enableHighAccuracy: false, timeout: 12000, maximumAge: 300000 });
		}

		setCountry(code) {
			const select = this.countrySelect;
			if (!select.querySelector(`option[value="${code}"]`)) {
				return;
			}
			if (select.tomselect) {
				select.tomselect.setValue(code, true);
			}
			else {
				select.value = code;
			}
		}

		countryName(code) {
			const option = this.countrySelect.querySelector(`option[value="${code}"]`);
			return option ? option.textContent.trim() : code;
		}

		setTitle(text) {
			this.results.querySelector('.cb-locator-results-title').textContent = text;
		}

		setOrigin(origin) {
			this.origin = origin;
			if (this.map) {
				this.map.setOrigin(origin && !origin.quiet ? origin : null);
			}
		}

		/** @returns {Object[]} the partners in the order the list shows them */
		orderedPartners() {
			return Array.from(this.list.children).map((item) => this.byId[Number(item.dataset.partnerId)]);
		}

		fitNearest(count) {
			if (!this.map) {
				return;
			}
			const nearest = this.orderedPartners().filter((p) => p.lat !== null).slice(0, count);
			this.map.fit(this.origin ? nearest.concat([this.origin]) : nearest, true);
		}

		/**
		 * @param {string} country Partners in this country first ('' for none)
		 * @param {boolean} countryFirst
		 */
		sortByDistance(country, countryFirst) {

			const origin = this.origin;
			const miles = origin && MILES.indexOf(origin.country) !== -1;

			this.partners.forEach((p) => {
				p.distance = (origin && p.lat !== null) ? distanceKm(origin.lat, origin.lng, p.lat, p.lng) : Infinity;
			});

			const sorted = this.partners.slice().sort((a, b) => {
				if (countryFirst && country) {
					const ca = (a.country === country) ? 0 : 1;
					const cb = (b.country === country) ? 0 : 1;
					if (ca !== cb) {
						return ca - cb;
					}
				}
				return (a.distance - b.distance) || a.name.localeCompare(b.name);
			});

			this.render(sorted, (p) => {
				if (!isFinite(p.distance) || (origin && origin.quiet)) {
					return '';
				}
				const value = miles ? p.distance / 1.609344 : p.distance;
				const rounded = value < 10 ? value.toFixed(1) : String(Math.round(value));
				return format(miles ? this.texts.mi : this.texts.km, rounded.replace('.', (0.5).toLocaleString(document.documentElement.lang || undefined).charAt(1)));
			});
		}

		sortByCountry(country) {
			this.sortByDistance(country, true);
			const served = (p) => (p.country === country ? 0 : (p.serves.indexOf(country) !== -1 ? 1 : 2));
			const sorted = this.orderedPartners().sort((a, b) => served(a) - served(b) || (a.distance - b.distance) || a.name.localeCompare(b.name));
			this.render(sorted, () => '');
		}

		/**
		 * Without coordinates for the postal code: the partners of that country whose postal codes share
		 * the longest beginning with it, then the numerically closest; the other countries after.
		 */
		sortByPostal(country, postal) {

			const wanted = postal.replace(/\s+/g, '').toUpperCase();
			const common = (code) => {
				const other = String(code || '').replace(/\s+/g, '').toUpperCase();
				let n = 0;
				while (n < wanted.length && n < other.length && wanted[n] === other[n]) {
					n++;
				}
				return n;
			};
			const numeric = (code) => {
				const digits = String(code || '').replace(/\D/g, '');
				return digits ? parseInt(digits.substring(0, 5).padEnd(5, '0'), 10) : NaN;
			};
			const target = numeric(wanted);

			const sorted = this.partners.slice().sort((a, b) => {
				const ca = (!country || a.country === country) ? 0 : 1;
				const cb = (!country || b.country === country) ? 0 : 1;
				if (ca !== cb) {
					return ca - cb;
				}
				const pa = common(a.postal);
				const pb = common(b.postal);
				if (pa !== pb) {
					return pb - pa;
				}
				const da = isNaN(numeric(a.postal)) || isNaN(target) ? Infinity : Math.abs(numeric(a.postal) - target);
				const db = isNaN(numeric(b.postal)) || isNaN(target) ? Infinity : Math.abs(numeric(b.postal) - target);
				return (da - db) || a.name.localeCompare(b.name);
			});

			this.render(sorted, () => '');
		}

		showAll() {
			this.setOrigin(null);
			this.partners.forEach((p) => {
				p.distance = Infinity;
			});
			this.render(this.partners.slice().sort((a, b) => a.name.localeCompare(b.name)), () => '');
			this.setTitle(this.texts.resultsAll);
			this.say('');
			this.close(true);
			if (this.map) {
				this.map.fit(this.partners, true);
			}
		}

		/**
		 * Puts the list in this order, with each partner's distance (or none).
		 */
		render(sorted, distanceOf) {

			const items = {};
			Array.from(this.list.children).forEach((item) => {
				items[item.dataset.partnerId] = item;
			});

			const fragment = document.createDocumentFragment();

			sorted.forEach((partner, index) => {
				const item = items[partner.id];
				const distance = distanceOf(partner);
				const badge = item.querySelector('.cb-locator-distance');
				badge.textContent = distance;
				badge.hidden = !distance;
				item.classList.toggle('is-nearest', !!distance && index === 0);
				const detailDistance = this.root.querySelector(`#cb-locator-detail-${partner.id} .cb-locator-detail-distance`);
				if (detailDistance) {
					detailDistance.textContent = distance;
					detailDistance.hidden = !distance;
				}
				fragment.appendChild(item);
			});

			this.list.appendChild(fragment);
			this.markServes();

			const count = sorted.length;
			this.results.querySelector('.cb-locator-results-count').textContent = (count === 1) ? this.texts.countResult : format(this.texts.countResults, count);
		}

		/** "Sells in <country>" on the partners based elsewhere whose territory covers the searched country. */
		markServes() {
			const country = (this.origin && this.origin.country) || this.countrySelect.value;
			Array.from(this.list.children).forEach((item) => {
				const partner = this.byId[Number(item.dataset.partnerId)];
				const badge = item.querySelector('.cb-locator-serves');
				const serves = !!country && partner.country !== country && partner.serves.indexOf(country) !== -1;
				badge.textContent = serves ? format(this.texts.servesCountry, this.countryName(country)) : '';
				badge.hidden = !serves;
			});
		}

		// ---------------------------------------------------------------------------------------
		// A partner's details
		// ---------------------------------------------------------------------------------------

		open(id, animate) {

			const detail = this.root.querySelector(`#cb-locator-detail-${id}`);

			if (!detail) {
				return;
			}

			this.root.querySelectorAll('.cb-locator-detail').forEach((other) => {
				other.hidden = (other !== detail);
			});
			this.results.hidden = true;
			this.openId = id;

			this.announce('open', this.partnerFacts(id));

			// Narrow screens stack the map above the list: bring the details into view when they open
			// out of sight (a pin tapped on the map, or the list scrolled far down).
			if (animate && window.matchMedia('(max-width: 860px)').matches) {
				const top = detail.getBoundingClientRect().top;
				if (top < 0 || top > window.innerHeight * 0.6) {
					detail.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
				}
			}

			if (window.location.hash !== '#dealer-' + id && window.history.replaceState) {
				// The full address: a bare '#…' would resolve against the template's <base href>.
				window.history.replaceState(null, '', window.location.pathname + window.location.search + '#dealer-' + id);
			}

			if (this.map) {
				this.map.select(id);
				const partner = this.byId[id];
				if (partner.lat !== null) {
					this.map.fit(this.origin && !this.origin.quiet ? [partner, this.origin] : [partner], animate);
				}
			}

			detail.focus({ preventScroll: true });

			// On a narrow screen the details are below the map: bring them into view.
			const side = this.root.querySelector('.cb-locator-side');
			if (animate && side.getBoundingClientRect().top < 0) {
				side.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'start' });
			}
		}

		/**
		 * @param {boolean} quiet Leave the map where it is (a new search moves it anyway)
		 */
		close(quiet) {

			if (!this.openId) {
				return;
			}

			const id = this.openId;
			this.openId = 0;
			this.root.querySelectorAll('.cb-locator-detail').forEach((detail) => {
				detail.hidden = true;
			});
			this.results.hidden = false;

			if (window.location.hash && window.history.replaceState) {
				window.history.replaceState(null, '', window.location.pathname + window.location.search);
			}

			if (this.map) {
				this.map.select(0);
				if (!quiet) {
					if (this.origin) {
						this.fitNearest(3);
					}
					else {
						this.map.fit(this.partners, true);
					}
				}
			}

			const item = this.list.querySelector(`[data-partner-id="${id}"] .cb-locator-item-button`);
			if (item && !quiet) {
				item.focus({ preventScroll: true });
			}
		}

		// ---------------------------------------------------------------------------------------
		// The contact form
		// ---------------------------------------------------------------------------------------

		/** Opens the dialog with the contact form for a partner. */
		openContact(partnerId) {

			if (!this.contact) {
				return;
			}

			const partner = this.byId[partnerId];
			if (this.contactId !== partnerId || !this.sent.hidden) {
				this.resetContact(partnerId);
			}
			this.contactId = partnerId;
			this.contact.hidden = false;
			this.sent.hidden = true;
			this.modal.querySelector('.cb-locator-contact-to').textContent = partner ? [partner.name, partner.city].filter(Boolean).join(' · ') : '';
			this.modal.dataset.partnerId = String(partnerId);

			bootstrap.Modal.getOrCreateInstance(this.modal).show();
			this.announce('contact-open', this.partnerFacts(partnerId));
		}

		resetContact(partnerId) {
			this.contact.querySelector('[name="partner_id"]').value = String(partnerId);
			this.contact.querySelector('[name="message"]').value = '';
			this.contact.querySelectorAll('[aria-invalid="true"]').forEach((field) => fieldErrors.clearMark(field));
			this.contact.querySelector('.cb-locator-contact-error').hidden = true;
			this.sent.hidden = true;
			this.contact.classList.remove('is-sent');

			// The postal code the visitor searched with is likely theirs.
			const postal = this.contact.querySelector('[name="postal"]');
			if (!postal.value && this.postalInput.value) {
				postal.value = this.postalInput.value.trim();
			}
		}

		showIssues(issues) {
			Object.keys(issues).forEach((name) => {
				const field = this.contact.querySelector(`[name="${name}"]`);
				if (field) {
					fieldErrors.setMark(field, issues[name]);
				}
			});
			fieldErrors.focusFirstInvalid(this.contact);
		}

		/** What the browser can tell before anything is sent - the same rules the server applies. */
		checkContact() {
			const issues = {};
			const name = this.contact.querySelector('[name="name"]');
			const email = this.contact.querySelector('[name="email"]');
			const message = this.contact.querySelector('[name="message"]');
			if (!name.value.trim()) {
				issues.name = this.texts.nameMissing;
			}
			if (!email.value.trim() || !email.checkValidity()) {
				issues.email = this.texts.emailInvalid;
			}
			if (message.value.trim().length < 10) {
				issues.message = this.texts.messageShort;
			}
			return issues;
		}

		async sendMessage() {

			const button = this.contact.querySelector('.cb-dealer-contact-submit');
			const error = this.contact.querySelector('.cb-locator-contact-error');
			error.hidden = true;

			// The same rules the server applies, so a slip is shown without a round trip.
			const local = this.checkContact();
			if (Object.keys(local).length) {
				this.showIssues(local);
				return;
			}

			setBusy(button, true);
			const partnerId = Number(this.contact.querySelector('[name="partner_id"]').value);

			try {
				const answer = await request(this.config.urls.send, new FormData(this.contact), 'POST');
				const json = answer.json || {};

				if (answer.status === 200 && json.success) {
					this.contact.hidden = true;
					this.sent.querySelector('.cb-locator-sent-text').textContent = (json.messages || [])[0] || '';
					this.sent.hidden = false;
					this.sent.focus();
					this.contact.classList.add('is-sent');
					this.announce('contact-sent', this.partnerFacts(partnerId));
					return;
				}

				const issues = (json.data && json.data.issues) || {};
				if (Object.keys(issues).length) {
					this.showIssues(issues);
				}
				error.textContent = (json.errors || [])[0] || this.texts.sendFailed;
				error.hidden = false;
				this.announce('contact-failed', Object.assign({ status: answer.status }, this.partnerFacts(partnerId)));
			}
			catch (e) {
				error.textContent = this.texts.sendFailed;
				error.hidden = false;
				this.announce('contact-failed', Object.assign({ status: 0 }, this.partnerFacts(partnerId)));
			}
			finally {
				setBusy(button, false);
			}
		}

	}

	return {

		initEach: function() {
			document.querySelectorAll('.cb-locator').forEach((root) => {
				if (root.dataset.locatorStarted) {
					return;
				}
				root.dataset.locatorStarted = '1';
				new Locator(root).start();
			});
		},

		// For tests and other scripts: the projection the map draws with.
		project: project,
	};

});
