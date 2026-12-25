/**
 * @module configbox/payments/nexicheckout
 *
 * Nexi Checkout on the Commerce payment page (views/commerce2payment/tmpl/nexi.php): Nexi's Embedded Checkout, a frame
 * of Nexi's with the payment methods, their fields and Nexi's own Pay button. No card data reaches the shop.
 *
 * The frame is paid from its own button, so the page's Pay button is hidden (the form gets `has-provider-button`).
 * When Nexi says the payment is completed, the page's confirm() asks the server, which reads the payment back from
 * Nexi - the frame's word alone counts for nothing.
 *
 * A payment the shop ended (the cart was ordered in another window, withdrawPayment()) still shows Nexi's whole form, and
 * its Pay only says "Payment failed" in the frame - no event reaches the page. So the page asks the server itself when the
 * customer turns to it (back to the tab, a click into the frame) and goes to the order that was placed.
 *
 * `cbx:nexi-options` bubbles from the frame's container before the frame is made: a store's script changes
 * `detail.options` (Dibs.Checkout's options, `theme` among them). See docs/customization/com_configbox_payment_connectors.md.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/payments/nexicheckout
	 */
	const module = {

		/** @type {Object} the payment page (configbox/commerce2payment) */
		page: null,
		/** @type {Object|null} Dibs.Checkout */
		checkout: null,
		/** @type {number} when the server was last asked (checkOrdered) */
		askedAt: 0,

		/**
		 * @param {Object} page configbox/commerce2payment
		 */
		init: function(page) {

			module.page = page;
			const payload = page.data.payload || {};
			const container = document.getElementById('commerce2-nexi-checkout');

			if (!container || !payload.paymentId || !payload.checkoutKey || !payload.scriptUrl) {
				page.showNotStarted();
				return;
			}

			cbj('.commerce2-card-form').addClass('has-provider-button').on('submit', function(event) {
				event.preventDefault();
			});

			module.loadScript(payload.scriptUrl).then(function() {
				module.mount(container, payload);
			}, page.showNotStarted);

			// A click into Nexi's frame moves the focus there: the window loses it
			window.addEventListener('blur', function() {
				if (document.activeElement?.closest?.('#commerce2-nexi-checkout')) {
					module.checkOrdered();
				}
			});
			window.addEventListener('focus', module.checkOrdered);
			document.addEventListener('visibilitychange', function() {
				if (document.visibilityState === 'visible') {
					module.checkOrdered();
				}
			});

		},

		/**
		 * Nexi's script is no AMD module: it sets window.Dibs.
		 *
		 * @param {string} url
		 * @returns {Promise}
		 */
		loadScript: function(url) {

			return new Promise(function(resolve, reject) {

				if (window.Dibs?.Checkout) {
					resolve();
					return;
				}
				const script = document.createElement('script');
				script.src = url;
				script.async = true;
				script.onload = () => (window.Dibs?.Checkout ? resolve() : reject(new Error('Dibs.Checkout missing')));
				script.onerror = reject;
				document.head.appendChild(script);

			});

		},

		/**
		 * @param {HTMLElement} container
		 * @param {Object} payload {paymentId, checkoutKey, language}
		 */
		mount: function(container, payload) {

			const detail = {
				options: {
					checkoutKey: payload.checkoutKey,
					paymentId: payload.paymentId,
					containerId: container.id,
					language: payload.language || 'en-GB',
					theme: module.getTheme(container)
				}
			};
			container.dispatchEvent(new CustomEvent('cbx:nexi-options', { bubbles: true, detail: detail }));

			try {
				module.checkout = new window.Dibs.Checkout(detail.options);
			}
			catch (e) {
				module.page.showNotStarted();
				return;
			}

			// Nexi's constructor takes the theme on paper only; setTheme() is what the frame applies. Again when the
			// colour scheme changes, so a dark page does not keep a light frame. A theme set in Nexi's portal wins over both.
			module.applyTheme(detail.options.theme);
			window.matchMedia?.('(prefers-color-scheme: dark)').addEventListener?.('change', function() {
				module.applyTheme(module.getTheme(container));
			});

			module.checkout.on('pay-initialized', function() {
				module.page.hideError();
				module.checkout.send('payment-order-finalized', true);
			});

			module.checkout.on('payment-completed', function() {
				module.page.confirm({ intent_id: payload.paymentId });
			});

		},

		/**
		 * Asks the server whether this payment is still to be made. Paid meanwhile (the webhook), or the cart ordered in
		 * another window and this payment ended at Nexi: the page goes to the order. At most every few seconds; each
		 * question reads the payment from Nexi.
		 */
		checkOrdered: async function() {

			const now = Date.now();
			if (now - module.askedAt < 5000 || !module.page?.data?.urlStatus) {
				return;
			}
			module.askedAt = now;

			let answer = null;
			try {
				answer = await cbj.ajax({ url: module.page.data.urlStatus, method: 'GET', dataType: 'json' });
			}
			catch (e) {
				return;
			}
			if (answer?.status === 'paid' && answer.redirect) {
				module.page.leave(answer.redirect);
			}

		},

		/**
		 * @param {Object} theme Nexi's theme
		 */
		applyTheme: function(theme) {

			if (theme && typeof module.checkout?.setTheme === 'function') {
				try {
					module.checkout.setTheme(theme);
				}
				catch (e) {
					// Nexi's own look stays
				}
			}

		},

		/**
		 * The frame in the page's colours and font, read as the page draws them. Nexi reads plain colours only: the tokens
		 * are light-dark() and var() expressions, so each is drawn on a probe and read back as #rrggbb.
		 *
		 * @param {HTMLElement} container
		 * @returns {Object} Nexi's theme
		 */
		getTheme: function(container) {

			const style = window.getComputedStyle(container);
			const probe = document.createElement('span');
			probe.hidden = true;
			container.appendChild(probe);

			const colour = (value) => {
				if (!value) {
					return '';
				}
				probe.style.color = '';
				probe.style.color = value;
				const rgb = window.getComputedStyle(probe).color.match(/[\d.]+/g);
				if (!probe.style.color || !rgb || rgb.length < 3 || (rgb.length > 3 && Number(rgb[3]) === 0)) {
					return '';
				}
				return '#' + rgb.slice(0, 3).map((part) => Math.round(Number(part)).toString(16).padStart(2, '0')).join('');
			};
			const token = (name) => colour(style.getPropertyValue(name).trim());

			// The ground behind the frame: the first element up the tree that paints one
			let ground = '';
			for (let element = container; element && !ground; element = element.parentElement) {
				ground = colour(window.getComputedStyle(element).backgroundColor);
			}

			const text = token('--cb-text') || colour(style.color);
			const surface = token('--cb-surface') || ground;
			const radius = parseFloat(style.getPropertyValue('--cb-radius-control'));
			// One Google font name: the first of the stack. CBX serves its fonts as 'CB <name>'; Nexi knows them by <name>.
			const font = (style.getPropertyValue('--cb-font-text').trim() || style.fontFamily).split(',')[0]
				.trim().replace(/^['"]|['"]$/g, '').replace(/^CB /, '');

			const theme = {
				textColor: text,
				primaryColor: token('--cb-primary'),
				linkColor: token('--cb-link') || token('--cb-primary'),
				// Nexi's redesigned checkout colours its Pay button from this key (spelt so in Nexi's setTheme reference), not
				// from primaryColor, which colours outlines and radio buttons
				buttonbackgroundColor: token('--cb-primary'),
				buttonTextColor: token('--cb-text-inverse'),
				backgroundColor: ground || surface,
				panelColor: surface,
				panelTextColor: text,
				outlineColor: token('--cb-border'),
				primaryOutlineColor: token('--cb-field-border'),
				placeholderColor: token('--cb-text-muted'),
				fontFamily: font,
				buttonRadius: Number.isFinite(radius) ? radius + 'px' : ''
			};
			// Only now: a probe out of the page has no computed colour
			probe.remove();

			// A value left empty is Nexi's own
			Object.keys(theme).forEach((key) => {
				if (theme[key] === '' || theme[key] === undefined) {
					delete theme[key];
				}
			});
			return theme;

		}

	};

	return module;

});
