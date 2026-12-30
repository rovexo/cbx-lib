/**
 * @module configbox/visualization
 *
 * Generated images and 3D models beside the questions ([data-cb-visualization], views/generatedvisualization).
 *
 * After every change of a selection it asks the store for the new picture (configuratorpage.getVisualization) and shows
 * it when it is there; the one before stays visible meanwhile. A picture that cannot be made is replaced by the product
 * image. A 3D model is shown with <model-viewer>, which is loaded with the first model and not before.
 *
 * Works on a full page load and after an XHR injection.
 *
 * Events (all bubble from [data-cb-visualization]):
 * - cbVisualizationLoading  a new picture is asked for
 * - cbVisualizationUpdated  detail {state, imageUrl, modelUrl}: what is shown now
 * - cbVisualizationViewer   detail {viewer}: the <model-viewer> element before it is put on the page - set attributes
 *                           on it to change the camera, the light, or to offer augmented reality
 */
import cbj from 'cbj';
import server from 'configbox/server';
import configurationSession from 'configbox/configurationsession';

const ROOT = '[data-cb-visualization]';

/** Milliseconds after a change before the picture is asked for: rules often change several selections at once. */
const PAUSE = 250;

/** Milliseconds before "Updating" shows: a picture that is kept already comes sooner. */
const BUSY_AFTER = 300;

const timers = new WeakMap();
const busyTimers = new WeakMap();
const requests = new WeakMap();

/** What a viewer's camera was last set to: {distance, isTurned}; none for one a store aims itself */
const cameras = new WeakMap();

/** Degrees the camera looks down on a model before the customer turns it */
const TILT = 22;

/** @type {Promise<void>|null} */
let viewerLoading = null;

/**
 * @exports configbox/visualization
 */
const module = {

	initOnce: function() {
		cbj(document).on('cbSelectionChange', () => {
			document.querySelectorAll(ROOT).forEach((root) => module.schedule(root));
		});
	},

	/**
	 * @param {HTMLElement|jQuery} [view]
	 */
	initEach: function(view) {
		cbj(view || document).find(ROOT).addBack(ROOT).each(function() {
			if (this.dataset.state === 'pending') {
				module.refresh(this);
			}
			else {
				module.show(this, {state: this.dataset.state, imageUrl: this.dataset.imageUrl, modelUrl: this.dataset.modelUrl});
			}
		});
	},

	/**
	 * @param {HTMLElement} root
	 */
	schedule: function(root) {
		// An answer still under way belongs to the selections before
		requests.set(root, (requests.get(root) ?? 0) + 1);
		window.clearTimeout(timers.get(root));
		timers.set(root, window.setTimeout(() => module.refresh(root), PAUSE));
	},

	/**
	 * Asks for the picture of the selections as they are now.
	 *
	 * @param {HTMLElement} root
	 * @returns {Promise<void>}
	 */
	refresh: async function(root) {

		const number = (requests.get(root) ?? 0) + 1;
		requests.set(root, number);

		module.setBusy(root, true);
		root.dispatchEvent(new CustomEvent('cbVisualizationLoading', {bubbles: true}));

		let picture = {state: 'failed'};

		try {
			// A page drawn before the visitor had a session asks once its configuration is the visitor's
			await configurationSession.whenReady();
			let response = await server.request('configuratorpage', 'getVisualization', {cartPositionId: root.dataset.positionId});
			// The session does not have the page's configuration (any more): started anew, the page drawn again
			if (configurationSession.isLostConfiguration(response) && root.closest('.view-configuratorpage')) {
				await configurationSession.recover();
				configurationSession.redraw();
				response = await server.request('configuratorpage', 'getVisualization', {cartPositionId: root.dataset.positionId});
			}
			if (response.ok) {
				picture = response.data;
			}
		}
		catch (error) {
			window.console.error(error);
		}

		if (requests.get(root) !== number) {
			return;
		}

		await module.show(root, picture, () => requests.get(root) === number);

		if (requests.get(root) === number) {
			module.setBusy(root, false);
		}
	},

	/**
	 * @param {HTMLElement} root
	 * @param {{state: string, imageUrl: ?string, modelUrl: ?string}} picture
	 * @param {function(): boolean} [isCurrent] Whether nothing newer is under way
	 * @returns {Promise<void>}
	 */
	show: async function(root, picture, isCurrent = () => true) {

		let isShown = false;

		// Only once it is there: no empty box, no flicker
		if (picture.modelUrl) {
			isShown = await module.showModel(root, picture, isCurrent);
		}

		if (!isShown && isCurrent()) {

			let imageUrl = picture.imageUrl ?? '';

			if (imageUrl && !await module.preload(imageUrl)) {
				imageUrl = '';
			}

			if (isCurrent()) {
				module.showImage(root, imageUrl);
				isShown = imageUrl !== '';
			}
		}

		if (!isCurrent()) {
			return;
		}

		root.dataset.state = picture.state;
		root.classList.toggle('cb-visualization-generated', isShown);
		root.querySelector('.cb-visualization-note')?.toggleAttribute('hidden', isShown || picture.state === 'none');

		root.dispatchEvent(new CustomEvent('cbVisualizationUpdated', {bubbles: true, detail: {
			state: picture.state,
			imageUrl: picture.imageUrl ?? '',
			modelUrl: picture.modelUrl ?? '',
		}}));
	},

	/**
	 * @param {HTMLElement} root
	 * @param {string} imageUrl '' for the product image
	 */
	showImage: function(root, imageUrl) {

		const image = root.querySelector('.cb-visualization-image');
		const url = imageUrl || root.dataset.productImageUrl;

		root.querySelector('model-viewer')?.remove();

		if (image && url) {
			image.src = url;
		}
		image?.toggleAttribute('hidden', !url);
	},

	/**
	 * @param {HTMLElement} root
	 * @param {{imageUrl: ?string, modelUrl: string}} picture
	 * @param {function(): boolean} isCurrent
	 * @returns {Promise<boolean>} Whether the model shows
	 */
	showModel: async function(root, picture, isCurrent) {

		try {

			await module.loadViewer();

			if (!isCurrent()) {
				return false;
			}

			const before = root.querySelector('model-viewer');
			const viewer = before ?? module.createViewer(root.dataset.alt ?? '');

			if (before && before.getAttribute('src') === picture.modelUrl) {
				return true;
			}

			const loaded = new Promise((resolve, reject) => {
				const finish = (event) => {
					viewer.removeEventListener('load', finish);
					viewer.removeEventListener('error', finish);
					(event.type === 'load') ? resolve() : reject(new Error('The 3D model could not be shown.'));
				};
				viewer.addEventListener('load', finish);
				viewer.addEventListener('error', finish);
			});

			// The camera stays where the customer turned it, only nearer or farther (fitCamera)
			viewer.setAttribute('src', picture.modelUrl);

			if (!before) {
				root.dispatchEvent(new CustomEvent('cbVisualizationViewer', {bubbles: true, detail: {viewer}}));
				if (!viewer.hasAttribute('camera-orbit') && !viewer.hasAttribute('camera-target')) {
					module.watchCamera(viewer);
				}
				root.querySelector('.cb-visualization-stage').append(viewer);
			}

			await loaded;

			if (isCurrent()) {
				root.querySelector('.cb-visualization-image')?.setAttribute('hidden', '');
			}

			return true;
		}
		catch (error) {
			// No WebGL, a blocked script, a model the viewer cannot read: the picture does it
			window.console.warn(error);
			return false;
		}
	},

	/**
	 * @param {string} alt
	 * @returns {HTMLElement}
	 */
	createViewer: function(alt) {
		const viewer = document.createElement('model-viewer');
		viewer.className = 'cb-visualization-model';
		viewer.setAttribute('alt', alt);
		viewer.setAttribute('camera-controls', '');
		// A finger moving up or down scrolls the page
		viewer.setAttribute('touch-action', 'pan-y');
		viewer.setAttribute('interaction-prompt', 'none');
		viewer.setAttribute('shadow-intensity', '1');
		// Models come one after the other: each at once, visible or not
		viewer.setAttribute('loading', 'eager');
		return viewer;
	},

	/**
	 * Keeps the whole product in the picture, as large as it fits: after each new model and each new size of the viewer.
	 *
	 * @param {HTMLElement} viewer
	 */
	watchCamera: function(viewer) {

		cameras.set(viewer, {distance: 0, isTurned: false});

		viewer.addEventListener('camera-change', (event) => {
			if (event.detail?.source === 'user-interaction') {
				cameras.get(viewer).isTurned = true;
			}
		});
		viewer.addEventListener('load', () => module.fitCamera(viewer));

		new ResizeObserver(() => {
			if (viewer.loaded) {
				module.fitCamera(viewer);
			}
		}).observe(viewer);
	},

	/**
	 * The viewer's own distance leaves room for a ball around the model, so that a wide, low product looks small. This
	 * one leaves room for turning it around: for an upright cylinder.
	 *
	 * @param {HTMLElement} viewer
	 */
	fitCamera: function(viewer) {

		const {x, y, z} = viewer.getDimensions();
		const radius = Math.hypot(x, z) / 2;
		const height = y / 2;

		if (!viewer.clientWidth || !viewer.clientHeight || !(radius + height > 0)) {
			return;
		}

		const camera = cameras.get(viewer);
		const tilt = TILT * Math.PI / 180;
		const upright = Math.tan(viewer.getFieldOfView() * Math.PI / 360);
		const across = upright * viewer.clientWidth / viewer.clientHeight;

		// How far away it has to be for an edge above or below the point it looks at, near or far
		const needed = (level, depth) => {
			const v = level * Math.cos(tilt) - depth * Math.sin(tilt);
			return Math.abs(v) / upright + depth * Math.cos(tilt) + level * Math.sin(tilt);
		};
		const sides = radius * Math.hypot(1, 1 / across);

		// Seen from above, the lower edge in front needs the most room: looking a little lower brings the camera nearer
		let distance = Infinity;
		let lower = 0;
		for (let step = 0; step <= 20; step++) {
			const down = height * step / 20;
			const nearest = Math.max(needed(down - height, radius), needed(height + down, radius), needed(height + down, -radius), sides + (height + down) * Math.sin(tilt));
			if (nearest < distance) {
				distance = nearest;
				lower = down;
			}
		}
		distance *= 1.05;

		if (Math.abs(distance - camera.distance) < 0.001 * distance) {
			return;
		}

		const center = viewer.getBoundingBoxCenter();
		viewer.setAttribute('camera-target', `${center.x}m ${center.y - lower}m ${center.z}m`);

		if (camera.isTurned) {
			const now = viewer.getCameraOrbit();
			viewer.setAttribute('camera-orbit', `${now.theta}rad ${now.phi}rad ${now.radius * distance / camera.distance}m`);
		}
		else {
			viewer.setAttribute('camera-orbit', `0deg ${90 - TILT}deg ${distance}m`);
		}

		if (!camera.distance) {
			viewer.jumpCameraToGoal();
		}
		camera.distance = distance;
	},

	/**
	 * @returns {Promise<void>}
	 */
	loadViewer: function() {

		// The host's page may have it already; an element can be defined only once
		if (window.customElements.get('model-viewer')) {
			return Promise.resolve();
		}

		viewerLoading = viewerLoading ?? new Promise((resolve, reject) => {
			window.cbrequire(['modelviewer'], () => resolve(), (error) => {
				viewerLoading = null;
				reject(error);
			});
		});

		return viewerLoading;
	},

	/**
	 * @param {string} url
	 * @returns {Promise<boolean>} Whether the browser can show it
	 */
	preload: function(url) {
		return new Promise((resolve) => {
			const image = new Image();
			image.onload = () => resolve(true);
			image.onerror = () => resolve(false);
			image.src = url;
		});
	},

	/**
	 * @param {HTMLElement} root
	 * @param {boolean} isBusy
	 */
	setBusy: function(root, isBusy) {

		const busy = root.querySelector('.cb-visualization-busy');

		window.clearTimeout(busyTimers.get(root));
		root.setAttribute('aria-busy', isBusy ? 'true' : 'false');

		if (!isBusy) {
			busy?.setAttribute('hidden', '');
			return;
		}

		busyTimers.set(root, window.setTimeout(() => {
			busy?.removeAttribute('hidden');
			root.querySelector('.cb-visualization-note')?.setAttribute('hidden', '');
		}, BUSY_AFTER));
	}

};

export default module;
