/**
 * @module configbox/admin
 */
define(['cbj', 'kenedo', 'configbox/server', 'configbox/disclosure', 'cbj.ui',], function(cbj, kenedo, server, disclosure) {

	"use strict";

	// noinspection JSUnusedGlobalSymbols
	/**
	 * @exports configbox/admin
	 */
	let admin = {

		initBackendOnce: function() {
			privateMethods.bindViewSetupHandlers();
			// Every .cb-disclosure toggle in the back office (assets/javascript/disclosure.js).
			disclosure.initOnce();
			privateMethods.bindMenuCurrentItem();
			privateMethods.followColorSchemeSwitch();
			kenedo.initAdminPageOnce();
		},

		initBackendEach: function(view) {

			privateMethods.initKenedoForm(view);
			privateMethods.initChosenDropdowns(view);
			privateMethods.initSortables(view);

			kenedo.initAdminPageEach(view);
		}

	};

	let privateMethods = {

		/**
		 * The filters a Filters button folds: the collapsible filter blocks after its toolbar - the properties'
		 * filters and a list's own panel (KenedoView::$listFiltersHtml) go together.
		 * @param {Element} button
		 * @returns {jQuery}
		 */
		getToggledFilters: function(button) {
			return cbj(button).closest('.cb-toolbar').nextAll('.cb-filters--collapsible');
		},

		/**
		 * One storage key per list: its list instance key (each embedded list has its own), else the view.
		 * @param {jQuery} filters
		 * @returns {string}
		 */
		getFiltersStorageKey: function(filters) {
			const list = filters.first().closest('.cb-list');
			const instanceKey = list.find('.cb-list-data-list_instance_key').first().data('value');
			if (instanceKey) {
				return 'cb-filters-shown:' + instanceKey;
			}
			const view = filters.first().closest('.kenedo-view');
			const viewName = ((view.attr('class') || '').match(/view-([a-z0-9_]+)/) || [])[1] || 'list';
			return 'cb-filters-shown:' + viewName;
		},

		storeFiltersShown: function(filters, shown) {
			try {
				if (shown) {
					window.localStorage.setItem(privateMethods.getFiltersStorageKey(filters), '1');
				}
				else {
					window.localStorage.removeItem(privateMethods.getFiltersStorageKey(filters));
				}
			}
			catch (e) {
				// Storage unavailable (private mode): the choice lasts until the next reload.
			}
		},

		/** Opens the filters of every list whose user left them open, and syncs the buttons. */
		applyStoredFilterStates: function() {
			cbj('.cb-filters--collapsible').each(function() {
				const filters = cbj(this);
				let shown = false;
				try {
					shown = window.localStorage.getItem(privateMethods.getFiltersStorageKey(filters)) === '1';
				}
				catch (e) {
					shown = false;
				}
				if (shown) {
					filters.addClass('cb-filters--shown');
				}
				filters.prevAll('.cb-toolbar').first().find('.trigger-toggle-list-filters')
					.attr('aria-expanded', filters.is(':visible') ? 'true' : 'false');
			});
		},

		/**
		 * Controllers that have no menu item of their own, mapped to the item that leads to them: the
		 * product tree's edit screens all sit under Products.
		 */
		menuItemAliases: {
			adminproducts: 'adminproducttree',
			adminpages: 'adminproducttree',
			adminquestions: 'adminproducttree',
			adminanswers: 'adminproducttree',
		},

		/**
		 * The controller of the screen on show, from the URL. Joomla and WordPress carry it as a query
		 * parameter, Magento 2 as a /controller/<name>/ path segment.
		 * @returns {string}
		 */
		getCurrentController: function() {
			const fromQuery = new URLSearchParams(window.location.search).get('controller');
			if (fromQuery) {
				return fromQuery;
			}
			const fromPath = window.location.pathname.match(/\/controller\/([a-z0-9_]+)/i);
			return fromPath ? fromPath[1] : '';
		},

		/**
		 * Marks the main menu item of the screen on show (.cb-menu-item--current), and the groups that
		 * hold it (.cb-menu-item--has-current). A group holding the current item is opened when
		 * openGroups is set - on page load, so the item is visible, but not on later navigation, where
		 * the user's own open/closed choice stands.
		 * @param {boolean} openGroups
		 */
		markCurrentMenuItem: function(openGroups) {
			const menu = cbj('.view-adminmainmenu');
			if (!menu.length) {
				return;
			}

			const controller = privateMethods.getCurrentController();
			const itemName = privateMethods.menuItemAliases[controller] ?? controller;

			menu.find('.cb-menu-item--current').removeClass('cb-menu-item--current');
			menu.find('.cb-menu-item--has-current').removeClass('cb-menu-item--has-current');

			// A controller can appear twice (Countries is a group and its own first item) - the
			// innermost item is the one meant.
			const item = itemName ? menu.find('.cb-menu-item.item-' + itemName).last() : cbj();
			if (!item.length) {
				return;
			}

			// A group can be the target itself (Products holds the product tree, not links): it is then
			// the group that holds the current screen, and opens like any other.
			const isGroup = item.children('.trigger-toggle-sub-items').length > 0;
			item.addClass(isGroup ? 'cb-menu-item--has-current' : 'cb-menu-item--current');
			const groups = item.parents('.cb-menu-item').add(isGroup ? item : cbj());
			groups.addClass('cb-menu-item--has-current');

			if (openGroups) {
				groups.children('.trigger-toggle-sub-items').addClass('opened').children('.cb-menu-toggle').attr('aria-expanded', 'true');
				groups.children('.cb-menu-subitems').addClass('opened');
			}
		},

		bindMenuCurrentItem: function() {
			privateMethods.markCurrentMenuItem(true);

			// Immediately on click, for feedback during the fade-out of the old view...
			// A menu or product-tree link loads its view in place (ajax-target-link): bring the page
			// back to the top smoothly, where the new view starts.
			cbj(document).on('click', '.view-adminmainmenu a.ajax-target-link', function(event) {
				if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
					return;
				}
				window.scrollTo({top: 0, behavior: 'smooth'});
			});

			cbj(document).on('click', '.view-adminmainmenu .cb-menu-link', function() {
				const menu = cbj(this).closest('.view-adminmainmenu');
				menu.find('.cb-menu-item--current').removeClass('cb-menu-item--current');
				menu.find('.cb-menu-item--has-current').removeClass('cb-menu-item--has-current');
				const item = cbj(this).closest('.cb-menu-item');
				item.addClass('cb-menu-item--current');
				item.parents('.cb-menu-item').addClass('cb-menu-item--has-current');
			});

			// ...and from the URL once a view is in - which also covers links from inside a view
			// and the back/forward buttons (they reload through kenedo.loadSubview too).
			cbj(document).on('cbViewInjected', function() {
				privateMethods.markCurrentMenuItem(false);
			});
		},

		initKenedoForm: function(view) {

			cbj(view).find('.cb-form').each(function() {
				let record = cbj(this).closest('.cb-form').data('record');
				kenedo.setPropertyVisibility(null, record, cbj(this));
				cbj(this).on('kenedoFormDataChanged', kenedo.setPropertyVisibility);
			});

		},

		initSortables: function(view) {

			cbj(view).find('.cb-list--sortable tbody').sortable({

				handle 		: '.cb-sort-handle',
				items		: 'tr',
				axis		: 'y',
				scroll		: false,

				helper: function(e, ui) {
					ui.children().each(function() {
						cbj(this).width(cbj(this).width());
					});
					return ui;
				},

				start: function() {

					let list = cbj(this).closest('.cb-list');
					let paginationLimit = parseInt(kenedo.getListParameter(list, 'limit'));

					// Positions are renumbered from the rows on screen, so all records have to be there:
					// either the page size is 'All', or the list fits on one page - which it shows by
					// rendering no page links (its 'limit' stays the real page size, see
					// KenedoView::prepareTemplateVarsList).
					let allRecordsShown = (paginationLimit === 0 || list.find('.cb-pagination-pages').length === 0);

					if (allRecordsShown === false) {
						let feedback = cbj(this).find('.cb-sort-handle:first').data('unset-pagination-text');
						if (feedback) {
							alert(feedback);
						}
						else {
							alert('Please set items per page to all first');
						}

					}
				},

				update: function() {

					let list = cbj(this).closest('.cb-list');
					let direction = kenedo.getListParameter(list, 'listing_order_dir');

					// This will contain record ids and position numbers and gets sent as JSON to the server
					let sortingData = {};

					// This will be used to set position numbers (gets in- or decremented)
					let positionNumber;
					if (direction.toLowerCase() === 'asc') {
						positionNumber = 10;
					}
					else {
						positionNumber = list.find('.cb-list-row').length * 10;
					}

					list.find('.cb-list-row').each(function() {

						let recordId = cbj(this).data('item-id');

						sortingData[recordId] = positionNumber;

						if (direction.toLowerCase() === 'asc') {
							positionNumber = positionNumber + 10;
						}
						else {
							positionNumber = positionNumber - 10;
						}

					});

					let controller = kenedo.getListParameter(list, 'controller');
					let updates = JSON.stringify(sortingData);

					// Storing position will be delayed with timeouts so that frantic sorters can't flood the server
					if (privateMethods.sortingTimeout) {
						window.clearTimeout(privateMethods.sortingTimeout);
					}

					privateMethods.sortingTimeout = window.setTimeout(
						function() {
							server.makeRequest(controller, 'storeOrdering', {updates: updates});
						},
						500
					);

				}

			});

		},

		sortingTimeout: null,

		// Tom Select for list filters, the join property and generic opt-in selects (.make-me-chosen / .chosen-dropdown).
		// The dropdown PROPERTY type inits its own selects via the configbox/properties/dropdown module. (Swapped from
		// Chosen in Slice 5; the .chosen-dropdown / .make-me-chosen opt-in hooks are kept for backward compatibility.)
		initChosenDropdowns: function(wrapper) {

			let selects = cbj(wrapper).find('select.cb-list-filter, select.join-select, select.make-me-chosen, select.chosen-dropdown, select[data-picker-search-url]');

			if (selects.length === 0) {
				return;
			}

			cbrequire(['configbox/tomselect'], function(tomselect) {

				selects.each(function() {
					tomselect.enhance(this);
				});

			});

		},

		bindViewSetupHandlers: function() {

			// The CB3-era 'view-adminelement' and 'view-adminoptionassignment' registrations
			// (visualisation group hiding) died with the element->question rename — no view has
			// carried those names since — and are gone for good with the registry.

			// Tree toggles for the main menu. Document-delegated, so it needs no view present
			// and must be bound exactly ONCE — the old subview-ready registration re-bound it
			// on every mainmenu injection, stacking handlers.
			// A list's Rule column shows an icon per rule; the toggle in its header swaps the icons for
			// the full rule texts and back (KenedoPropertyRule, .cb-list--rules-shown in admin.css).
			// List filters behind the toolbar's Filters button (KenedoViewHelper::addFilterToggle). Folded by
			// default; the choice is kept per list in localStorage, so it survives reloads and navigation, and
			// kenedo.js carries the open class over a list refresh so nothing flickers. Filters in use always
			// show (.cb-filters--active); hiding them drops that mark for this render.
			cbj(document).on('click', '.trigger-toggle-list-filters', function() {
				const filters = privateMethods.getToggledFilters(this);
				if (!filters.length) {
					return;
				}
				const shown = filters.is(':visible');
				filters.toggleClass('cb-filters--shown', !shown);
				if (shown) {
					filters.removeClass('cb-filters--active');
				}
				privateMethods.storeFiltersShown(filters, !shown);
				cbj(this).attr('aria-expanded', shown ? 'false' : 'true');
			});

			// A folding card (details.cb-fold) names its state on its header as well - one opened before this
			// ran included. `toggle` does not bubble, hence the capture.
			const syncFoldState = (fold) => {
				fold.querySelector(':scope > .cb-fold-summary')?.setAttribute('aria-expanded', fold.open ? 'true' : 'false');
			};
			document.querySelectorAll('details.cb-fold').forEach(syncFoldState);
			document.addEventListener('toggle', (event) => {
				if (event.target.matches?.('details.cb-fold')) {
					syncFoldState(event.target);
				}
			}, true);

			privateMethods.applyStoredFilterStates();
			cbj(document).on('cbViewInjected', function() {
				privateMethods.applyStoredFilterStates();
			});

			cbj(document).on('click', '.trigger-toggle-list-rules', function(event) {
				event.preventDefault();
				event.stopPropagation();
				const table = cbj(this).closest('.cb-list-table');
				const shown = !table.hasClass('cb-list--rules-shown');
				table.toggleClass('cb-list--rules-shown', shown);
				const title = shown ? this.dataset.titleHide : this.dataset.titleShow;
				this.setAttribute('title', title);
				this.setAttribute('aria-label', title);
				this.setAttribute('aria-pressed', shown ? 'true' : 'false');
				cbj(this).children('.fa').toggleClass('fa-eye', !shown).toggleClass('fa-eye-slash', shown);
			});

			// An intra-list outside any group has a group's heading: its label opens and closes the
			// list (admin.css .cb-field--collapsed). A click on the label's help icon stays the help's.
			cbj(document).on('click', '.cb-fields > .property-type-childentries > .property-label', function(event) {
				if (cbj(event.target).closest('.kenedo-popup, a, button').length) {
					return;
				}
				const field = cbj(this).closest('.cb-field');
				const collapsed = !field.hasClass('cb-field--collapsed');
				field.toggleClass('cb-field--collapsed', collapsed);
				this.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
			});

			// A stored payment provider secret is never sent to the page: Replace brings up an empty
			// input for a new one (disabled until then, so an untouched form keeps the stored value).
			cbj(document).on('click', '.cb-secret-field .trigger-replace-secret', function() {
				const field = cbj(this).closest('.cb-secret-field');
				field.find('.cb-secret-stored').addClass('d-none');
				const input = field.find('.cb-secret-input');
				input.prop('disabled', false).removeClass('d-none');
				input.trigger('focus');
			});

			// Remove: the stored secret is cleared on save (fields that are not required).
			cbj(document).on('click', '.cb-secret-field .trigger-remove-secret', function() {
				const field = cbj(this).closest('.cb-secret-field');
				field.find('.cb-secret-clear').prop('disabled', false).val('1');
				field.find('.cb-secret-stored').addClass('d-none');
				field.find('.cb-secret-removed').removeClass('d-none');
			});

			// Check key (secret fields with `keyCheck`): asks the service whether the key works - the one
			// typed in when the field is open and filled, the stored one otherwise. The key never comes
			// back; the answer is a sentence, shown under the button.
			cbj(document).on('click', '.cb-secret-check .trigger-check-secret', async function() {

				const btn = cbj(this);

				if (btn.hasClass('cb-busy')) {
					return;
				}

				const wrapper = btn.closest('.property-body');
				const input = wrapper.find('.cb-secret-input');
				const result = btn.siblings('.cb-secret-check-result');
				const typed = (input.length && !input.prop('disabled')) ? String(input.val() ?? '').trim() : '';
				const data = Object.assign({}, btn.data('params') ?? {});

				if (typed !== '') {
					data.key = typed;
				}

				btn.addClass('cb-busy').prop('disabled', true);
				result.removeClass('text-success text-danger').text('');

				try {
					const response = await server.request(btn.data('controller'), btn.data('task'), data);
					const answer = response.data ?? {};
					const ok = response.ok && answer.ok === true;
					const message = answer.message ?? (response.errors[0] ?? '');
					result.addClass(ok ? 'text-success' : 'text-danger')
						.html('<span class="fa ' + (ok ? 'fa-check-circle' : 'fa-exclamation-triangle') + ' me-1" aria-hidden="true"></span>')
						.append(document.createTextNode(message));
				}
				catch (error) {
					result.addClass('text-danger').text(error.message);
				}
				finally {
					btn.removeClass('cb-busy').prop('disabled', false);
				}

			});

			// Check the VAT ID again (ConfigboxViewAdminvatidcheck): asks VIES through adminvatidcheck/recheck and puts the
			// answer's panel in place of this one. Fires `cbVatIdRechecked` on the new panel (detail: status, message).
			cbj(document).on('click', '.cb-vat-id-check .trigger-vat-id-recheck', async function() {

				const btn = cbj(this);

				if (btn.hasClass('cb-busy')) {
					return;
				}

				const panel = btn.closest('.cb-vat-id-check');
				const result = panel.find('.cb-vat-id-recheck-result');

				btn.addClass('cb-busy').prop('disabled', true).attr('aria-busy', 'true');
				result.removeClass('text-success text-danger text-warning-emphasis').text('');

				try {
					const response = await server.request('adminvatidcheck', 'recheck', Object.assign({}, btn.data('params') ?? {}));
					const answer = response.data ?? {};
					if (response.ok && typeof answer.html === 'string' && answer.html !== '') {
						const fresh = cbj(answer.html);
						panel.replaceWith(fresh);
						const tone = { valid: 'text-success', invalid: 'text-danger', bad_input: 'text-danger' }[answer.status] ?? 'text-warning-emphasis';
						fresh.find('.cb-vat-id-recheck-result').addClass(tone).text(answer.message ?? '');
						fresh[0]?.dispatchEvent(new CustomEvent('cbVatIdRechecked', { bubbles: true, detail: { status: answer.status ?? '', message: answer.message ?? '' } }));
						return;
					}
					result.addClass('text-danger').text(answer.message ?? (response.errors[0] ?? ''));
				}
				catch (error) {
					result.addClass('text-danger').text(error.message);
				}
				btn.removeClass('cb-busy').prop('disabled', false).removeAttr('aria-busy');

			});

			// A single row's eye: that row's rule text, and back.
			cbj(document).on('click', '.trigger-toggle-list-rule', function(event) {
				event.preventDefault();
				event.stopPropagation();
				const cell = cbj(this).closest('.cb-list-rule');
				const shown = !cell.hasClass('cb-list-rule--shown');
				cell.toggleClass('cb-list-rule--shown', shown);
				this.setAttribute('aria-expanded', shown ? 'true' : 'false');
				cbj(this).children('.fa').toggleClass('fa-eye', !shown).toggleClass('fa-eye-slash', shown);
			});

			cbj(document).on('click', '.view-adminmainmenu .trigger-toggle-sub-items', function() {
				const opened = cbj(this).toggleClass('opened').hasClass('opened');
				cbj(this).children('.cb-menu-toggle').attr('aria-expanded', opened ? 'true' : 'false');
				cbj(this).closest('.cb-menu-item').children('.cb-menu-subitems').toggleClass('opened', opened);
			});

			// A provider's or adapter's or row kind's verdict ("X is set up.") is about the SAVED
			// settings. Editing one of its fields retires the verdict until the next save, so the
			// form never shows a green tick next to a value that would fail it.
			cbj(document).on('input change', '.cb-form [name^="ssetting_"], .cb-form [name^="ksetting_"], .cb-form [name^="psetting_"], .cb-form [name^="csetting_"], .cb-form [name^="vsetting_"]', function() {
				const name = this.getAttribute('name') || '';
				cbj(this).closest('.cb-form').find('.cbx-provider-status[data-settings-prefix]').each(function() {
					const status = cbj(this);
					if (name.indexOf(status.data('settings-prefix')) === 0 && !status.hasClass('cbx-provider-status-stale')) {
						status.addClass('cbx-provider-status-stale').html('<div class="alert alert-secondary cbx-provider-stale">' + cbj('<div>').text(status.data('stale-text')).html() + '</div>');
					}
				});
			});

			// The template editor's CodeMirror, set up whenever that view arrives — initial
			// page load or injection; cbx:view-ready fires for both.
			document.addEventListener('cbx:view-ready', function(event) {

				if (!event.detail || event.detail.view !== 'admintemplate') {
					return;
				}

				// We load the stylesheet ahead of time because init goes bad if the file isn't loaded yet.
				cbrequire(['configbox/server'], function(server) {
					let url = server.config.urlSystemAssets + '/kenedo/external/codemirror-5.30.0/lib/codemirror.css?version=' + server.config.cacheVar;
					kenedo.addStylesheet(url);
				});

				cbrequire(['codemirror', 'codemirror/mode/htmlmixed/htmlmixed', 'codemirror/mode/php/php', 'codemirror/mode/javascript/javascript'], function(CodeMirror) {

					// Create the CodeMirror editor with content of template-code
					let codeMirrorEditor = CodeMirror.fromTextArea(document.getElementById("template-code"), {
						lineNumbers: true,
						matchBrackets: true,
						mode: "php",
						indentUnit: 4,
						indentWithTabs: true,
						viewportMargin: Infinity
					});

					// Make CodeMirror copy over the contents to the right form field on change
					codeMirrorEditor.on('change', function(cm){
						cbj('#template-code').val(cm.getValue());
					});



				});

			});

		},

		/**
		 * Keeps the admin in the host's colour scheme when the host switches it WITHOUT a reload - which
		 * is what Atum's light/dark switch in the Joomla user menu does: it flips <html data-bs-theme> in
		 * place and rewrites the userColorScheme cookie.
		 *
		 * KenedoView stamps the scheme it resolved server-side onto every view wrapper, kenedo.js carries
		 * it onto the popups it moves to <body>, and those stamps are what the admin CSS and the
		 * namespaced Bootstrap follow. So after such a switch the page stayed split until the next load:
		 * dark ConfigBox panels inside light Atum chrome, or the reverse. This moves the stamps along.
		 *
		 * It watches the attribute rather than Atum's joomla:color-scheme-change event, so any host that
		 * flips data-bs-theme on <html> is followed. Only wrappers that carry a stamp are rewritten: an
		 * unstamped one is 'auto' and follows <html> through admin-theme.css already. A view injected
		 * after the switch is stamped right by the server, from the rewritten cookie. What CSS cannot
		 * restyle - TinyMCE's skin - hears about it through cbx:color-scheme-change.
		 */
		followColorSchemeSwitch: function() {

			const root = document.documentElement;

			const observer = new MutationObserver(function() {

				const scheme = root.getAttribute('data-bs-theme');

				if (scheme !== 'light' && scheme !== 'dark') {
					return;
				}

				document.querySelectorAll('.cb-content[data-bs-theme], .kenedo-popup[data-bs-theme]').forEach(function(wrapper) {
					if (wrapper.getAttribute('data-bs-theme') !== scheme) {
						wrapper.setAttribute('data-bs-theme', scheme);
					}
				});

				document.dispatchEvent(new CustomEvent('cbx:color-scheme-change', {detail: {scheme: scheme}}));

			});

			observer.observe(root, {attributes: true, attributeFilter: ['data-bs-theme']});

		},

	};

	return admin;

});