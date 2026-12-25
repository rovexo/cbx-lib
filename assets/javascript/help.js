/**
 * On-screen help: the per-screen help drawer in the admin shell and the full-page guide browser
 * (view adminhelp). Content comes from the Admin Guide that ships with the installation - see
 * ConfigboxHelpHelper and the adminhelp controller's panel/searchIndex tasks.
 * @module configbox/help
 */
define(['cbj', 'configbox/server', 'kenedo'], function(cbj, server, kenedo) {
	"use strict";

	const storageKey = 'cbAdminHelpDrawerOpen';

	/**
	 * @exports configbox/help
	 */
	const module = {

		/**
		 * Set up the help drawer in the admin shell. Runs once per full page load
		 * (declared by ConfigboxViewAdmin::getJsInitCallsOnce).
		 */
		initHelpDrawer: function() {

			const drawer = cbj('.cb-help-drawer');

			if (drawer.length === 0) {
				return;
			}

			// Restore the drawer state. It starts CLOSED when the user has no stored preference:
			// the panel is a fixed overlay, and auto-opening it on a wide screen put it straight
			// over the list toolbar - help the user did not ask for, hiding controls they did.
			const stored = module.getStoredState();
			const startOpen = (stored === 'yes');

			// Restored, it is simply there: sliding in on every page load moved it across the screen each time (and a
			// page measured meanwhile found it half outside the window). Only the admin's click slides it.
			if (startOpen && !drawer.hasClass('cb-help-drawer-off')) {
				drawer.addClass('cb-help-drawer-restoring');
				module.setDrawerOpen(drawer, true, false);
				// Reading a size applies the open state now, while the transition is off
				void drawer.find('.cb-help-drawer-body').prop('offsetWidth');
				drawer.removeClass('cb-help-drawer-restoring');
			}

			cbj(document).on('click', '.cb-help-drawer-toggle', function() {
				module.setDrawerOpen(drawer, true, true);
			});

			cbj(document).on('click', '.cb-help-drawer-close', function() {

				module.setDrawerOpen(drawer, false, true);

				// An article opened from an in-screen link was a detour - the next opening shows
				// the screen's own help again.
				if (module.drawerArticleScreen !== null) {
					module.drawerArticleScreen = null;
					drawer.attr('data-help-screen', '');
					module.refreshForCurrentScreen(drawer);
				}

			});

			// An in-screen help link (ConfigboxHelpHelper::getArticleLinkHtml) opens its article in
			// the drawer, beside the form, instead of navigating away from it. A modified click
			// keeps the browser's own behavior - the link's href opens the guide in a new tab.
			cbj(document).on('click', '.cb-help-article-link[data-help-article]', function(event) {

				if (event.shiftKey || event.metaKey || event.ctrlKey) {
					return;
				}

				event.preventDefault();
				module.showArticleInDrawer(drawer, cbj(this).attr('data-help-article'), cbj(this).attr('data-help-anchor'));

			});

			// A link to a section of the same article ("see Set it up above") scrolls the drawer to it.
			// Left to the browser it would put the #fragment into the address of the screen beside it.
			cbj(document).on('click', '.cb-help-drawer-content a[href^="#"]', function(event) {

				const heading = module.findSection(drawer.find('.cb-help-drawer-content'), this.getAttribute('href').substring(1));

				if (heading) {
					event.preventDefault();
					module.scrollToSection(heading);
				}

			});

			// On every AJAX screen change, swap the drawer content for the new screen's article
			cbj(document).on('cbViewInjected', function() {
				module.refreshForCurrentScreen(drawer);
			});

			module.initDocumentBindings();

		},

		/**
		 * @param {jQuery} drawer
		 * @param {boolean} open
		 * @param {boolean} remember - Persist the choice (user action) or not (programmatic)
		 */
		setDrawerOpen: function(drawer, open, remember) {

			drawer.toggleClass('cb-help-drawer-is-open', open);
			drawer.find('.cb-help-drawer-toggle').attr('aria-expanded', open ? 'true' : 'false');
			cbj('body').toggleClass('cb-help-drawer-open', open);

			if (remember) {
				try {
					localStorage.setItem(storageKey, open ? 'yes' : 'no');
				}
				catch (e) {
					// Storage may be unavailable (private mode) - the drawer just won't remember
				}
			}

		},

		/**
		 * @var {string|null} The view ID of the screen on which an in-screen link put an article
		 * into the drawer, in place of that screen's own help. NULL while the drawer shows screen help.
		 */
		drawerArticleScreen: null,

		/**
		 * Opens the drawer on one guide article, whatever screen is showing.
		 * @param {jQuery} drawer
		 * @param {string} articlePath - Path relative to docs/admin-guide
		 * @param {string} [anchor] - Id of the heading to open the article at
		 */
		showArticleInDrawer: function(drawer, articlePath, anchor) {

			// Remember which screen the article was opened on. Injecting content fires
			// cbViewInjected, and refreshForCurrentScreen would otherwise put the screen's own help
			// straight back; it leaves the article alone for as long as this screen is showing.
			module.drawerArticleScreen = cbj('.configbox-ajax-target .cb-content[data-view-id]').first().attr('data-view-id') || '';
			drawer.removeClass('cb-help-drawer-off');

			// Opened for this one read - the user's stored open/closed preference is not touched
			module.setDrawerOpen(drawer, true, false);

			const content = drawer.find('.cb-help-drawer-content');
			content.addClass('cb-help-loading');

			server.injectHtml(content, 'adminhelp', 'panel', { article: articlePath }, function() {
				content.removeClass('cb-help-loading');
				content.scrollTop(0);

				// A link to one section of the article opens it there. The id is looked up inside
				// the drawer only: the screen beside it may carry an element of the same id.
				const heading = anchor ? module.findSection(content, anchor) : null;

				if (heading) {
					module.scrollToSection(heading, true);
				}

			});

		},

		/**
		 * A heading of a rendered article, by its id (ConfigboxHelpHelper::slugify()), looked up inside
		 * the given container only.
		 * @param {jQuery} container
		 * @param {string} id - with or without the leading #; anything but a-z, 0-9 and - is dropped
		 * @returns {HTMLElement|null}
		 */
		findSection: function(container, id) {

			const clean = String(id || '').replace(/^#/, '').toLowerCase().replace(/[^a-z0-9-]/g, '');

			if (clean === '') {
				return null;
			}

			return container.find('[id="' + clean + '"]').get(0) || null;

		},

		/**
		 * Scrolls a section heading to the top of whatever scrolls it - the drawer's content, or the
		 * page. The heading's scroll-margin (help.css) keeps it clear of sticky bars.
		 * @param {HTMLElement} heading
		 * @param {boolean} [instant] - opening an article at a section: no smooth scrolling, no focus move
		 */
		scrollToSection: function(heading, instant) {

			const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			heading.scrollIntoView({ behavior: (instant || reduced) ? 'auto' : 'smooth', block: 'start' });

			// Opening an article at a section moves no focus (the link that opened it keeps it, and a
			// focused heading would draw a ring on page load). A link within the article does: keyboard
			// and screen reader users carry on reading from there.
			if (instant) {
				return;
			}
			if (!heading.hasAttribute('tabindex')) {
				heading.setAttribute('tabindex', '-1');
			}
			heading.focus({ preventScroll: true });

		},

		/**
		 * @returns {string|null} 'yes', 'no' or null when never stored/unavailable
		 */
		getStoredState: function() {
			try {
				return localStorage.getItem(storageKey);
			}
			catch (e) {
				return null;
			}
		},

		/**
		 * Aligns the drawer content with the screen currently shown in the shell's AJAX target.
		 * @param {jQuery} drawer
		 */
		refreshForCurrentScreen: function(drawer) {

			const injectedView = cbj('.configbox-ajax-target .cb-content[data-view-id]').first();

			if (injectedView.length === 0) {
				return;
			}

			const viewId = injectedView.attr('data-view-id');

			if (!viewId || viewId === drawer.attr('data-help-screen')) {
				return;
			}

			// An article opened from an in-screen link stays until the screen changes or the
			// drawer is closed (see showArticleInDrawer)
			if (viewId === module.drawerArticleScreen) {
				return;
			}

			drawer.attr('data-help-screen', viewId);
			module.drawerArticleScreen = null;

			// The Help area hides the CBX menu and takes the full width. The shell is not
			// re-rendered on AJAX navigation, so the class has to be kept in step here.
			cbj('.cb-content.view-admin').toggleClass('cb-admin-no-menu', viewId === 'adminhelp');

			// The help screen itself needs no drawer
			if (viewId === 'adminhelp') {
				drawer.addClass('cb-help-drawer-off');
				cbj('body').removeClass('cb-help-drawer-open');
				return;
			}

			drawer.removeClass('cb-help-drawer-off');
			if (drawer.hasClass('cb-help-drawer-is-open')) {
				cbj('body').addClass('cb-help-drawer-open');
			}

			const content = drawer.find('.cb-help-drawer-content');
			content.addClass('cb-help-loading');

			server.injectHtml(content, 'adminhelp', 'panel', { for_view: viewId }, function() {
				content.removeClass('cb-help-loading');
				content.scrollTop(0);
			});

		},

		/**
		 * Behavior of the full-page guide browser (view adminhelp): TOC toggles, search,
		 * the "On this page" rail, code-copy buttons. Runs on each injection of the view.
		 * @param {jQuery} view - The view's wrapper element
		 */
		initHelpArea: function(view) {

			view.find('.cb-help-toc-system-toggle').on('click', function() {
				const system = cbj(this).closest('.cb-help-toc-system');
				const isOpen = system.toggleClass('is-open').hasClass('is-open');
				cbj(this).attr('aria-expanded', isOpen ? 'true' : 'false');
			});

			module.initSearch(view);
			module.buildOnPageRail(view);
			module.addCodeCopyButtons(view);
			module.initDocumentBindings();

			// An address with a #section opens the article there - a link from another article, from a
			// screen, or typed. The browser's own jump does not happen for an article put in place by
			// an in-admin navigation (kenedo.loadSubview()), and on a full page load the shell's
			// scripts can still move the page after it.
			const heading = window.location.hash ? module.findSection(view.find('.cb-help-article'), window.location.hash) : null;

			if (heading) {
				window.requestAnimationFrame(() => module.scrollToSection(heading, true));
			}

			// Links to a section of this same article.
			view.find('.cb-help-article a[href^="#"]').on('click', function(event) {
				const target = module.findSection(view.find('.cb-help-article'), this.getAttribute('href'));
				if (target) {
					event.preventDefault();
					window.history.replaceState(window.history.state, '', '#' + target.id);
					module.scrollToSection(target);
				}
			});

		},

		/**
		 * @var {Object[]|null} Search index, fetched once per page load on first focus
		 */
		searchEntries: null,

		/**
		 * The guide search: fetches the index lazily, filters as you type, arrow keys move,
		 * Enter opens.
		 * @param {jQuery} view
		 */
		initSearch: function(view) {

			const input = view.find('.cb-help-search-input');
			const results = view.find('.cb-help-search-results');

			if (input.length === 0) {
				return;
			}

			input.on('focus', function() {
				if (module.searchEntries === null) {
					server.request('adminhelp', 'searchIndex', {}).then(function(response) {
						module.searchEntries = (response.data && response.data.articles) ? response.data.articles : [];
						// Typing starts before the index arrives more often than not - render what
						// was typed meanwhile, otherwise the box stays empty until the next keystroke
						module.renderSearchResults(input, results);
					});
				}
			});

			input.on('input', function() {
				module.renderSearchResults(input, results);
			});

			input.on('keydown', function(event) {

				const items = results.find('.cb-help-search-result');
				const active = results.find('.cb-help-search-result.is-active');

				if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
					event.preventDefault();
					if (items.length === 0) {
						return;
					}
					let index = items.index(active);
					index = (event.key === 'ArrowDown') ? Math.min(index + 1, items.length - 1) : Math.max(index - 1, 0);
					items.removeClass('is-active').eq(index).addClass('is-active');
				}
				else if (event.key === 'Enter') {
					const target = (active.length) ? active : items.first();
					if (target.length) {
						event.preventDefault();
						module.openSearchResult(input, results, target.attr('data-url'));
					}
				}
				else if (event.key === 'Escape') {
					results.prop('hidden', true);
				}

			});

			results.on('click', '.cb-help-search-result', function() {
				module.openSearchResult(input, results, cbj(this).attr('data-url'));
			});

			// Clicking elsewhere closes the results
			cbj(document).on('mousedown.cbHelpSearch', function(event) {
				if (cbj(event.target).closest('.cb-help-search').length === 0) {
					results.prop('hidden', true);
				}
			});

		},

		/**
		 * @param {jQuery} input
		 * @param {jQuery} results
		 * @param {string} url
		 */
		openSearchResult: function(input, results, url) {
			results.prop('hidden', true);
			input.val('');
			kenedo.loadSubview(url);
		},

		/**
		 * @param {jQuery} input
		 * @param {jQuery} results
		 */
		renderSearchResults: function(input, results) {

			const query = String(input.val() || '').trim().toLowerCase();

			if (query.length < 2 || module.searchEntries === null) {
				results.prop('hidden', true).empty();
				return;
			}

			const tokens = query.split(/\s+/);

			const scored = [];
			module.searchEntries.forEach(function(entry) {

				let score = 0;

				tokens.forEach(function(token) {
					const inTitle = entry.title.toLowerCase().includes(token);
					const inHeadings = entry.headings.some(function(h) { return h.toLowerCase().includes(token); });
					const inDescription = entry.description.toLowerCase().includes(token);
					const inSystem = entry.system.toLowerCase().includes(token);
					if (!inTitle && !inHeadings && !inDescription && !inSystem) {
						score = -1;
						return;
					}
					if (inTitle) { score += 5; }
					if (inHeadings) { score += 3; }
					if (inDescription) { score += 2; }
					if (inSystem) { score += 1; }
				});

				if (score > 0) {
					scored.push({ entry: entry, score: score });
				}

			});

			scored.sort(function(a, b) { return b.score - a.score; });

			results.empty();

			if (scored.length === 0) {
				results.append(cbj('<div class="cb-help-search-empty"></div>').text(results.data('text-empty') || 'No matching articles'));
				results.prop('hidden', false);
				return;
			}

			scored.slice(0, 8).forEach(function(hit) {
				const item = cbj('<button type="button" class="cb-help-search-result"></button>').attr('data-url', hit.entry.url);
				item.append(cbj('<span class="cb-help-search-result-system"></span>').text(hit.entry.system));
				item.append(cbj('<span class="cb-help-search-result-title"></span>').text(hit.entry.title));
				if (hit.entry.description) {
					item.append(cbj('<span class="cb-help-search-result-desc"></span>').text(hit.entry.description));
				}
				results.append(item);
			});

			results.prop('hidden', false);

		},

		/**
		 * @var {Function|null} The active scroll-spy handler, removed before a new article binds its own
		 */
		onPageScrollHandler: null,

		/**
		 * Builds the "On this page" rail from the article's section headings and highlights
		 * the section in view while scrolling.
		 * @param {jQuery} view
		 */
		buildOnPageRail: function(view) {

			if (module.onPageScrollHandler) {
				window.removeEventListener('scroll', module.onPageScrollHandler);
				module.onPageScrollHandler = null;
			}

			const rail = view.find('.cb-help-onpage');
			const headings = view.find('.cb-help-article h2[id]');

			if (rail.length === 0 || headings.length < 2) {
				return;
			}

			const list = rail.find('.cb-help-onpage-list').empty();

			headings.each(function() {
				const heading = cbj(this);
				const link = cbj('<a class="cb-help-onpage-link"></a>')
					.attr('href', '#' + heading.attr('id'))
					.text(heading.text());
				list.append(cbj('<li></li>').append(link));
			});

			rail.prop('hidden', false);

			list.find('.cb-help-onpage-link').on('click', function(event) {
				event.preventDefault();
				const target = document.getElementById(this.getAttribute('href').substring(1));
				if (target) {
					const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
					target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
				}
			});

			let ticking = false;
			module.onPageScrollHandler = function() {
				if (ticking) {
					return;
				}
				ticking = true;
				requestAnimationFrame(function() {
					ticking = false;
					let currentId = null;
					headings.each(function() {
						if (this.getBoundingClientRect().top <= 120) {
							currentId = this.id;
						}
					});
					list.find('.cb-help-onpage-link').removeClass('is-current');
					if (currentId) {
						list.find('.cb-help-onpage-link[href="#' + currentId + '"]').addClass('is-current');
					}
				});
			};

			window.addEventListener('scroll', module.onPageScrollHandler, { passive: true });
			module.onPageScrollHandler();

		},

		/**
		 * Adds a copy button to each code block in the view.
		 * @param {jQuery} view
		 */
		addCodeCopyButtons: function(view) {

			view.find('.cb-help-article .cb-help-code').each(function() {

				const block = cbj(this);

				if (block.find('.cb-help-code-copy').length > 0 || !navigator.clipboard) {
					return;
				}

				const button = cbj('<button type="button" class="cb-help-code-copy"></button>').text('Copy');

				button.on('click', function() {
					navigator.clipboard.writeText(block.find('code').text()).then(function() {
						button.text('Copied').addClass('is-done');
						setTimeout(function() {
							button.text('Copy').removeClass('is-done');
						}, 1600);
					});
				});

				block.append(button);

			});

		},

		/**
		 * @var {boolean} Guards the document-wide bindings (lightbox, "/" shortcut) against rebinding
		 */
		documentBindingsDone: false,

		/**
		 * Document-wide help behaviors: click a guide screenshot to view it enlarged, press "/"
		 * to jump to the guide search. Bound once per page load; used by the guide browser and
		 * the drawer alike.
		 */
		initDocumentBindings: function() {

			if (module.documentBindingsDone) {
				return;
			}
			module.documentBindingsDone = true;

			cbj(document).on('click', '.cb-help-img', function() {

				let overlay = cbj('.cb-help-lightbox');

				if (overlay.length === 0) {
					overlay = cbj('<div class="cb-help-lightbox" role="dialog" aria-label="Enlarged screenshot"><img class="cb-help-lightbox-img" alt=""></div>');
					overlay.appendTo('body');
					overlay.on('click', function() {
						overlay.removeClass('is-open');
					});
				}

				overlay.find('.cb-help-lightbox-img').attr('src', cbj(this).attr('src')).attr('alt', cbj(this).attr('alt') || '');
				overlay.addClass('is-open');

			});

			cbj(document).on('keydown', function(event) {

				if (event.key === 'Escape') {
					cbj('.cb-help-lightbox').removeClass('is-open');
					return;
				}

				if (event.key !== '/') {
					return;
				}

				const target = event.target;
				if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)) {
					return;
				}

				const input = cbj('.cb-help-search-input:visible').first();
				if (input.length) {
					event.preventDefault();
					input.trigger('focus');
				}

			});

		}

	};

	return module;

});
