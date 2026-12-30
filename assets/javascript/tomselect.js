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
import TomSelect from 'tomselect';

/** Options above this count are worth searching. Mirrors the disable_search_threshold of the Chosen setup. */
const SEARCH_THRESHOLD = 10;

/** What an option is found by: its text and the line under it (data-detail). */
const SEARCH_FIELDS = ['text', 'detail'];

/** The score of an option that stays whatever is typed (data-keep): below every match. */
const KEPT_SCORE = 1e-9;

/** Pixels between a field and its list over a dialog, and between the list and the screen's edge. */
const GAP = 4;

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
 * An option with a second line (data-detail): a customer's contact person and e-mail address under the name.
 *
 * @param {Object} settings
 * @returns {void}
 */
function renderDetail(settings) {
	const plain = settings.render?.option ?? ((data, escape) => `<div>${escape(data.text)}</div>`);
	settings.render = Object.assign(settings.render || {}, {
		option: (data, escape) => (data.detail
			? `<div>${escape(data.text)}<span class="ts-dropdown-detail">${escape(data.detail)}</span></div>`
			: plain(data, escape))
	});
}

/**
 * Options marked data-keep are choices, not finds ("A new customer"): they stay at the list's end, below
 * what scrolls, whatever is typed. The arrow keys reach them after the last match.
 *
 * @param {HTMLSelectElement} el
 * @param {Object} settings
 * @returns {void}
 */
function scoreKept(el, settings) {
	if (el.querySelector('option[data-keep]')) {
		settings.score = function(query) {
			const score = this.getScoreFunction(query);
			return (option) => (option.keep ? KEPT_SCORE : score(option));
		};
		// Every match is listed: a cut would take the kept ones, which come last.
		settings.maxOptions = null;
	}
}

/**
 * The other half of scoreKept(), once the instance is there.
 *
 * @param {TomSelect} instance
 * @param {HTMLSelectElement} el
 * @param {Map<string, {more: boolean, problem: string}>} answers What the server said, by what was typed
 * @returns {void}
 */
function placeKept(instance, el, answers) {

	const kept = Object.values(instance.options).filter((option) => option.keep);

	if (!kept.length) {
		return;
	}

	// After every option that is still to come from the server.
	kept.forEach((option, index) => { option.$order = Number.MAX_SAFE_INTEGER - kept.length + index; });

	const list = instance.dropdown_content;
	const footer = document.createElement('div');
	footer.className = 'ts-dropdown-kept';
	footer.id = `${list.id}-kept`;
	footer.setAttribute('role', 'group');
	list.setAttribute('aria-owns', footer.id);
	instance.dropdown.append(footer);

	const note = (text) => {
		const line = document.createElement('div');
		line.className = 'ts-dropdown-note';
		line.setAttribute('role', 'status');
		line.textContent = text;
		list.append(line);
	};

	instance.hook('after', 'refreshOptions', () => {

		footer.replaceChildren(...Array.from(list.querySelectorAll('[data-selectable]')).filter((node) => instance.options[node.dataset.value]?.keep));

		// Enter takes what is marked: a match before a kept choice, and none of these while the server is
		// still looking. Only an untouched list starts on the kept choice that is selected.
		const active = instance.activeOption;
		const isSelected = !instance.lastQuery && active?.dataset.value === instance.getValue();
		const match = list.querySelector('[data-selectable]');
		if (active && footer.contains(active) && !isSelected) {
			if (match) {
				instance.setActiveOption(match);
			}
			else if (instance.loading) {
				instance.clearActiveOption();
			}
		}

		const answer = answers.get(instance.lastQuery ?? '');

		if (!list.children.length) {
			note(answer?.problem || el.dataset.textNoResults || '');
		}
		else if (answer?.more && el.dataset.textMore) {
			note(el.dataset.textMore);
		}

		instance.positionDropdown();
	});

	// Tom Select looks for its options in the part that scrolls only.
	instance.selectable = () => instance.dropdown.querySelectorAll('[data-selectable]');
	instance.canSelect = (option) => instance.isOpen && !!option && instance.dropdown.contains(option);

	const getAdjacent = instance.getAdjacent;
	instance.getAdjacent = (option, direction, type) => {
		if (type === 'item') {
			return getAdjacent.call(instance, option, direction, type);
		}
		const all = Array.from(instance.selectable());
		return option ? (all[all.indexOf(option) + direction] ?? null) : null;
	};

	const scrollToOption = instance.scrollToOption;
	instance.scrollToOption = (option, behavior) => {
		if (!footer.contains(option)) {
			scrollToOption.call(instance, option, behavior);
		}
	};
}

/**
 * A select in a dialog (data-over-dialog): its list lies over the dialog instead of inside the part that
 * scrolls, which would cut it off. It sits below its field, or above it where there is more room, and is
 * no higher than the room on the screen - what a phone's keyboard leaves of it.
 *
 * @param {TomSelect} instance
 * @param {Element} dialog The .modal
 * @param {boolean} isRemote The options come from the server
 * @returns {void}
 */
function placeOverDialog(instance, dialog, isRemote) {

	const list = instance.dropdown_content;
	const dropdown = instance.dropdown;
	let isAbove = null;

	instance.positionDropdown = () => {

		if (!instance.isOpen) {
			return;
		}

		const field = instance.control.getBoundingClientRect();
		const screenTop = window.visualViewport?.offsetTop ?? 0;
		const screenBottom = screenTop + (window.visualViewport?.height ?? window.innerHeight);
		const below = screenBottom - field.bottom - 2 * GAP;
		const above = field.top - screenTop - 2 * GAP;

		dropdown.style.setProperty('--cb-list-room', '100vh');
		// Decided when it opens: a list that gets shorter while somebody types stays on its side.
		const around = dropdown.offsetHeight - list.offsetHeight;
		// One that is still to come from the server gets as high as the stylesheet lets it.
		const wanted = isRemote ? around + parseFloat(getComputedStyle(list).maxHeight) : dropdown.offsetHeight;
		isAbove ??= (wanted > below && above > below);

		dropdown.classList.toggle('is-above', isAbove);
		dropdown.style.setProperty('--cb-list-room', `${Math.max((isAbove ? above : below) - around, 0)}px`);
		dropdown.style.left = `${field.left}px`;
		dropdown.style.width = `${field.width}px`;
		dropdown.style.top = isAbove ? 'auto' : `${field.bottom + GAP}px`;
		dropdown.style.bottom = isAbove ? `${window.innerHeight - field.top + GAP}px` : 'auto';
	};

	const onScroll = (event) => {
		if (!dropdown.contains(event.target)) {
			instance.positionDropdown();
		}
	};

	// A phone's keyboard came or went: there is another amount of room.
	const onResize = () => {
		isAbove = null;
		instance.positionDropdown();
	};

	instance.on('dropdown_open', () => {
		dialog.addEventListener('scroll', onScroll, { capture: true, passive: true });
		window.visualViewport?.addEventListener('resize', onResize);
	});

	instance.on('dropdown_close', () => {
		isAbove = null;
		dropdown.classList.remove('is-above');
		dialog.removeEventListener('scroll', onScroll, { capture: true });
		window.visualViewport?.removeEventListener('resize', onResize);
	});

	// The list is at the end of the dialog's markup: without this, Tab went on from there.
	instance.control_input.addEventListener('keydown', (event) => {
		if (event.key === 'Tab' && instance.isOpen) {
			instance.close();
		}
	}, true);
}

/**
 * @param {HTMLSelectElement} el
 * @param {Object} settings
 * @param {Object} [overrides]
 * @param {Map<string, {more: boolean, problem: string}>} [answers]
 * @returns {void}
 */
function build(el, settings, overrides, answers = new Map()) {

	const dialog = (el.dataset.overDialog === '1') ? el.closest('.modal') : null;

	if (dialog) {
		settings.dropdownParent = dialog;
	}

	renderNoResults(el, settings);
	renderDetail(settings);
	scoreKept(el, settings);

	// Tom Select points the label to its control and leaves it there when the instance goes: pointed back
	// first, a select enhanced a second time has its name too.
	document.querySelector(`label[for="${CSS.escape(`${el.id}-ts-control`)}"]`)?.setAttribute('for', el.id);

	const instance = new TomSelect(el, Object.assign(settings, overrides || {}));

	// The hidden <select> stays in the accessibility tree, but its label now points to the control: it keeps
	// its name by the label's id, also when the instance goes again.
	const label = document.querySelector(`label[for="${CSS.escape(`${el.id}-ts-control`)}"]`);
	if (label && !el.hasAttribute('aria-label') && !el.hasAttribute('aria-labelledby')) {
		label.id = label.id || `${el.id}-label`;
		el.setAttribute('aria-labelledby', label.id);
	}

	// It copies the select's autocomplete token to the search field: the browser would offer, or fill in,
	// the customer's country where the list is searched.
	if (el.hasAttribute('autocomplete')) {
		instance.control_input?.setAttribute('autocomplete', 'off');
	}

	// A browser that fills in an address sets the hidden <select> itself and fires input and change on it: the list
	// on screen follows. After Tom Select's own change the two say the same, so nothing loops.
	if (!el.multiple) {
		const follow = () => {
			const shown = instance.items.length ? String(instance.items[0]) : '';
			if (el.value !== shown && (el.value === '' || instance.options[el.value] !== undefined)) {
				instance.setValue(el.value, true);
			}
		};
		el.addEventListener('change', follow);
		el.addEventListener('input', follow);
		instance.on('destroy', () => {
			el.removeEventListener('change', follow);
			el.removeEventListener('input', follow);
		});
	}

	tomselect.syncAria(el);

	// Tom Select puts the select's empty option ("Choose a customer") into the search field as well.
	if (tomselect.hasSearch(el) && searchPlaceholder(el)) {
		instance.control_input.placeholder = searchPlaceholder(el);
	}

	if (dialog) {
		placeOverDialog(instance, dialog, !!el.dataset.pickerSearchUrl);
	}

	placeKept(instance, el, answers);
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
		// `data-always-search`: a list that is short today and long on a real install. And one that is
		// searched on the server holds only what is chosen.
		return el.dataset.alwaysSearch === '1' || !!el.dataset.pickerSearchUrl || el.options.length > SEARCH_THRESHOLD;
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
		// closed list, and the cascade rebuilt the instance on every change. Asked by key: a plugin that
		// returns nothing, as this one, is kept as undefined.
		return 'dropdown_input' in (el.tomselect?.plugins?.loaded ?? {});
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

		// Tom Select moves the select's own options around, so what the page put first is noted before: a
		// list's "Reset filters" goes back to it (kenedo.js, onResetListFilters).
		el.dataset.firstValue = el.options[0]?.value ?? '';

		const settings = {
			maxOptions: null,
			// Keep the option order as rendered by the server / an AJAX cascade. Not null: Tom Select
			// keeps its options in an object keyed by value, and a browser walks number keys by size -
			// a list of records came out in the order of their ids.
			sortField: '$order',
			searchField: SEARCH_FIELDS,
			// The list follows the typing at once. Tom Select waits 300 ms, and Enter in that time took what was
			// marked for the text before. (Asking a server still waits, see loadThrottle.)
			refreshThrottle: 0,
			// A choice whose value is '' and that has a label ("None - PDF only", "No restriction") is a choice
			// like any other. Tom Select drops '' options by default and shows an empty field for them, so a
			// setting stored as "none" looked unset (the E-invoice format of the settings). An option marked
			// data-placeholder ("Choose a customer", ConfigboxCustomerSelect) is a prompt, not a choice: it labels
			// the empty field and is no row of the list.
			allowEmptyOption: Array.from(el.options).some((option) => option.value === '' && option.text.trim() !== '' && !('placeholder' in option.dataset))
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

		build(el, settings, overrides);
	},

	/**
	 * The select's options were replaced (a country's states): its list shows them. Tom Select keeps options of
	 * its own and does not notice.
	 *
	 * clearOptions() first because sync() only ADDS options found in the DOM - it does not remove ones that were
	 * deleted (e.g. the previous country's states). Without the clear, stale options accumulate and a leftover
	 * selection can stick. clearOptions() + sync() makes Tom Select mirror the DOM exactly, including the value.
	 *
	 * @param {HTMLSelectElement} el One that was not enhanced is left alone
	 * @returns {void}
	 */
	refresh: function(el) {

		if (!el.tomselect) {
			return;
		}

		// Whether a search box is warranted can change with the option list, and this is the place where the
		// option list changes: the state dropdown is enhanced while it still holds "select a country first" —
		// one option, no search — and comes back from the cascade with fifty. Tom Select decides about its
		// control input when it is constructed and offers no way to add one later, so when the verdict flips
		// the instance is rebuilt. The selected value survives it.
		if (tomselect.wantsSearch(el) !== tomselect.hasSearch(el)) {

			const value = el.value;
			const options = el.innerHTML;

			el.tomselect.destroy();

			// destroy() restores the markup Tom Select captured when it was constructed. For the state dropdown
			// that markup is "select a country first" — precisely the options the cascade has just replaced — so
			// the freshly fetched list has to be put back before the new instance reads it.
			el.innerHTML = options;
			el.value = value;

			tomselect.enhance(el);

			return;
		}

		// Opened while its entries were still on their way: putting them in closes it, so it is opened again, with
		// what the customer has typed so far
		const isOpen = el.tomselect.isOpen && !el.disabled;
		const typed = el.tomselect.control_input.value;

		el.tomselect.clearOptions();
		el.tomselect.sync();

		if (isOpen) {
			el.tomselect.focus();
			el.tomselect.open();
			el.tomselect.setTextboxValue(typed);
			el.tomselect.refreshOptions();
		}
	},

	/**
	 * The <select> is hidden and an element of Tom Select's has the focus: required, invalid and the
	 * message's id are said there too. Called again whenever they change (configbox/fielderrors).
	 *
	 * @param {Element} el A select, or any other field (left alone)
	 * @returns {void}
	 */
	syncAria: function(el) {
		const node = el.tomselect?.focus_node;
		if (!node) {
			return;
		}
		['aria-required', 'aria-invalid', 'aria-describedby'].forEach(function(name) {
			if (el.hasAttribute(name)) {
				node.setAttribute(name, el.getAttribute(name));
			}
			else {
				node.removeAttribute(name);
			}
		});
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
		const answers = new Map();

		settings.plugins = ['dropdown_input'];
		settings.controlInput = placeholder
			? '<input type="text" autocomplete="off" placeholder="' + escapeAttribute(placeholder) + '" />'
			: '<input type="text" autocomplete="off" />';
		settings.valueField = 'value';
		settings.labelField = 'text';
		settings.preload = 'focus';
		settings.loadThrottle = 250;
		settings.maxOptions = 100;
		settings.shouldLoad = (query) => query.length >= minChars;
		// The address may come without a query string (Magento, search-engine-friendly links).
		settings.load = async function(query, callback) {
			try {
				const response = await fetch(`${url}${url.includes('?') ? '&' : '?'}term=${encodeURIComponent(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
				const body = await response.json();
				answers.set(query, { more: body?.data?.more === true, problem: (body?.success === false) ? (body.feedback || '') : '' });
				callback(body?.data?.options ?? []);
			}
			catch (e) {
				answers.set(query, { more: false, problem: el.dataset.textFailed || '' });
				// Typed again, it is asked again.
				delete this.loadedSearches[query];
				callback();
			}
		};

		build(el, settings, overrides, answers);
	}

};

export default tomselect;
