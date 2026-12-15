/**
 * One place that decides how a <select> becomes a Tom Select.
 *
 * Seven modules used to construct Tom Select themselves, each with its own copy of the same options.
 * That is how a bug in those options survived being fixed: `controlInput: (options.length > 10) ?
 * undefined : null` was written to mean "default for long lists, none for short ones", but Tom Select's
 * default controlInput is an HTML string that *is* the search input, and an explicit undefined overrides
 * it with a falsy value — so the long lists that needed searching were the ones that never got a search
 * box. Fixing two copies left five behind.
 *
 * @module configbox/tomselect
 */
define(['tomselect'], function(TomSelect) {

	"use strict";

	/** Options above this count are worth searching. Mirrors the disable_search_threshold of the Chosen setup. */
	const SEARCH_THRESHOLD = 10;

	/** One level of a tree in an option's text. */
	const TREE_INDENT = '— ';

	/** Escapes a value for interpolation into an HTML attribute. */
	function escapeAttribute(value) {
		return String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
	}

	/**
	 * The translated "type to search" hint, published on the view wrapper by KenedoView::getViewAttributes().
	 * Empty when the attribute is absent, in which case the field simply carries no placeholder.
	 *
	 * @param {HTMLSelectElement} el
	 * @returns {string}
	 */
	function searchPlaceholder(el) {
		const wrapper = el.closest('[data-text-search]');
		return wrapper ? wrapper.getAttribute('data-text-search') : '';
	}

	/**
	 * Puts the translated "nothing matches" line (data-text-no-results on the view wrapper) into the
	 * settings' render - Tom Select's own is English ("No results found") on a German page. Without the
	 * attribute the stock line stays.
	 *
	 * @param {HTMLSelectElement} el
	 * @param {Object} settings
	 * @returns {void}
	 */
	function renderNoResults(el, settings) {
		const wrapper = el.closest('[data-text-no-results]');
		const text = wrapper ? wrapper.getAttribute('data-text-no-results') : '';
		if (text) {
			settings.render = Object.assign(settings.render || {}, {
				no_results: (data, escape) => `<div class="no-results">${escape(text)}</div>`
			});
		}
	}

	/**
	 * @exports configbox/tomselect
	 */
	let tomselect = {

		/**
		 * Whether this select is long enough that searching it is worth offering.
		 *
		 * @param {HTMLSelectElement} el
		 * @returns {boolean}
		 */
		wantsSearch: function(el) {
			// `data-always-search`: a list that is short today and long on a real install.
			return el.dataset.alwaysSearch === '1' || el.options.length > SEARCH_THRESHOLD;
		},

		/**
		 * Whether the instance on this select actually shows a search box. Cascades rebuild option lists, and
		 * an instance built when the list was short has no way to grow one later.
		 *
		 * @param {HTMLSelectElement} el
		 * @returns {boolean}
		 */
		hasSearch: function(el) {
			// Built with a search field = built with the dropdown_input plugin (see enhance()). The
			// field itself is no proof: it lives in the dropdown, which Tom Select only puts into the
			// page while it is open - asking `control_input.isConnected` answered "no search" for every
			// closed list, and the cascade rebuilt the instance on every change.
			return !!el.tomselect?.plugins?.loaded?.dropdown_input;
		},

		/**
		 * Enhances one select. Idempotent: Tom Select records its instance on element.tomselect, so an
		 * already-enhanced select is left alone.
		 *
		 * A long list gets its search box as a field of its own at the top of the dropdown (the dropdown_input
		 * plugin) instead of the stock behaviour, where the control quietly turns into a text box once opened.
		 * Nothing about that says "you may type", which is the one thing a 245-entry country list has to say.
		 *
		 * `controlInput` is always passed explicitly and never left to a default — see the note at the top of
		 * this module for what happens otherwise.
		 *
		 * @param {HTMLSelectElement} el
		 * @param {Object} [overrides] Extra Tom Select settings for the odd caller that needs them.
		 * @returns {void}
		 */
		enhance: function(el, overrides) {

			if (el.tomselect) {
				return;
			}

			const settings = {
				maxOptions: null,
				// keep the option order as rendered by the server / an AJAX cascade
				sortField: null
			};

			if (el.dataset.pickerSearchUrl) {
				tomselect.enhanceRemote(el, settings, overrides);
				return;
			}

			// An option may say why it cannot be picked (data-hint, written by
			// KenedoHtml::getSelectOptionTags next to the title attribute). Tom Select builds its own
			// entries and takes an option's data-* along but not its title, so the hint is put back.
			if (el.querySelector('option[data-hint]')) {
				settings.render = {
					option: (data, escape) => (data.hint
						? `<div title="${escape(data.hint)}">${escape(data.text)}</div>`
						: `<div>${escape(data.text)}</div>`)
				};
			}

			// A tree (the website groups: "— " per level, ConfigboxApprovalRecipients::getGroupChoices()) shows
			// its indent in the list, and the chosen entry without it.
			if (Array.from(el.options).some((option) => option.text.startsWith(TREE_INDENT))) {
				settings.render = Object.assign(settings.render || {}, {
					item: (data, escape) => `<div>${escape(String(data.text).replace(/^(?:— )+/, ''))}</div>`
				});
			}

			if (tomselect.wantsSearch(el)) {

				settings.plugins = ['dropdown_input'];

				// The plugin moves this very element into the dropdown, so its placeholder is what labels the
				// search field.
				const placeholder = searchPlaceholder(el);
				settings.controlInput = placeholder
					? '<input type="text" autocomplete="off" placeholder="' + escapeAttribute(placeholder) + '" />'
					: '<input type="text" autocomplete="off" />';
			}
			else {
				settings.controlInput = null;
			}

			renderNoResults(el, settings);

			new TomSelect(el, Object.assign(settings, overrides || {}));
		},

		/**
		 * A select whose options live on the server: it renders the stored selection only and asks the
		 * URL in `data-picker-search-url` as the admin types (a join with `pickerSearch` above its
		 * threshold - the 50,000-part catalogue). The list opens with the first matches for an empty
		 * term, so it never looks broken; `data-picker-min-chars` holds the search back until that
		 * many characters are typed.
		 *
		 * @param {HTMLSelectElement} el
		 * @param {Object} settings
		 * @param {Object} [overrides]
		 * @returns {void}
		 */
		enhanceRemote: function(el, settings, overrides) {

			const url = el.dataset.pickerSearchUrl;
			const minChars = parseInt(el.dataset.pickerMinChars || '0', 10);
			const placeholder = searchPlaceholder(el);

			settings.plugins = ['dropdown_input'];
			settings.controlInput = placeholder
				? '<input type="text" autocomplete="off" placeholder="' + escapeAttribute(placeholder) + '" />'
				: '<input type="text" autocomplete="off" />';
			settings.valueField = 'value';
			settings.labelField = 'text';
			settings.searchField = ['text'];
			settings.preload = 'focus';
			settings.loadThrottle = 250;
			settings.maxOptions = 100;
			settings.shouldLoad = (query) => query.length >= minChars;
			// The address may come without a query string (Magento, search-engine-friendly links).
			settings.load = async function(query, callback) {
				try {
					const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}term=${encodeURIComponent(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
					const body = await response.json();
					callback(body?.data?.options ?? []);
				}
				catch (e) {
					callback();
				}
			};

			renderNoResults(el, settings);

			new TomSelect(el, Object.assign(settings, overrides || {}));

		}

	};

	return tomselect;

});
