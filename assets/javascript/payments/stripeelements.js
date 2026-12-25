/**
 * @module configbox/payments/stripeelements
 *
 * Stripe's Payment Element in the storefront's look, for the Commerce payment page and the classic result page:
 * our colours and field size, a font close to ours, and the label inside the field (Appearance API, `labels:
 * 'floating'`). The fields are Stripe's, in Stripe's frames, so their look is handed over as values: the colours are
 * read as the page draws them (a token holds light-dark(), which Stripe does not know) and again when the scheme
 * changes.
 *
 * No font file is handed over: Stripe's frame may load one only where the store's server allows it (CORS), which a
 * store's server does not do by itself - the browser would refuse the file and log an error on every page. The fields
 * use the system fonts the storefront falls back to. A store that serves its font with CORS adds it in
 * `cbx:stripe-options` (docs/customization/storefront/checkout-and-quotes.md).
 */
define(['cbj'], function() {

	"use strict";

	/**
	 * @exports configbox/payments/stripeelements
	 */
	const module = {

		/**
		 * Before the fields are made, and again when the page turns light or dark, `cbx:stripe-options` bubbles from the
		 * slot: a store's script can change `detail.elements` (options of Stripe's elements()) and `detail.payment` (of the
		 * Payment Element, first time only). See docs/customization/storefront/checkout-and-quotes.md.
		 *
		 * @param {Object} stripe        Stripe(publishableKey)
		 * @param {string} clientSecret
		 * @param {HTMLElement} slot     Where the fields go; a part of the view
		 * @param {string} [language]    A tag like de-DE; default: the page's
		 * @param {Object} [billingDetails] The order's billing address as Stripe names it ({name, email, phone,
		 *                                  address: {line1, line2, city, postal_code, state, country}}): Stripe's
		 *                                  fields start with it instead of guessing the country from the IP address
		 * @param {Object} [wallets] The Payment Element's `wallets`: {applePay, googlePay, link: 'never'} for those left out
		 * @returns {{elements: Object, paymentElement: Object}} mounted; ready on the element's `ready` event
		 */
		mount: function(stripe, clientSecret, slot, language, billingDetails, wallets) {

			let drawn = JSON.stringify(module.getAppearance(slot));
			const options = module.getOptions(slot, {
				clientSecret: clientSecret,
				locale: module.getLocale(language || document.documentElement.lang),
				fonts: [],
				appearance: module.getAppearance(slot)
			}, module.getPaymentOptions(billingDetails, wallets));

			const elements = stripe.elements(options.elements);
			const paymentElement = elements.create('payment', options.payment);
			paymentElement.mount(slot);

			module.followColorScheme(function() {
				const appearance = module.getAppearance(slot);
				if (JSON.stringify(appearance) === drawn) {
					return; // something else on the page changed
				}
				drawn = JSON.stringify(appearance);
				elements.update({ appearance: module.getOptions(slot, { appearance: appearance }).elements.appearance });
			});

			return { elements: elements, paymentElement: paymentElement };

		},

		/**
		 * @param {Object} [billingDetails] see mount()
		 * @param {Object} [wallets] see mount()
		 * @returns {Object} options of the Payment Element: the billing details it starts with and the wallets left out,
		 *                   where there are any
		 */
		getPaymentOptions: function(billingDetails, wallets) {
			const options = {};
			if (billingDetails && Object.keys(billingDetails).length > 0) {
				options.defaultValues = { billingDetails: billingDetails };
			}
			if (wallets && Object.keys(wallets).length > 0) {
				options.wallets = wallets;
			}
			return options;
		},

		/**
		 * @param {HTMLElement} slot
		 * @param {Object} elementsOptions
		 * @param {Object} [paymentOptions]
		 * @returns {{elements: Object, payment: Object}} after the store's scripts had their say
		 */
		getOptions: function(slot, elementsOptions, paymentOptions) {
			const options = { elements: elementsOptions, payment: paymentOptions || {} };
			slot.dispatchEvent(new CustomEvent('cbx:stripe-options', { bubbles: true, detail: options }));
			return options;
		},

		/** Calls back when the page turns light or dark: by the site's switch or by the device. */
		followColorScheme: function(callback) {
			window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', callback);
			new MutationObserver(callback).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme', 'data-color-scheme', 'class'] });
		},

		/** A colour as #rrggbb: Stripe cannot read color-mix() or color(srgb …), which a token may come out as. */
		getPlainColour: function(colour) {
			const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
			context.fillStyle = colour;
			context.fillRect(0, 0, 1, 1);
			return '#' + Array.from(context.getImageData(0, 0, 1, 1).data).slice(0, 3).map((part) => part.toString(16).padStart(2, '0')).join('');
		},

		/**
		 * @param {HTMLElement} slot
		 * @returns {Object} for elements({appearance})
		 */
		getAppearance: function(slot) {

			const probe = document.createElement('span');
			probe.hidden = true;
			slot.parentNode.appendChild(probe);

			const colour = function(token) {
				probe.style.color = 'var(' + token + ')';
				return module.getPlainColour(getComputedStyle(probe).color);
			};

			const colours = {
				surface: colour('--cb-surface'),
				text: colour('--cb-text'),
				muted: colour('--cb-text-muted'),
				border: colour('--cb-field-border'),
				focus: colour('--cb-field-focus-border'),
				danger: colour('--cb-danger'),
				primary: colour('--cb-primary')
			};
			const radius = getComputedStyle(slot).getPropertyValue('--cb-radius-control').trim() || '14px';
			probe.remove();

			return {
				theme: 'flat',
				labels: 'floating',
				disableAnimations: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
				variables: {
					// The storefront's own font is not in Stripe's frame (see above): the system fonts it falls back to
					fontFamily: "system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
					fontSizeBase: '16px',
					borderRadius: radius,
					colorPrimary: colours.primary,
					colorBackground: colours.surface,
					colorText: colours.text,
					colorTextSecondary: colours.muted,
					colorTextPlaceholder: colours.muted,
					colorDanger: colours.danger
				},
				rules: {
					'.Input': { border: '1px solid ' + colours.border, boxShadow: 'none', padding: '9px 17px' },
					'.Input:hover': { borderColor: colours.muted },
					// --cb-field-focus-border and --cb-field-focus; 29 is their 16 %
					'.Input:focus': { borderColor: colours.focus, outline: 'none', boxShadow: '0 0 0 3px ' + colours.focus + '29' },
					'.Input--invalid': { borderColor: colours.danger, color: colours.text },
					'.Input--invalid:focus': { borderColor: colours.danger, boxShadow: '0 0 0 3px ' + colours.danger + '29' },
					'.Label': { color: colours.muted },
					'.Label--floating': { fontSize: '12px' },
					'.Label--resting': { fontSize: '16px' },
					'.Label--invalid': { color: colours.danger },
					'.Error': { fontSize: '14px', color: colours.danger }
				}
			};

		},

		/**
		 * @param {string} tag The page's language, e.g. de-DE
		 * @returns {string} as Stripe names it: the language, with the country where Stripe knows more than one
		 */
		getLocale: function(tag) {
			// Joomla writes the page's language in lower case ("en-gb")
			const language = (tag || '').toLowerCase();
			const withCountry = ['en-GB', 'fr-CA', 'pt-BR'].find((locale) => locale.toLowerCase() === language);
			return withCountry || language.slice(0, 2) || 'auto';
		}

	};

	return module;

});
