/* global define, window, document */

/**
 * @module configbox/tracking
 *
 * CONVERSION TRACKING. Tells the page's Google Tag Manager what the visitor does, in the shape of GA4's e-commerce
 * events (`window.dataLayer`, or the name in the settings), and reports the same events to the store's own record (controller `tracking`).
 *
 * Every push has: `event`, `event_id` (the same ID the store's record and the server's message carry - what Meta and
 * Pinterest need to count an event once), `ecommerce` (currency, value, items), `customer_group`, `buyer_role`
 * (guest, direct, sales_partner), `buyer_type`, `sales_channel` (direct, sales_partner), `ga4_sender` (browser, server) and,
 * once the visitor agreed to statistics, `user_id`.
 *
 * Where events come from:
 *   - the wrapper of a view (`data-cb-tracking`, KenedoView::getTrackingData()), also for views loaded later
 *   - the server, for what only it knows for sure: into the cart, signed in, paid (task `context`)
 *   - this module: a click on a product in a list, the steps of the configurator and the checkout
 *
 * Who loads Tag Manager is a setting. If the website does, nothing is loaded here: events pushed before it arrives wait in
 * the data layer.
 *
 * For a store's own script:
 *   cbrequire(['configbox/tracking'], (tracking) => tracking.track('download_brochure', {file: 'oak.pdf'}));
 * An own name is recorded once the observer event onConfigboxTrackingEventNames knows it. The event `cbx:tracking-event`
 * on document comes before each push; its detail (name, params) may be changed, preventDefault() drops the event.
 */
define(['cbj', 'configbox/server', 'configbox/consent'], function(cbj, server, consent) {

	'use strict';

	/** How long events are collected before they go to the store's record (ms) */
	const FLUSH_AFTER = 800;

	/** When the page after a payment asks again whether the provider has confirmed it (ms) */
	const PAYMENT_CHECKS = [3000, 8000, 20000];

	/** When a page looks whether Tag Manager is there: late enough for a website that loads it last (ms) */
	const TAG_MANAGER_CHECK = 5000;

	const ONCE_KEY = 'cbxTrackingOnce';

	/** The views' wrappers whose data has been taken in */
	const seen = new WeakSet();

	/** @type {Object<string, Object>} product id => item, from the lists on the page */
	const products = {};

	/** Who the visitor is; null until the server has answered */
	let context = null;

	/** Events that wait for it */
	let waiting = [];

	/** Events on their way to the store's record */
	let unsent = [];

	let flushTimer = 0;
	let started = false;

	const dataLayer = function() {
		const name = server.config.tracking.dataLayer;
		window[name] = window[name] || [];
		return window[name];
	};

	/** Google's consent commands are `arguments` objects, not arrays */
	const gtag = function() {
		dataLayer().push(arguments);
	};

	const newId = function() {
		if (typeof window.crypto?.randomUUID === 'function') {
			return window.crypto.randomUUID();
		}
		return Array.from(window.crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
	};

	/**
	 * @param {string} key
	 * @returns {boolean} Whether this is the first time in this tab
	 */
	const firstTime = function(key) {
		try {
			const known = JSON.parse(window.sessionStorage.getItem(ONCE_KEY) || '[]');
			if (known.includes(key)) {
				return false;
			}
			known.push(key);
			window.sessionStorage.setItem(ONCE_KEY, JSON.stringify(known.slice(-200)));
		}
		catch (e) {
			// No storage: counted again on a reload
		}
		return true;
	};

	/**
	 * @param {string} task
	 * @param {Object<string, string>} data
	 * @returns {Promise<Response>} Goes through even while the visitor leaves the page
	 */
	const post = function(task, data) {
		const body = new URLSearchParams(Object.assign({ option: 'com_configbox', controller: 'tracking', task: task, output_mode: 'view_only' }, data));
		return window.fetch(server.endpointUrl('tracking', task), {
			method: 'POST',
			body: body,
			keepalive: true,
			credentials: 'same-origin',
			// Magento refuses a POST without it on a page from its full page cache
			headers: { 'X-Requested-With': 'XMLHttpRequest' }
		});
	};

	/** What a push says of the visitor while the store has not answered. The record knows them anyway */
	const unknownContext = function() {
		return { user_id: '', user_properties: {}, sales_channel: '', ga4_sender: server.config.tracking.ga4Sender };
	};

	const flush = function() {
		window.clearTimeout(flushTimer);
		flushTimer = 0;
		while (unsent.length) {
			post('collect', { events: JSON.stringify(unsent.splice(0, 5)), page_url: window.location.href }).catch(() => {});
		}
	};

	const push = function(event) {

		const announced = new CustomEvent('cbx:tracking-event', { bubbles: true, cancelable: true, detail: { name: event.name, params: event.params } });
		if (!document.dispatchEvent(announced)) {
			return;
		}
		const params = announced.detail.params;

		const message = { event: event.name, event_id: event.event_id, ga4_sender: context.ga4_sender, sales_channel: context.sales_channel };
		Object.assign(message, context.user_properties);
		// Always there, so that nothing is left over from the visitor before a sign-out
		message.user_id = (context.user_id !== '' && consent.isGranted('statistics')) ? context.user_id : undefined;

		if (Array.isArray(params.items) || params.value !== undefined) {
			// Tag Manager merges objects: without this the event before would shine through
			dataLayer().push({ ecommerce: null });
			message.ecommerce = params;
		}
		else {
			// Not null: Tag Manager reads `ecommerce.value` of null as false, and the tag would send that
			message.ecommerce = undefined;
			Object.assign(message, params);
		}
		dataLayer().push(message);

		if (!event.recorded) {
			unsent.push({ name: event.name, event_id: event.event_id, params: params });
			if (!flushTimer) {
				flushTimer = window.setTimeout(flush, FLUSH_AFTER);
			}
		}
	};

	const take = function(event) {
		const complete = Object.assign({}, event, { event_id: event.event_id || newId(), params: event.params || {} });
		if (context === null) {
			waiting.push(complete);
		}
		else {
			push(complete);
		}
	};

	/** Asks who the visitor is and what the server has for this page */
	const askServer = async function() {
		let answer = null;
		try {
			const response = await post('context', {});
			answer = (await response.json()).data;
		}
		catch (e) {
			// Without an answer the events still go to Tag Manager, only without the visitor's group
		}
		if (answer && answer.enabled === false) {
			waiting = [];
			return;
		}
		context = answer?.context ?? context ?? unknownContext();
		if (context.check_tag_manager) {
			context.check_tag_manager = false;
			window.setTimeout(reportTagManager, TAG_MANAGER_CHECK);
		}
		// What happened before this page comes before what happens on it
		const pending = answer?.pending ?? [];
		// They come again until the store knows we have them, and two answers may carry the same
		pending.filter((event) => firstTime('pending-' + event.event_id)).forEach(take);
		if (pending.length) {
			post('collect', { events: '[]', received: JSON.stringify(pending.map((event) => event.event_id)) }).catch(() => {});
		}
		waiting.splice(0).forEach(push);
	};

	/** @param {HTMLElement} wrapper of a view */
	const readView = function(wrapper) {

		if (seen.has(wrapper) || !wrapper.dataset?.cbTracking) {
			return;
		}
		seen.add(wrapper);

		let data;
		try {
			data = JSON.parse(wrapper.dataset.cbTracking);
		}
		catch (e) {
			return;
		}

		Object.assign(products, data.products ?? {});
		(data.events ?? []).forEach((event) => {
			// The product page counts as seen for the configurator behind it
			const key = event.once ?? (event.name === 'view_item' ? 'view_item-' + event.params.items[0].item_id : '');
			const isFirst = key ? firstTime(key) : true;
			if (isFirst || !event.once) {
				module.track(event.name, event.params);
			}
		});
	};

	/** @returns {Object} The part of the current view's data under this key */
	const viewData = function(key) {
		const wrapper = Array.from(document.querySelectorAll('[data-cb-tracking]')).find((el) => el.dataset.cbTracking.includes('"' + key + '":'));
		return wrapper ? (JSON.parse(wrapper.dataset.cbTracking)[key] ?? {}) : {};
	};

	const listen = function() {

		document.addEventListener('cbx:view-ready', (event) => readView(event.detail.wrapper));

		// The list exchanged its cards without loading the page (configbox/productlist)
		document.addEventListener('cbProductListUpdated', (event) => {
			const { view, otherList, added } = event.detail;
			const wrapper = view.closest('[data-cb-tracking]') ?? view.querySelector('[data-cb-tracking]');
			const data = wrapper ? JSON.parse(wrapper.dataset.cbTracking) : {};
			Object.assign(products, data.products ?? {});
			(data.events ?? []).filter((shown) => shown.name === 'view_item_list').forEach((shown) => {
				if (otherList) {
					module.track(shown.name, shown.params);
				}
				else if (added.length) {
					// "Show more": the others were reported before
					module.track(shown.name, Object.assign({}, shown.params, { items: added.map((id) => products[id]).filter(Boolean) }));
				}
			});
		});

		// A product of a list was chosen: any link of its card that leads to it, with the middle button too
		const chooseProduct = (event) => {
			if (event.type === 'auxclick' && event.button !== 1) {
				return;
			}
			const link = event.target?.closest?.('.view-productlist a[data-id]');
			const item = link ? products[link.dataset.id] : null;
			if (item) {
				module.track('select_item', { item_list_id: item.item_list_id, item_list_name: item.item_list_name, items: [item] });
				// At once: a request that starts while the page is being left may be cancelled
				flush();
			}
		};
		document.addEventListener('click', chooseProduct, true);
		document.addEventListener('auxclick', chooseProduct, true);

		cbj(document).on('cbPageSwitchEnd', (event, pageId) => {
			module.track('configure_page', Object.assign({ configurator_page_id: String(pageId) }, viewData('configurator')));
		});

		cbj(document).on('cbRequiredProductSelectionsMade', () => {
			const params = viewData('configurator');
			if (params.items && firstTime('configure_complete-' + params.items[0].item_id)) {
				module.track('configure_complete', params);
			}
		});

		// A quote asked for right from the configurator, without the cart
		document.addEventListener('cbQuoteDialogOpened', () => {
			const params = viewData('configurator');
			if (params.items && firstTime('quote_request_start-' + params.items[0].item_id)) {
				module.track('quote_request_start', params);
			}
		});

		// Classic checkout
		cbj(document).on('cb.checkout.address_saved', () => module.track('add_shipping_info', viewData('checkout')));
		cbj(document).on('cb.checkout.payment_saved', () => module.track('add_payment_info', viewData('checkout')));

		// Commerce checkout: the address and the payment method are decided when the form is sent
		document.addEventListener('submit', (event) => {
			const form = event.target;
			if (!form.matches?.('.commerce2-checkout-grid') || event.defaultPrevented) {
				return;
			}
			const params = viewData('checkout');
			const method = form.querySelector('input[name="payment_provider_id"]:checked')?.closest('label')?.querySelector('.commerce2-payment-name')?.textContent.trim();
			module.track('add_shipping_info', params);
			module.track('add_payment_info', method ? Object.assign({ payment_type: method }, params) : params);
			flush();
		});

		document.addEventListener('cbCartSaved', () => module.track('save_cart', {}));

		document.addEventListener('visibilitychange', () => {
			if (document.visibilityState === 'hidden') {
				// They left before the store answered: what they did counts all the same
				if (context === null && waiting.length) {
					context = unknownContext();
					waiting.splice(0).forEach(push);
				}
				flush();
			}
		});
	};

	/** Consent mode, only where the store left it to ConfigBox: everything denied until the banner says otherwise */
	const startConsentMode = function() {
		const answer = function() {
			const statistics = consent.isGranted('statistics') ? 'granted' : 'denied';
			const marketing = consent.isGranted('marketing') ? 'granted' : 'denied';
			return { analytics_storage: statistics, ad_storage: marketing, ad_user_data: marketing, ad_personalization: marketing };
		};
		gtag('consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', wait_for_update: 500 });
		if (Object.values(answer()).includes('granted')) {
			gtag('consent', 'update', answer());
		}
		document.addEventListener('cbx:consent-changed', () => gtag('consent', 'update', answer()));
	};

	/** @returns {number} How often the page has the code of this container */
	const countTagManagerScripts = function(containerId) {
		return Array.from(document.scripts).filter((script) => /\/gtm\.js\?/.test(script.src) && new URL(script.src).searchParams.get('id') === containerId).length;
	};

	/** Tells the store whether its website has the container of the settings - the Google set-up shows it */
	const reportTagManager = function() {
		const wanted = server.config.tracking.containerId;
		const scripts = countTagManagerScripts(wanted);
		let state = '';
		let container = wanted;
		if (scripts > 1) {
			state = 'twice';
		}
		else if (scripts === 1 || window.google_tag_manager?.[wanted]) {
			state = 'here';
		}
		else {
			container = Object.keys(window.google_tag_manager ?? {}).find((key) => /^GTM-[A-Z0-9]+$/.test(key));
			state = container ? 'other' : '';
		}
		if (state) {
			post('collect', { events: '[]', tag_manager: state, tag_manager_id: container }).catch(() => {});
		}
	};

	const loadTagManager = function(containerId) {
		// The website has it already: twice would count everything twice
		if (window.google_tag_manager?.[containerId] || countTagManagerScripts(containerId)) {
			return;
		}
		dataLayer().push({ 'gtm.start': Date.now(), event: 'gtm.js' });
		const script = document.createElement('script');
		script.async = true;
		script.src = 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(containerId)
			+ (server.config.tracking.dataLayer !== 'dataLayer' ? '&l=' + encodeURIComponent(server.config.tracking.dataLayer) : '');
		document.head.appendChild(script);
	};

	/**
	 * @exports configbox/tracking
	 */
	const module = {

		/** Runs once per page (main.js), while conversion tracking is on */
		init: function() {

			if (started) {
				return;
			}
			started = true;

			const config = server.config.tracking;
			if (config.consentDefault) {
				startConsentMode();
			}
			if (config.gtmContainerId) {
				loadTagManager(config.gtmContainerId);
			}

			listen();
			document.querySelectorAll('[data-cb-tracking]').forEach(readView);
			askServer();

			if (/[?&]placed=1/.test(window.location.search) || document.querySelector('.view-commerce2exit, .view-paymentresult')) {
				PAYMENT_CHECKS.forEach((delay) => window.setTimeout(askServer, delay));
			}
		},

		/**
		 * @param {string} name  Event name: lower case letters, digits, underscores
		 * @param {Object} [params] With `items` or `value` they go into `ecommerce`, else beside the event
		 */
		track: function(name, params) {
			if (server.config?.tracking) {
				take({ name: name, params: params ?? {} });
			}
		},

		/** Takes over events the server has queued since the page was loaded (after an XHR that put something in the cart) */
		refresh: function() {
			return server.config?.tracking ? askServer() : Promise.resolve();
		}

	};

	return module;

});
