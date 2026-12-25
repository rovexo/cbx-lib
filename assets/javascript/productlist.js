/* global define: false */
/**
 * @module configbox/productlist
 *
 * The product list page (views/productlist). The page works without this module: the tabs
 * and "Show more" are links, the sort is a GET form, and the server renders whatever the address
 * says. This module does the same without reloading the page:
 *
 *   - a new sort order fetches the same address (output_mode=view_only) and swaps the
 *     page's [data-cb-plist-region] parts for the new ones; the address follows (pushState), so the
 *     back button and a shared link show the same state;
 *   - a tab leads to another list, a page with an address of its own. Where the server says that the rest
 *     of the website stays the same there (data-cb-plist-in-place), that page is fetched whole and what
 *     names the list is taken over: its regions, the tab's title, the canonical and language links, and the
 *     host's breadcrumb and language switcher (data-cb-plist-host-parts). Other tabs are plain links;
 *   - "Show more" fetches the next, longer page and appends the cards that are new;
 *   - while it waits, the cards stay where they are under a veil with a spinner (after 150 ms - a
 *     quick answer shows nothing), "Show more" says it is loading; nothing changes size;
 *   - afterwards a polite live region says how many products are shown, and the focus stays on
 *     the control that was used (or moves to the first new card after "Show more");
 *   - a failed request falls back to loading the address the normal way.
 */
define(['cbj'], function(cbj) {

	'use strict';

	const LOADING_AFTER_MS = 150;

	/**
	 * Other cards are in: the event `cbProductListUpdated` on the list (bubbles), for whoever follows what is shown.
	 *
	 * @param {HTMLElement} view The page fetched
	 * @param {boolean} otherList Whether it is another list
	 * @param {number[]} added The products "Show more" added
	 */
	const tellUpdate = function(view, otherList, added) {
		root.dispatchEvent(new CustomEvent('cbProductListUpdated', { bubbles: true, detail: { view: view, otherList: otherList, added: added } }));
	};

	let root = null;
	let controller = null;
	let loadingTimer = null;
	/** Path and query the page shows now (a step through the history compares with it) */
	let renderedAddress = '';

	const getAddress = function() {
		return window.location.pathname + window.location.search;
	};

	/**
	 * Which list an address is for: its path, and the id where the site has no readable addresses.
	 *
	 * @param {string} address
	 * @returns {string}
	 */
	const getListKey = function(address) {
		const url = new URL(address, window.location.href);
		return url.pathname + '?' + (url.searchParams.get('list_id') ?? '');
	};

	/**
	 * @param {string} url
	 * @param {AbortSignal} signal
	 * @param {boolean} wholePage Whether to fetch the page with the website around the list
	 * @returns {Promise<HTMLElement>} The [data-cb-plist] element of the page at that address
	 */
	const fetchView = async function(url, signal, wholePage) {

		const target = new URL(url, window.location.href);
		target.hash = '';

		if (!wholePage) {
			target.searchParams.set('output_mode', 'view_only');
		}

		const response = await fetch(target.toString(), { credentials: 'same-origin', signal: signal });

		if (!response.ok) {
			throw new Error('ConfigBox: the product list answered ' + response.status);
		}

		const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
		const view = doc.querySelector('[data-cb-plist]');

		if (!view) {
			throw new Error('ConfigBox: no product list in the answer');
		}

		return view;

	};

	const results = function() {
		return root.querySelector('[data-cb-plist-region="results"]');
	};

	const setLoading = function(loading) {

		const region = results();
		window.clearTimeout(loadingTimer);

		if (loading) {
			region.setAttribute('aria-busy', 'true');
			loadingTimer = window.setTimeout(function() {
				region.classList.add('is-loading');
			}, LOADING_AFTER_MS);
		}
		else {
			region.removeAttribute('aria-busy');
			region.classList.remove('is-loading');
		}

	};

	/**
	 * Says what the list shows now: the count line ("Showing 7 of 7 products") or the empty list's
	 * sentence. Set once the new content is in, and left there. The same words as last time (a new
	 * order of the same products) would not be read again, so they alternate a trailing no-break space.
	 */
	const announce = function() {

		const status = root.querySelector('[data-cb-plist-status]');
		const source = root.querySelector('.cb-plist-count, .cb-plist-empty-text');

		if (!status || !source) {
			return;
		}

		const text = source.textContent.trim();
		status.textContent = (status.textContent === text) ? text + '\u00A0' : text;

	};

	/**
	 * The server titles a filtered list "<Category> - <list>" (data-cb-plist-title); the host may have
	 * put its site name around that, so only that part of document.title is exchanged - as the
	 * configurator does per step.
	 *
	 * @param {HTMLElement} view The page fetched
	 */
	const updateTitle = function(view) {

		const oldPart = root.getAttribute('data-cb-plist-title') ?? '';
		const newPart = view.getAttribute('data-cb-plist-title') ?? '';

		if (oldPart === '' || newPart === '' || oldPart === newPart) {
			return;
		}

		if (document.title.indexOf(oldPart) !== -1) {
			document.title = document.title.replace(oldPart, newPart);
		}

		root.setAttribute('data-cb-plist-title', newPart);

	};

	/**
	 * Takes over what names the list outside of it, from the whole page fetched: the links in the head
	 * that say where this page is (canonical, hreflang) and the host's parts the server lists.
	 *
	 * @param {Document} doc
	 */
	const updateHostPage = function(doc) {

		const headLinks = 'link[rel="canonical"], link[rel="alternate"][hreflang]';

		document.head.querySelectorAll(headLinks).forEach((link) => link.remove());
		doc.head.querySelectorAll(headLinks).forEach((link) => document.head.appendChild(document.importNode(link, true)));

		const selector = root.getAttribute('data-cb-plist-host-parts');

		if (!selector) {
			return;
		}

		const parts = document.querySelectorAll(selector);
		const freshParts = doc.querySelectorAll(selector);

		if (parts.length === freshParts.length) {
			parts.forEach((part, i) => part.replaceWith(document.importNode(freshParts[i], true)));
		}

	};

	/**
	 * Replaces the regions with those of the page fetched. The control that had the focus gets it back
	 * in its new copy (same region, same place), so a keyboard visitor is where they were.
	 *
	 * @param {HTMLElement} view
	 * @param {boolean} otherList Whether it is another list: its title, description and edit buttons come
	 *                            along, and the sort with them
	 */
	const swapRegions = function(view, otherList) {

		const active = document.activeElement;
		let focusRegion = '';
		let focusIndex = -1;

		root.querySelectorAll('[data-cb-plist-region]').forEach(function(region) {
			if (active && region.contains(active)) {
				focusRegion = region.getAttribute('data-cb-plist-region');
				focusIndex = Array.from(region.querySelectorAll('a, select, button')).indexOf(active);
			}
		});

		view.querySelectorAll('[data-cb-plist-region]').forEach(function(fresh) {
			const name = fresh.getAttribute('data-cb-plist-region');
			const isOfList = (name === 'head' || name === 'edit');
			// The same list in another order keeps its head; another list's brings its own sort along
			if (isOfList !== otherList && (isOfList || fresh.parentElement.closest('[data-cb-plist-region="head"]'))) {
				return;
			}
			const old = root.querySelector('[data-cb-plist-region="' + name + '"]');
			if (old) {
				old.replaceWith(document.importNode(fresh, true));
			}
		});

		if (focusRegion !== '' && focusIndex > -1) {
			const region = root.querySelector('[data-cb-plist-region="' + focusRegion + '"]');
			const control = region ? region.querySelectorAll('a, select, button')[focusIndex] : null;
			control?.focus({ preventScroll: true });
		}

	};

	/**
	 * Shows the list at another address: another list or order was chosen, or the history moved.
	 *
	 * @param {string} url
	 * @param {boolean} push Whether this is a new history entry
	 */
	const show = async function(url, push) {

		controller?.abort();
		controller = new AbortController();
		const signal = controller.signal;

		const otherList = getListKey(url) !== getListKey(renderedAddress);

		setLoading(true);

		try {

			const view = await fetchView(url, signal, otherList);

			// A store's own template without that part: its title would stay the old list's
			if (otherList && !view.querySelector('[data-cb-plist-region="head"]')) {
				throw new Error('ConfigBox: the product list has no head to exchange');
			}

			if (push) {
				window.history.pushState({ cbProductList: true }, '', url);
			}

			renderedAddress = getAddress();
			swapRegions(view, otherList);
			updateTitle(view);

			if (otherList) {
				updateHostPage(view.ownerDocument);
			}

			announce();
			cbj(document).trigger('cbViewInjected');
			tellUpdate(view, otherList, []);

		}
		catch (error) {
			if (error.name !== 'AbortError') {
				window.location.href = url;
			}
		}
		finally {
			if (!signal.aborted) {
				setLoading(false);
			}
		}

	};

	/**
	 * "Show more": the longer page is fetched, the cards it has in addition are appended.
	 *
	 * @param {HTMLAnchorElement} button
	 */
	const showMore = async function(button) {

		if (button.classList.contains('is-busy')) {
			return;
		}

		const url = new URL(button.href, window.location.href);
		url.hash = '';

		button.classList.add('is-busy');
		button.setAttribute('aria-disabled', 'true');

		try {

			const view = await fetchView(url.toString(), undefined, false);
			const grid = root.querySelector('.cb-plist-grid');
			const freshGrid = view.querySelector('.cb-plist-grid');
			const freshMore = view.querySelector('.cb-plist-more');
			let firstNew = null;
			const added = [];

			freshGrid?.querySelectorAll(':scope > .cb-plist-item').forEach(function(item) {
				if (!document.getElementById(item.id)) {
					const imported = document.importNode(item, true);
					grid.appendChild(imported);
					firstNew = firstNew ?? imported;
					added.push(Number(imported.querySelector('[data-id]')?.dataset.id));
				}
			});

			root.querySelector('.cb-plist-more')?.replaceWith(document.importNode(freshMore, true));

			window.history.replaceState({ cbProductList: true }, '', url.toString());
			renderedAddress = getAddress();

			// The title of a product with nothing to open is no link: the heading itself takes the focus then.
			const title = firstNew?.querySelector('.cb-product-card-title');
			const titleLink = title?.querySelector('a');
			if (title && !titleLink) {
				title.setAttribute('tabindex', '-1');
			}
			(titleLink ?? title)?.focus({ preventScroll: true });
			announce();
			cbj(document).trigger('cbViewInjected');
			tellUpdate(view, false, added);

		}
		catch (error) {
			window.location.href = button.href;
		}

	};

	/** Clicks that mean "open elsewhere" stay the browser's. */
	const isPlainClick = function(event) {
		return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
	};

	const initBrowsing = function() {

		root.addEventListener('click', function(event) {

			if (!isPlainClick(event)) {
				return;
			}

			// "Show all products" in an empty category is the "All" tab; on an empty list it leads to another page.
			const chip = event.target.closest('.cb-chip[data-cb-plist-in-place], .cb-plist-empty-link[data-cb-plist-in-place]');

			if (chip) {
				event.preventDefault();
				// The tab shows it is chosen at once; the cards follow when they are in.
				root.querySelectorAll('.cb-plist-filter .cb-chip').forEach(function(other) {
					if (other.href === chip.href) {
						other.setAttribute('aria-current', 'true');
					}
					else {
						other.removeAttribute('aria-current');
					}
				});
				show(chip.href, true);
				return;
			}

			const more = event.target.closest('.cb-plist-more-btn');

			if (more) {
				event.preventDefault();
				showMore(more);
			}

		});

		root.addEventListener('change', function(event) {

			const select = event.target.closest('.cb-plist-sort select');

			if (!select) {
				return;
			}

			const form = select.form;
			const url = new URL(form.getAttribute('action') || window.location.pathname, window.location.href);

			new FormData(form).forEach(function(value, name) {
				if (value !== '') {
					url.searchParams.set(name, String(value));
				}
			});

			show(url.toString(), true);

		});

		renderedAddress = getAddress();

		window.addEventListener('popstate', function() {
			if (getAddress() !== renderedAddress) {
				show(window.location.href, false);
			}
		});

	};

	/**
	 * @exports configbox/productlist
	 */
	const module = {

		/**
		 * Draws the list again as the server has it now: same address, no new step in the history.
		 *
		 * @returns {Promise}
		 */
		refresh: function() {
			return root ? show(window.location.href, false) : Promise.resolve();
		},

		initListPage: function() {

			const view = document.querySelector('[data-cb-plist]');

			if (!view || view === root) {
				return;
			}

			root = view;
			initBrowsing();

			// For whoever waits for the page to take over (a test, a store's own script)
			root.setAttribute('data-cb-plist-ready', '1');

		},

	};

	return module;

});
