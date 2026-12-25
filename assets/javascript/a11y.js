/* global define, document, window */

/**
 * @module configbox/a11y
 *
 * Two things every storefront page gets, whatever view it shows (main.js calls init() once per page; never in the
 * back office):
 *
 * 1. THE SKIP LINK. "Skip to main content" becomes the first stop of the page: a link at the start of <body>, hidden
 *    until it has the focus (WCAG 2.4.1). It leads to the page's own ConfigBox view - the one the server marked with
 *    data-cb-main (KenedoView::getViewAttributes(): the view the request names) - or, where none is marked (a view in
 *    a WordPress page, a Magento block), to the first ConfigBox view that is no side block. The view gets the focus
 *    (tabindex="-1"), so the next Tab goes on from there. The text comes from the server (appConfig skipLinkText,
 *    KText SKIP_TO_MAIN_CONTENT). A website that brings its own skip link keeps it: a page with an element
 *    [data-cb-no-skip-link], or a store's setting of `window.cbxSkipLink = false` before main.js, gets none from CBX.
 *    CBX also stands back by itself where the page has a skip link of the host's that reaches the content: a link
 *    matching one of HOST_SKIP_LINKS (WordPress block themes' #wp-skip-link, the common .skip-link and
 *    .skip-to-content, Bootstrap's .visually-hidden-focusable) whose #target is on the page and holds the main view
 *    (or is inside it). A store names more with `window.cbxSkipLink = { hostSelectors: ['#my-skip'] }` before
 *    main.js. A host link whose target is missing, or lies elsewhere, does not count - then CBX adds its own.
 *
 *    It also starts configbox/stickytop, so --cb-host-header-height is known on every storefront page: the skip link's
 *    target and the error summary (configbox/fielderrors) scroll to below a pinned website header.
 *
 * 2. FOCUS BACK AFTER A DIALOG. When a Bootstrap dialog closes and the focus would be lost (on <body>), it goes back to
 *    the control that had it when the dialog opened, if that is still on the page. Bootstrap does this only for a
 *    dialog opened by data-bs-toggle; CBX opens most of them by script (configbox/dialog, the quote dialog, the
 *    sign-in). Bootstrap's events are native and bubble, so one listener on the document hears them all.
 *
 * Hooks: .cb-skip-link (the link), .cb-skip-link-host (its .cb-content wrapper), [data-cb-skip-target] on the view it
 * leads to. Events on document: `cbx:skip-link-ready` (detail: { link, target }) once the link is in place, for a
 * store's script that wants to move or relabel it; `cbx:skip-link-host` (detail: { link, target }) when CBX left it to
 * the host's link instead.
 */
define(['configbox/server', 'configbox/stickytop'], function(server, stickytop) {

	'use strict';

	/** Views that sit beside the page's content: the mini cart, the currency switcher, the advisor and the like. */
	const SIDE_VIEWS = '[data-view-id^="block"], [data-view-id="chatadvisor"]';

	/** Host skip links CBX defers to, when they reach the content (hostSkipLinkReaches()). Extend with window.cbxSkipLink.hostSelectors. */
	const HOST_SKIP_LINKS = ['#wp-skip-link', 'a.skip-link', 'a.skiplink', 'a.skip-to-content', '.skip-to-content > a', 'a.visually-hidden-focusable[href^="#"]'];

	const module = {

		HOST_SKIP_LINKS,

		init: function() {
			// The host's pinned header, measured (--cb-host-header-height): what the skip link and the error summary
			// scroll to stops below it
			stickytop.init();
			module.initSkipLink();
			module.initDialogFocusReturn();
		},

		/**
		 * @returns {HTMLElement|null} The view the skip link leads to
		 */
		getMainView: function() {
			return document.querySelector('.cb-content.kenedo-view[data-cb-main]')
				?? Array.from(document.querySelectorAll('.cb-content.kenedo-view')).find((view) => !view.matches(SIDE_VIEWS) && !view.parentElement.closest('.kenedo-view'))
				?? null;
		},

		/**
		 * @param {HTMLElement} mainView
		 * @returns {HTMLAnchorElement|null} The host's skip link that leads to the content, if the page has one
		 */
		getHostSkipLink: function(mainView) {
			const extra = Array.isArray(window.cbxSkipLink?.hostSelectors) ? window.cbxSkipLink.hostSelectors : [];
			const selectors = HOST_SKIP_LINKS.concat(extra).join(', ');
			let links = [];
			try {
				links = Array.from(document.querySelectorAll(selectors));
			}
			catch (error) {
				// A store's selector that is not valid CSS: the built-in ones still count
				links = Array.from(document.querySelectorAll(HOST_SKIP_LINKS.join(', ')));
			}
			return links.find((link) => !link.classList.contains('cb-skip-link') && module.hostSkipLinkReaches(link, mainView)) ?? null;
		},

		/**
		 * @param {HTMLAnchorElement} link
		 * @param {HTMLElement} mainView
		 * @returns {boolean} Whether the link's #target is on the page and holds the main view, or lies inside it
		 */
		hostSkipLinkReaches: function(link, mainView) {
			const href = link.getAttribute('href') ?? '';
			if (!href.startsWith('#') || href.length < 2) {
				return false;
			}
			let id = href.slice(1);
			try {
				id = decodeURIComponent(id);
			}
			catch (error) {
				// keep it as written
			}
			const target = document.getElementById(id);
			return Boolean(target) && (target.contains(mainView) || mainView.contains(target));
		},

		initSkipLink: function() {

			const text = server.config?.skipLinkText ?? '';
			if (text === '' || window.cbxSkipLink === false || document.querySelector('[data-cb-no-skip-link], .cb-skip-link')) {
				return;
			}

			const target = module.getMainView();
			if (!target) {
				return;
			}

			// The website's own skip link leads there already: one is enough
			const hostLink = module.getHostSkipLink(target);
			if (hostLink) {
				document.dispatchEvent(new CustomEvent('cbx:skip-link-host', { bubbles: true, detail: { link: hostLink, target } }));
				return;
			}

			target.id = target.id || 'cb-main';
			target.setAttribute('tabindex', '-1');
			target.setAttribute('data-cb-skip-target', '');

			const host = document.createElement('div');
			host.className = 'cb-content cb-skip-link-host';
			// The store's light or dark choice, as the view has it
			Array.from(target.classList).filter((name) => name.startsWith('cb-scheme-')).forEach((name) => host.classList.add(name));

			const link = document.createElement('a');
			link.className = 'cb-skip-link';
			link.href = `#${target.id}`;
			link.textContent = text;
			link.addEventListener('click', function(event) {
				event.preventDefault();
				target.focus({ preventScroll: true });
				target.scrollIntoView({ block: 'start' });
			});

			host.appendChild(link);
			document.body.insertBefore(host, document.body.firstChild);

			document.dispatchEvent(new CustomEvent('cbx:skip-link-ready', { bubbles: true, detail: { link, target } }));
		},

		initDialogFocusReturn: function() {

			const openers = new WeakMap();

			document.addEventListener('show.bs.modal', function(event) {
				const active = document.activeElement;
				if (active && active !== document.body && !event.target.contains(active)) {
					openers.set(event.target, active);
				}
			});

			document.addEventListener('hidden.bs.modal', function(event) {
				const opener = openers.get(event.target);
				openers.delete(event.target);
				// Only where the focus is lost: a dialog's own script may have put it somewhere on purpose
				const lost = !document.activeElement || document.activeElement === document.body || event.target.contains(document.activeElement);
				if (lost && opener?.isConnected && opener.checkVisibility?.() !== false) {
					opener.focus({ preventScroll: true });
				}
			});
		}

	};

	return module;

});
