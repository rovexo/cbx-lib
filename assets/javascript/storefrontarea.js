/**
 * What the storefront's two areas - the partner area and the customer area (both carry
 * .commerce2-partner-view) - do on their lists and forms besides sending them:
 *
 * - the list filters (quotes, orders, customers) are searchable Tom Selects, drawn like the address
 *   selects of the forms below them;
 * - "Add a customer", "Add an address", "Edit" and "Change" bring their form into view below the
 *   site's sticky header and put the focus on the form's heading;
 * - "Show more" adds the next quotes or orders under the list, and on a phone the filters fold behind one
 *   "Filter" button (event cbx:list-rows-added on window, detail {table, firstRow}, after new rows came in);
 * - the tab row fits the width it has: the tabs that do not fit go into a "More" menu, and on a
 *   phone one button names the current tab and opens the list of all.
 *
 * Sending the forms is configbox/xhrforms', the address selects are configbox/customerform's.
 *
 * @module configbox/storefrontarea
 */
define(['cbj', 'configbox/tomselect'], function(cbj, tomselect) {

	"use strict";

	/** Room left between the site's sticky header and the top of the form, in pixels. */
	const SPACE_ABOVE = 16;

	/**
	 * How far down the page whatever the site keeps fixed at the top of the window (a sticky header,
	 * a fixed menu bar) reaches - the part of the window a form scrolled to the top would be under.
	 * Measured, not assumed: every site's template is different, and many change their header while
	 * the page scrolls.
	 *
	 * @returns {number}
	 */
	function coveredTop() {
		let bottom = 0;
		for (const element of document.elementsFromPoint(window.innerWidth / 2, 1)) {
			for (let node = element; node && node !== document.body && node !== document.documentElement; node = node.parentElement) {
				const position = window.getComputedStyle(node).position;
				if (position === 'fixed' || position === 'sticky') {
					bottom = Math.max(bottom, node.getBoundingClientRect().bottom);
					break;
				}
			}
		}
		return bottom;
	}

	/**
	 * Brings a form's top into view below the sticky header and puts the focus on its heading - so a
	 * keyboard or screen reader user hears which form they are in, and the first field is theirs to
	 * choose.
	 *
	 * @param {HTMLFormElement} form
	 */
	function jumpTo(form) {
		// 'instant' both times: a template with `scroll-behavior: smooth` would otherwise still be on
		// its way down when the second step measures and corrects, and the page ends up near the top.
		form.scrollIntoView({ block: 'start', behavior: 'instant' });
		// The header can change its height once the page scrolled: measure where it ended up.
		// And measure where the form ended up, too: a template's scroll-padding stops it short of the top.
		window.requestAnimationFrame(() => {
			const wanted = coveredTop() + SPACE_ABOVE;
			const now = form.getBoundingClientRect().top;
			if (Math.abs(now - wanted) > 1) {
				window.scrollBy({ top: now - wanted, behavior: 'instant' });
			}
			const heading = form.querySelector('h2');
			if (form.matches('details')) {
				form.querySelector('summary').focus({ preventScroll: true });
			}
			else if (heading) {
				heading.setAttribute('tabindex', '-1');
				heading.focus({ preventScroll: true });
			}
		});
	}

	/** Below this window width the tab row is always the one button that names the current tab. */
	const PHONE_QUERY = '(max-width: 767.98px)';

	/** With room for fewer tabs than this in the row, the one button reads better than a stub row. */
	const FEWEST_IN_ROW = 3;

	/** The tab rows already set up (an XHR answer can put a view in place again). */
	const fittedTabs = new WeakSet();

	/**
	 * The number waiting on a tab (approvals), 0 for none.
	 *
	 * @param {HTMLAnchorElement} link
	 * @returns {number}
	 */
	function tabCount(link) {
		const count = link.querySelector('.c2p-tab-count');
		return count ? (parseInt(count.textContent, 10) || 0) : 0;
	}

	/**
	 * Sets up one tab row: measures its tabs, lays them out for the width there is, and keeps doing so
	 * when the width changes. The menu (button + list) is a disclosure: the button says open or closed
	 * (aria-expanded), Escape closes it and gives the focus back to the button, a click elsewhere or
	 * tabbing out closes it, the arrow keys move through its links.
	 *
	 * @param {HTMLElement} nav nav.c2p-area-tabs
	 */
	function fitTabs(nav) {

		const row = nav.querySelector('.c2p-tabs-row');
		const more = nav.querySelector('.c2p-tabs-more');
		const toggle = more.querySelector('.c2p-tabs-toggle');
		const toggleText = toggle.querySelector('.c2p-tabs-toggle-text');
		const toggleOwn = toggle.querySelector('.c2p-tabs-toggle-own');
		const toggleOthers = toggle.querySelector('.c2p-tabs-toggle-others');
		const toggleHint = toggle.querySelector('.c2p-tabs-toggle-hint');
		const menu = more.querySelector('.c2p-tabs-menu');
		const links = Array.from(row.querySelectorAll('a.c2p-tab'));
		const active = links.find((link) => link.classList.contains('is-active')) || links[0];
		const phone = window.matchMedia(PHONE_QUERY);

		nav.classList.add('c2p-tabs-js');

		let widths = [];
		let gap = 0;
		let moreWidth = 0;
		let lastKey = '';

		/** The row's tabs' own widths, all shown, and the width of a "More" button. */
		function measure() {
			const wasCompact = nav.classList.contains('is-compact');
			nav.classList.remove('is-compact');
			links.forEach((link) => { link.hidden = false; });
			widths = links.map((link) => link.getBoundingClientRect().width);
			gap = parseFloat(window.getComputedStyle(row).columnGap) || 0;
			more.hidden = false;
			toggleText.textContent = nav.dataset.textMore;
			toggleOwn.hidden = true;
			// Room for a number on it, too: a tab with one may end up in the menu.
			toggleOthers.textContent = '9';
			toggleOthers.hidden = false;
			moreWidth = more.getBoundingClientRect().width;
			nav.classList.toggle('is-compact', wasCompact);
		}

		/**
		 * Which tabs stay in the row for a given width: from the first on, as many as fit next to a
		 * "More" button, the current one always among them (in its place).
		 */
		function tabsInRow(width) {
			const all = widths.reduce((sum, w) => sum + w, 0) + gap * (links.length - 1);
			if (all <= width) {
				return links.slice();
			}
			const room = width - moreWidth - gap;
			let used = widths[links.indexOf(active)];
			const keep = new Set([active]);
			for (let i = 0; i < links.length; i++) {
				if (links[i] === active) {
					continue;
				}
				if (used + gap + widths[i] > room) {
					break;
				}
				used += gap + widths[i];
				keep.add(links[i]);
			}
			return links.filter((link) => keep.has(link));
		}

		/** Puts copies of the given tabs in the menu: the same addresses, names and numbers. */
		function fillMenu(inMenu) {
			menu.textContent = '';
			inMenu.forEach((link) => {
				const item = document.createElement('li');
				const copy = document.createElement('a');
				copy.className = 'c2p-tabs-menu-link';
				copy.href = link.href;
				copy.dataset.tab = link.dataset.tab;
				if (link === active) {
					copy.classList.add('is-active');
					copy.setAttribute('aria-current', 'page');
				}
				const label = document.createElement('span');
				label.textContent = link.querySelector('.c2p-tab-label').textContent.trim();
				copy.appendChild(label);
				const count = tabCount(link);
				if (count) {
					const badge = document.createElement('span');
					badge.className = 'c2p-tabs-menu-count';
					badge.textContent = String(count);
					copy.appendChild(badge);
				}
				item.appendChild(copy);
				menu.appendChild(item);
			});
			// The one button of a phone: Log out comes last; the one on the Account tab hides meanwhile (.c2p-area-signed-in)
			// (configbox/signout handles every .cb-sign-out)
			if (nav.classList.contains('is-compact') && nav.dataset.signOutLabel) {
				const item = document.createElement('li');
				item.className = 'c2p-tabs-menu-sign-out';
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'c2p-tabs-menu-link cb-sign-out';
				button.dataset.return = nav.dataset.signOutReturn;
				button.dataset.busyLabel = nav.dataset.signOutBusy;
				button.textContent = nav.dataset.signOutLabel;
				item.appendChild(button);
				menu.appendChild(item);
			}
		}

		/**
		 * What the tabs' widths depend on: the row's width and the type the host sets (a WordPress
		 * theme's larger body text, a stylesheet or web font that arrives late). When it changes the
		 * tabs are measured again - whether they fit is measured, never assumed from the window width.
		 */
		function layoutKey() {
			const style = window.getComputedStyle(links[0] || nav);
			return [nav.clientWidth, style.fontSize, style.fontFamily, style.fontWeight, style.letterSpacing, style.paddingLeft, style.paddingRight].join('|');
		}

		/**
		 * Lays the row out for the width it has now.
		 * @param {boolean=} force measure and lay out even if nothing seems to have changed
		 */
		function layout(force) {
			const key = layoutKey();
			if (key === lastKey && !force) {
				return;
			}
			measure();
			lastKey = layoutKey();
			const width = nav.clientWidth;
			close(false);

			const inRow = phone.matches ? [] : tabsInRow(width);
			const compact = phone.matches || (inRow.length < links.length && inRow.length < FEWEST_IN_ROW);
			const inMenu = compact ? links : links.filter((link) => !inRow.includes(link));

			nav.classList.toggle('is-compact', compact);
			nav.classList.toggle('has-more', !compact && inMenu.length > 0);
			links.forEach((link) => { link.hidden = compact || !inRow.includes(link); });
			more.hidden = (inMenu.length === 0);

			// The button: "More", or on a phone the current tab's name and number.
			toggleText.textContent = compact ? active.querySelector('.c2p-tab-label').textContent.trim() : nav.dataset.textMore;
			const own = compact ? tabCount(active) : 0;
			toggleOwn.textContent = own ? String(own) : '';
			toggleOwn.hidden = !own;
			// The numbers waiting in the menu stay in sight on the button.
			const others = inMenu.reduce((sum, link) => sum + ((link === active) ? 0 : tabCount(link)), 0);
			toggleOthers.textContent = others ? String(others) : '';
			toggleOthers.hidden = !others;
			const hints = [];
			const waiting = others ? nav.dataset.textWaiting.replace('%s', String(others)) : '';
			// Hovering the number says what it counts.
			toggleOthers.title = waiting;
			if (others) {
				hints.push(waiting);
			}
			if (compact) {
				hints.push(nav.dataset.textAll);
			}
			toggleHint.textContent = hints.length ? ', ' + hints.join(', ') : '';

			fillMenu(inMenu);
		}

		function isOpen() {
			return toggle.getAttribute('aria-expanded') === 'true';
		}

		function open() {
			toggle.setAttribute('aria-expanded', 'true');
			menu.hidden = false;
		}

		/** @param {boolean} focusToggle give the focus back to the button */
		function close(focusToggle) {
			if (!isOpen()) {
				return;
			}
			toggle.setAttribute('aria-expanded', 'false');
			menu.hidden = true;
			if (focusToggle) {
				toggle.focus();
			}
		}

		function menuLinks() {
			return Array.from(menu.querySelectorAll('a, button'));
		}

		toggle.addEventListener('click', () => {
			if (isOpen()) {
				close(false);
			} else {
				open();
			}
		});

		toggle.addEventListener('keydown', (event) => {
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				open();
				const items = menuLinks();
				const current = items.find((item) => item.classList.contains('is-active'));
				(current || items[event.key === 'ArrowUp' ? items.length - 1 : 0])?.focus();
			}
		});

		menu.addEventListener('keydown', (event) => {
			const items = menuLinks();
			const index = items.indexOf(document.activeElement);
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				const step = (event.key === 'ArrowDown') ? 1 : -1;
				items[(index + step + items.length) % items.length]?.focus();
			} else if (event.key === 'Home' || event.key === 'End') {
				event.preventDefault();
				items[(event.key === 'Home') ? 0 : items.length - 1]?.focus();
			}
		});

		nav.addEventListener('keydown', (event) => {
			if (event.key === 'Escape' && isOpen()) {
				event.preventDefault();
				close(true);
			}
		});

		// Tabbing out of the menu, or clicking anywhere else, closes it.
		more.addEventListener('focusout', (event) => {
			if (isOpen() && event.relatedTarget && !more.contains(event.relatedTarget)) {
				close(false);
			}
		});
		document.addEventListener('click', (event) => {
			if (isOpen() && !more.contains(event.target)) {
				close(false);
			}
		});

		layout(true);

		// A web font that arrives later makes every tab wider: measure again.
		if (document.fonts && document.fonts.ready) {
			document.fonts.ready.then(() => {
				layout(true);
			});
		}

		if (window.ResizeObserver) {
			new ResizeObserver(() => layout()).observe(nav);
		} else {
			window.addEventListener('resize', () => layout());
		}
		// A host stylesheet that arrives after the script (larger text) shows once the page loaded.
		if (document.readyState !== 'complete') {
			window.addEventListener('load', () => layout(true), { once: true });
		}
		phone.addEventListener('change', () => {
			layout(true);
		});
	}

	/**
	 * Brings a section of the page into view, unfolded.
	 *
	 * @param {string} id of a section the page has
	 */
	const showSection = (id) => {
		const section = document.getElementById(id);
		if (section.matches('details')) {
			section.open = true;
		}
		jumpTo(section);
	};

	let sectionLinksReady = false;

	/**
	 * "Show more" under a quotes or orders list (commerce2customer/tmpl/list_paging.php): the longer list is fetched
	 * (the view only), its rows that are not on the page yet go under the list, the count and the button are
	 * replaced, the focus goes to the first new row's link and the status line says how many are shown now.
	 * Anything that goes wrong opens the longer list as a page.
	 *
	 * @param {HTMLAnchorElement} button
	 */
	const showMoreRows = async function(button) {

		if (button.classList.contains('is-busy')) {
			return;
		}

		const view = button.closest('.commerce2-partner-view');
		const more = button.closest('.c2p-list-more');
		const table = view?.querySelector('table[data-list]');
		const url = new URL(button.href, window.location.href);
		url.hash = '';

		if (!view || !more || !table) {
			window.location.href = button.href;
			return;
		}

		button.classList.add('is-busy');
		button.setAttribute('aria-disabled', 'true');

		try {
			const target = new URL(url.toString());
			target.searchParams.set('output_mode', 'view_only');
			const response = await fetch(target.toString(), { credentials: 'same-origin' });
			if (!response.ok) {
				throw new Error('ConfigBox: the list answered ' + response.status);
			}
			const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
			const freshTable = doc.querySelector('table[data-list="' + table.dataset.list + '"]');
			const freshMore = doc.querySelector('.c2p-list-more');
			if (!freshTable || !freshMore) {
				throw new Error('ConfigBox: no list in the answer');
			}

			const body = table.tBodies[0];
			let firstNew = null;
			Array.from(freshTable.tBodies[0]?.rows ?? []).forEach((row) => {
				if (row.id && document.getElementById(row.id)) {
					return;
				}
				const imported = document.importNode(row, true);
				body.appendChild(imported);
				firstNew = firstNew ?? imported;
			});

			const newMore = document.importNode(freshMore, true);
			more.replaceWith(newMore);
			window.history.replaceState(window.history.state, '', url.toString());

			const link = firstNew?.querySelector('a[href]');
			if (link) {
				link.focus({ preventScroll: true });
				link.scrollIntoView({ block: 'nearest' });
			}
			const status = view.querySelector('.c2p-list-more-status');
			const text = newMore.querySelector('.c2p-list-count')?.textContent.trim() ?? '';
			if (status && text) {
				status.textContent = (status.textContent === text) ? text + '\u00A0' : text;
			}
			// Bubbles: the new rows' own scripts (selection lists, Tom Selects) set themselves up
			window.dispatchEvent(new CustomEvent('cbx:list-rows-added', { detail: { table: table, firstRow: firstNew } }));
			cbj(document).trigger('cbViewInjected');
		}
		catch (error) {
			window.location.href = button.href;
		}
	};

	let listMoreReady = false;

	/**
	 * @exports configbox/storefrontarea
	 */
	const module = {

		/**
		 * "Show more" under the quotes and orders lists adds the next rows without loading the page (showMoreRows).
		 * One listener on the document, so it works on rows and buttons put in later, too.
		 */
		initListMoreEach: function() {
			if (listMoreReady) {
				return;
			}
			listMoreReady = true;
			document.addEventListener('click', (event) => {
				const button = event.target.closest?.('.commerce2-partner-view .c2p-list-more-btn');
				if (!button || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
					return;
				}
				event.preventDefault();
				showMoreRows(button);
			});
		},

		/**
		 * On a phone the filters fold behind one "Filter" button (it shows how many are in use); a filter in use does
		 * not open the fold by itself, the count says so. Without the script the fields stay open. Idempotent per bar.
		 */
		initFilterFoldEach: function() {
			document.querySelectorAll('.commerce2-partner-view form.c2p-filters').forEach((form) => {
				const toggle = form.querySelector(':scope > .c2p-filter-toggle');
				if (!toggle || form.classList.contains('has-fold')) {
					return;
				}
				form.classList.add('has-fold');
				toggle.addEventListener('click', () => {
					const open = !form.classList.contains('is-open');
					form.classList.toggle('is-open', open);
					toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
					if (open) {
						form.querySelector('.c2p-filters-fields input, .c2p-filters-fields select')?.focus();
					}
				});
			});
		},

		/**
		 * Makes the selects of the lists' filter bars searchable Tom Selects. Idempotent, like the
		 * address selects' init (an XHR answer puts the view in place again).
		 */
		initFilterSelectsEach: function() {
			document.querySelectorAll('.commerce2-partner-view .c2p-filters select').forEach((select) => {
				// Searchable however short the list is: a store's statuses are few, its customers many.
				select.dataset.alwaysSearch = '1';
				// "All customers" and "Every status" have an empty value - without this Tom Select
				// takes them for a placeholder, and the filter could not be taken off again.
				tomselect.enhance(select, { allowEmptyOption: true });
			});
		},

		/**
		 * A form the page was opened for ("Add a customer", "Edit" - the address ends in the form's id
		 * and the server marked it .is-wanted) is brought into view. A button that leads to the empty
		 * form already on the page brings it into view without loading the page again.
		 */
		initFormJumpEach: function() {

			document.querySelectorAll('.commerce2-partner-view form.c2p-form[id]').forEach((form) => {

				// What a save just changed (data-xhr-focus, configbox/xhrforms) keeps the view and the focus: the
				// address still ends in the form's id after "Change", but the form is no longer what is wanted
				const changed = form.closest('.cb-content')?.querySelector('[data-xhr-focus]');
				if (form.classList.contains('is-wanted') && window.location.hash === '#' + form.id && !form.dataset.jumpedTo && !changed) {
					form.dataset.jumpedTo = '1';
					jumpTo(form);
				}

				// Only the EMPTY form can stand in for the page the button would load: with a record
				// in it, "Add" has to load the page that holds an empty one.
				if (form.dataset.jumpInPlace !== '1') {
					return;
				}

				// The "Add" button says so (data-jump-to); "Edit" leads to the same form, but filled.
				document.querySelectorAll('.commerce2-partner-view a[data-jump-to="' + form.id + '"]').forEach((link) => {
					if (link.dataset.jumpBound) {
						return;
					}
					link.dataset.jumpBound = '1';
					link.addEventListener('click', (event) => {
						if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
							return;
						}
						event.preventDefault();
						form.classList.add('is-wanted');
						jumpTo(form);
					});
				});
			});
		},

		/**
		 * Links to a section of the same page (data-jump-to-section has its id). They carry the page's whole
		 * address, which may differ from the one it was opened with - and loading it again would lose what is
		 * shown once, like a new webhook's secret. An address that ends in a section's id opens its fold.
		 */
		initSectionLinksEach: function() {

			if (sectionLinksReady) {
				return;
			}
			sectionLinksReady = true;

			document.addEventListener('click', (event) => {
				const link = event.target.closest?.('a[data-jump-to-section]');
				if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
					return;
				}
				const id = link.dataset.jumpToSection;
				if (document.getElementById(id)) {
					event.preventDefault();
					// Goes by the page's address, not by the <base> tag, and "Back" leads to where one was
					window.location.hash = id;
					showSection(id);
				}
			});

			const wanted = window.location.hash.slice(1);
			const section = wanted ? document.getElementById(wanted) : null;
			if (section?.matches('.agent-access details, .agent-access section')) {
				showSection(wanted);
			}
		},

		/**
		 * Makes the areas' tab row (views/commerce2partner/tmpl/tabs.php) fit the space it has:
		 * every tab in the row when they fit; otherwise the ones that do not go into a "More" menu at
		 * the end (the current tab always stays in the row); on a phone, or with room for fewer than
		 * three tabs, one full-width button that names the current tab and opens the list of all.
		 * Runs again whenever the row's width changes. Idempotent per row.
		 */
		initTabsEach: function() {
			document.querySelectorAll('.commerce2-partner-view nav.c2p-area-tabs').forEach((nav) => {
				if (fittedTabs.has(nav)) {
					return;
				}
				fittedTabs.add(nav);
				fitTabs(nav);
			});
		}

	};

	return module;

});
