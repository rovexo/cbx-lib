/**
 * @module kenedo
 */
define(['cbj', 'configbox/server', 'bootstrap', 'configbox/dialogHost'], function(cbj, server, bootstrap, dialogHost) {

	"use strict";

	/**
	 * @exports kenedo
	 */
	let kenedo = {

		/**
		 * Kept as a no-op so callers (admin.js, injected views) need no change.
		 *
		 * It used to walk every freshly injected list and form, bind a click handler to each task button,
		 * attach two custom event listeners, mark the element `default-handlers-attached` and fire a
		 * `cbDefaultHandlersAttached` event so other modules knew when they could bind too. All of that
		 * existed to solve one problem - handlers for markup that does not exist yet - which delegated
		 * listeners on `document` solve outright. Those live in initAdminPageOnce() now, so an injected
		 * view is wired the moment it lands, with nothing to attach and nothing to announce.
		 *
		 * @param {jQuery} view
		 */
		initAdminPageEach: function(view) {
		},

		initAdminPageOnce: function() {

			// Event handlers for common Kenedo form and listing tasks
			cbj(document).on('click',  '.cb-list .trigger-order-list', kenedo.onChangeListOrder);
			cbj(document).on('click',  '.cb-list .trigger-change-page', kenedo.onChangeListPage);
			cbj(document).on('change', '.cb-list .cb-pagination-limit-select', kenedo.onChangeListLimit);
			// A filter refreshes the list through exactly ONE event, and which one depends on whether it
			// sits next to a Filter button. One without (the dropdowns, a box on its own) applies on
			// change. One with a button (the search boxes, the orders list's date boxes) is applied by
			// the user saying so: the button, Enter, or the search box's own clear control. Those must
			// stay off 'change' - a text input fires it when it loses focus, which is what pressing the
			// mouse on the Filter button does to it, and what Enter does as well: with 'change' bound
			// next to the button, one press on Filter sent the list request twice.
			// [name] because only the real controls are filters: Tom Select copies the select's classes
			// onto the wrapper it renders, and a change bubbling out of the search box inside that
			// wrapper would otherwise refresh the list as well.
			cbj(document).on('change',  '.cb-list .cb-list-filter[name]', kenedo.onChangeListFilters);
			cbj(document).on('click',   '.cb-list .cb-list-filter-btn', kenedo.onSubmitListFilters);
			cbj(document).on('keydown', '.cb-list input.cb-list-filter', kenedo.onSubmitListFilters);
			// 'search' is what a type=search box fires for its clear control where it has one (Chromium,
			// WebKit). It fires for Enter too, but not once the keydown above has been default-prevented.
			cbj(document).on('search',  '.cb-list input.cb-list-filter', kenedo.onSubmitListFilters);
			cbj(document).on('click',   '.cb-list .trigger-reset-list-filters', kenedo.onResetListFilters);
			cbj(document).on('click',  '.cb-list .trigger-toggle-record-activation', kenedo.onToggleRecordActivation);
			// Delegated, so a list or form injected later is live immediately.
			cbj(document).on('click',  '.cb-list .trigger-kenedo-list-task', kenedo.onListTaskButtonClicked);
			cbj(document).on('click',  '.cb-form .trigger-kenedo-form-task', kenedo.onFormTaskButtonClicked);
			cbj(document).on('click', '.cb-list .cb-check-all', kenedo.toggleCheckboxes);
			cbj(document).on('click', '.cb-list .cb-list-link', kenedo.openListingLink);

			// Tom Select renders its own control and never re-reads the native select, so a change made
			// in CODE (the visibility pass filling a default, a test's selectOption) updates the value
			// that posts while the widget keeps DISPLAYING the old choice. Syncing on the change event
			// covers every such site; user picks arrive already in sync and skip the call.
			cbj(document).on('change', 'select', function() {
				if (this.tomselect && this.tomselect.getValue() !== this.value) {
					this.tomselect.sync();
				}
			});

			// One readiness marker for the whole admin, set once the delegated handlers above exist.
			// The per-element `default-handlers-attached` class did this job before; it is gone, but the
			// signal is still needed - the buttons render long before the AMD modules finish loading, so
			// anything driving the UI (a test, a script) has to know when a click will actually be heard.
			cbj('body').addClass('cb-admin-ready');

			// #property-name-<name> deep links (the AI settings links use them, and they may live in
			// bookmarks) used to hit the property wrapper's ID. The wrappers carry classes instead
			// now, and the browser cannot scroll to a class — so honour the fragment here.
			if (window.location.hash.indexOf('#property-name-') === 0) {
				const fragmentTarget = cbj('.' + window.location.hash.substring(1).replace(/[^\w-]/g, '')).first();
				if (fragmentTarget.length) {
					fragmentTarget.get(0).scrollIntoView();
				}
			}

			window.addEventListener('popstate', function(event) {

				if (typeof(event.state) != 'undefined' && event.state !== null && event.state.isSubview === true) {
					kenedo.loadSubview(event.state.url, event.state.targetSelector, event.state.callbackFunction, true);
					event.preventDefault();
				}

			});

			// Prevent Bootstrap dialog from blocking focusin
			cbj(document).on('focusin', function(e) {
				if (cbj(e.target).closest(".tox-tinymce, .tox-tinymce-aux, .moxman-window, .tam-assetmanager-root").length) {
					e.stopImmediatePropagation();
				}
			});

			// ajax-target-links do a pushState and load via loadSubview
			cbj(document).on('click', '.ajax-target-link', function(event) {

				event.preventDefault();

				// If the user held shift or the Win/Cmd button, let the browser open a new tab/window
				if (event.shiftKey === true && event.metaKey === true) {
					return;
				}

				kenedo.loadSubview(cbj(this).attr('href'));

			});

			// Handler for opening modals on clicks on .trigger-open-modal
			cbj(document).on('click', '.trigger-open-modal', kenedo.onOpenColorBoxModal);

			// New tab links
			cbj(document).on('click','.kenedo-new-tab', function(event) {
				window.open(this.href);
				event.preventDefault();
			});

			// Trigger event when form content changes
			cbj(document).on('change','.cb-field :input', function(){

				let form = cbj(this).closest('.cb-form');
				// The property name comes off the wrapper's CLASS (property-name-<name>) — the
				// wrappers carry no ids any more. property-type-* cannot match: the regex demands
				// a word start before 'property-name-'.
				let fieldClasses = cbj(this).closest('.cb-field').attr('class') || '';
				let propNameMatch = fieldClasses.match(/(?:^|\s)property-name-(\S+)/);
				let propName = propNameMatch ? propNameMatch[1] : '';
				let value = cbj(this).val();
				let record = form.data('record');

				// A property rendered outside a Kenedo form (the setup assistant's fields) has no record
				// to keep in step - reading it threw on every change there.
				if (!record) {
					return;
				}

				if (typeof(record[propName]) != 'undefined') {
					record[propName] = value;
				}

				/**
				 * @event kenedoFormDataChanged
				 */
				cbj(this).closest('.cb-form').trigger('kenedoFormDataChanged', [record, form]);

			});

			// A link that names a field (&focus=<property name>) points at it - the back-office assistant's
			// links and show_screen use it. On a full page load and after every subview alike.
			cbj(function() {
				kenedo.showRequestedField();
			});
			cbj(document).on('cbViewInjected', function() {
				kenedo.showRequestedField();
			});

			// Toggle form field groups display
			cbj(document).on('click','.cb-field-group--toggles>.cb-field-group-legend', function() {

				if (cbj(this).closest('.cb-field-group').hasClass('cb-field-group--open')) {
					cbj(this).closest('.cb-field-group').removeClass('cb-field-group--open').addClass('cb-field-group--closed');
					cbj(this).closest('.cb-field-group').find('.cb-field-group-state').val('closed');
					cbj(this).children('.cb-field-group-toggle').attr('aria-expanded', 'false');
				}
				else {
					cbj(this).closest('.cb-field-group').removeClass('cb-field-group--closed').addClass('cb-field-group--open');
					cbj(this).closest('.cb-field-group').find('.cb-field-group-state').val('opened');
					cbj(this).children('.cb-field-group-toggle').attr('aria-expanded', 'true');
				}

			});

			/* EVENT HANDLERS FOR KENEDO POPUPS - START */

			// Open the popup when the trigger was entered
			cbj(document).on('mouseenter', '.kenedo-popup-trigger', KenedoPopup.cancelClosing);
			cbj(document).on('mouseenter', '.kenedo-popup-trigger', KenedoPopup.scheduleOpening);

			// Close when trigger was left
			cbj(document).on('mouseleave', '.kenedo-popup-trigger', KenedoPopup.scheduleClosing);
			cbj(document).on('mouseleave', '.kenedo-popup-trigger', KenedoPopup.cancelOpening);

			// Close when popup was left
			cbj(document).on('mouseleave', '.kenedo-popup', KenedoPopup.scheduleClosing);

			// Cancel closing when popup is entered (so also when re-entered)
			cbj(document).on('mouseenter', '.kenedo-popup', KenedoPopup.cancelClosing);

			/*
			 * The same four rules again for keyboard focus, so a popup is not mouse-only. focusin and
			 * focusout are used rather than focus/blur because only those bubble, which is what
			 * delegated handlers need.
			 *
			 * Moving focus from the trigger INTO the popup fires focusout on the trigger before
			 * focusin on the popup. That order is safe: focusout only *schedules* the close, and the
			 * popup's focusin cancels it - exactly how the mouse handlers above already behave when
			 * the pointer travels from the trigger to the popup.
			 */
			cbj(document).on('focusin', '.kenedo-popup-trigger', KenedoPopup.cancelClosing);
			cbj(document).on('focusin', '.kenedo-popup-trigger', KenedoPopup.scheduleOpening);

			cbj(document).on('focusout', '.kenedo-popup-trigger', KenedoPopup.scheduleClosing);
			cbj(document).on('focusout', '.kenedo-popup-trigger', KenedoPopup.cancelOpening);

			cbj(document).on('focusout', '.kenedo-popup', KenedoPopup.scheduleClosing);
			cbj(document).on('focusin', '.kenedo-popup', KenedoPopup.cancelClosing);

			/*
			 * A popup that holds controls rather than help text (class kenedo-popup-pinnable - the
			 * calculation matrix's axis picker) is PINNED by the first press or focus inside it. The
			 * rules above are made for reading: they close a popup the moment the pointer or the focus
			 * is somewhere else, and using a control puts both somewhere else all the time - a native
			 * select's option list is not part of the page (mouseleave), and a press on anything that
			 * cannot take focus drops the focus the trigger had (focusout). Pinned, a popup closes on a
			 * press outside it, on Escape, or when the focus moves on to another element.
			 */
			cbj(document).on('mousedown focusin', '.kenedo-popup-pinnable', KenedoPopup.pin);
			cbj(document).on('mousedown', KenedoPopup.closePinnedOnOutsidePress);
			cbj(document).on('keydown', KenedoPopup.closePinnedOnEscape);

			// Prevent clicks on trigger making selections (or whatever the click would trigger)
			cbj('.kenedo-popup-trigger').click(function(event){
				event.stopPropagation();
				event.preventDefault();
				cbj(this).trigger('mouseenter');
			});

			/* EVENT HANDLERS FOR KENEDO POPUPS - END */

		},

		onChangeListOrder: function() {
			let link = cbj(this);
			let list = link.closest('.cb-list');
			let propertyName = link.data('property-name');
			let currentDir = link.data('current-direction');
			let direction = (currentDir === '' || currentDir === 'desc') ? 'asc':'desc';

			kenedo.setListParameter(list, 'listing_order_property_name', propertyName);
			kenedo.setListParameter(list, 'listing_order_dir', direction);
			kenedo.refreshList(list);
		},

		onChangeListPage: function() {
			let link = cbj(this);
			let list = link.closest('.cb-list');
			let start = parseInt(link.data('start'));
			kenedo.setListParameter(list, 'limitstart', start);
			kenedo.refreshList(list);
		},

		onChangeListLimit: function() {
			let select = cbj(this);
			let list = select.closest('.cb-list');
			kenedo.setListParameter(list, 'limit', select.val());
			kenedo.refreshList(list);
		},

		onChangeListFilters: function() {
			// Applied by its Filter button instead - see the bindings in initAdminPageOnce().
			if (kenedo.hasListFilterButton(this)) {
				return;
			}
			const list = cbj(this).closest('.cb-list');
			kenedo.refreshList(list);
		},

		/**
		 * @param {Element} filterControl A list filter, or the Filter button itself
		 * @returns {boolean} Whether the filter is one that is applied with a Filter button
		 */
		hasListFilterButton: function(filterControl) {
			return cbj(filterControl).closest('.cb-filter').find('.cb-list-filter-btn').length !== 0;
		},

		/**
		 * The user applying a filter that has a Filter button: the button, Enter in the box, or the
		 * search box's clear control.
		 *
		 * @param {Event} event
		 */
		onSubmitListFilters: function(event) {

			// A box without a button is none of this handler's business: it applies on change, and
			// Enter makes the browser fire that.
			if (kenedo.hasListFilterButton(this) === false) {
				return;
			}

			if (event.type === 'keydown') {
				// An Enter that confirms an input method's composition is not the user applying the filter.
				if (event.key !== 'Enter' || event.originalEvent?.isComposing) {
					return;
				}
				// Enter is fully handled here. Left alone, the browser goes on to fire 'search' (a
				// second refresh) and, inside a form, to submit it.
				event.preventDefault();
			}

			const list = cbj(this).closest('.cb-list');

			// What is typed into the list's filter boxes counts from now on - see getListFilters().
			// All of them, not just this one: the user who fills in two boxes and presses Enter in
			// the second means both, which is also what leaving the first box used to do.
			list.find('input.cb-list-filter[name]').each(function() {
				if (kenedo.hasListFilterButton(this)) {
					this.defaultValue = this.value;
				}
			});
			// The same for a select that shares such a button - it carries the value it was applied with.
			list.find('select.cb-list-filter[data-applied-value]').each(function() {
				this.dataset.appliedValue = this.value;
			});

			kenedo.refreshList(list);

		},

		/**
		 * "Reset filters" of a list that has nothing to show: empties the filters the user can set (the
		 * one that ties an embedded list to its record stays) and reloads the list.
		 */
		onResetListFilters: function() {

			const list = cbj(this).closest('.cb-list');

			list.find('.cb-list-filter[name]').each(function() {

				if (this.closest('.cb-filter--fixed')) {
					return;
				}

				if (this.tagName === 'SELECT') {
					// The first choice is the one that does not filter. A picker with a search field has its options
					// in another order by now, and noted the first one (tomselect.js, enhance).
					if (this.dataset.firstValue !== undefined) {
						this.value = this.dataset.firstValue;
					}
					else {
						this.selectedIndex = 0;
					}
					if (this.dataset.appliedValue !== undefined) {
						this.dataset.appliedValue = this.value;
					}
					return;
				}

				this.value = '';
				this.defaultValue = '';

			});

			this.disabled = true;
			kenedo.refreshList(list);

		},

		/**
		 *
		 * @param {jQuery} list
		 * @param {String} key
		 * @param {mixed} value
		 */
		setListParameter: function(list, key, value) {
			list.find('.cb-list-data[data-key=' + key + ']').data('value', value);
		},

		/**
		 *
		 * @param {jQuery} list
		 * @param {String} key
		 * @param {=mixed} fallback
		 * @returns {*}
		 */
		getListParameter: function(list, key, fallback) {
			var value = list.find('.cb-list-data[data-key=' + key + ']').data('value');
			if (typeof value === 'undefined') {
				return fallback;
			}
			else {
				return value;
			}
		},

		/**
		 *
		 * @param {jQuery} list
		 * @returns {*}
		 */
		getListParameters: function(list) {
			let parameters = {};
			list.find('.cb-list-data').each(function() {
				let key = cbj(this).data('key');
				parameters[key] = cbj(this).data('value');
			});
			return parameters;
		},

		getListFilters: function(list) {
			const filters = {};
			// By name, not by class alone: Tom Select copies the select's classes onto the wrapper it
			// renders, so every enhanced dropdown has a nameless .cb-list-filter DIV next to it.
			list.find('.cb-list-filter[name]').each(function() {
				// A box that is applied with its Filter button counts with the value it was last
				// applied with - the value attribute, which the list is rendered with and which
				// onSubmitListFilters() moves the typed text into. Text typed and never applied would
				// otherwise ride along with the next page link or sort header: the list filtered by
				// something the user never confirmed, and the page link thrown away with it, as a
				// changed filter sends the list back to page 1.
				const appliedWithButton = (this.tagName === 'INPUT' && kenedo.hasListFilterButton(this));
				filters[this.name] = this.dataset.appliedValue ?? ((appliedWithButton) ? this.defaultValue : cbj(this).val());
			});
			return filters;
		},

		/**
		 * Returns an array of IDs of currently checked list items in given kenedo list
		 * @param {jQuery} list
		 * @returns {Number[]}
		 */
		getCheckedListItemIds: function(list) {
			var checkedIds = [];
			list.find('.cb-item-checkbox').each(function() {
				if (cbj(this).prop('checked') === true) {
					checkedIds.push(cbj(this).val());
				}
			});
			return checkedIds;
		},

		/**
		 * The refresh of each list that is under way, by list instance key.
		 * {list, inFlight, outdated, callbacks} - see refreshList().
		 */
		listRefreshes: {},

		/**
		 * Reloads a list with the parameters and filters it carries right now.
		 *
		 * A list has one request out at a time. The user can act again before the answer is in - two
		 * page links in a row, a filter and then a sort header - and each action is written into the
		 * list's markup, so the markup always describes everything asked for so far. An action while
		 * a request is out therefore only marks that request outdated. When it comes back, its answer
		 * is dropped unseen and ONE new request goes out, read from the markup as it is then, however
		 * many actions came in meanwhile. So the last action wins.
		 *
		 * Waiting, rather than sending straight away and aborting the older request, is what keeps the
		 * server in order as well. An aborted XHR still runs to the end on the server, and two
		 * requests of one session running side by side both start from the same session and both
		 * write it back whole - the one that FINISHES last is remembered, which need not be the one
		 * sent last. And each request is judged against the state the one before it left: the page
		 * size and filters it compares with to decide whether to go back to page 1
		 * (KenedoView::getPaginationFromUpdatedState()) are only "the previous ones" if the requests
		 * are handled one after the other.
		 *
		 * Callbacks wait for the answer that gets shown, and run once each.
		 *
		 * @param {jQuery} list Kenedo list to refresh
		 * @param {=function} callback Optional callback function
		 */
		refreshList: function(list, callback) {

			const key = kenedo.getListParameter(list, 'list_instance_key') || kenedo.getListParameter(list, 'controller');

			if (!kenedo.listRefreshes[key]) {
				kenedo.listRefreshes[key] = {list: null, inFlight: false, outdated: false, callbacks: []};
			}

			const refresh = kenedo.listRefreshes[key];

			// The latest caller's element: it is the one in the document.
			refresh.list = list;

			if (callback) {
				refresh.callbacks.push(callback);
			}

			if (refresh.inFlight) {
				refresh.outdated = true;
				return;
			}

			kenedo.sendListRefresh(key);

		},

		/**
		 * Sends the request for a list's refresh and deals with the answer. Only for refreshList().
		 *
		 * @param {String} key List instance key, as in listRefreshes
		 */
		sendListRefresh: function(key) {

			const refresh = kenedo.listRefreshes[key];
			const list = refresh.list;
			const view = list.closest('.kenedo-view.cb-content');
			const params = kenedo.getListParameters(list);
			const data = Object.assign({}, params, kenedo.getListFilters(list));

			refresh.inFlight = true;
			refresh.outdated = false;

			// True if the answer is still the one to show; sends the newer request if it is not.
			const isStillWanted = function() {

				refresh.inFlight = false;

				if (refresh.outdated) {
					kenedo.sendListRefresh(key);
					return false;
				}

				delete kenedo.listRefreshes[key];
				return true;

			};

			server.fetchHtml(params.controller, params.task, data)
				.done(function(html) {

					if (isStillWanted() === false) {
						return;
					}

					// Filters the user opened (admin.js, the toolbar's Filters button) stay open: the
					// fresh HTML gets the class before it goes in, so they never flicker shut.
					const filtersShown = view.find('.cb-filters--shown').length > 0;
					const freshView = cbj(cbj.parseHTML(String(html), document, true));
					if (filtersShown) {
						freshView.find('.cb-filters--collapsible').addClass('cb-filters--shown');
					}
					// A view may render something of its own above its list (the companies' counts and
					// notices, the quotes' settings line). That is outside the view's element, so the
					// answer brings it again: only the view itself goes in, or it would pile up above
					// the list with every filter and page change.
					const freshList = freshView.filter('.kenedo-view.cb-content').add(freshView.find('.kenedo-view.cb-content')).first();
					view.replaceWith(freshList.length ? freshList : freshView);
					cbj(document).trigger('cbViewInjected');

					refresh.callbacks.forEach(function(fn) {
						fn();
					});

				})
				.fail(isStillWanted);

		},

		/**
		 *
		 * @param {jQuery} form Kenedo form to refresh
		 * @param {=function} callback Optional callback function
		 */
		refreshForm: function(form, callback) {
			var controller = kenedo.getFormParameter(form, 'controller');
			var task = 'edit';
			var data = {
				'id': kenedo.getFormParameter(form, 'id'),
				'return': kenedo.getFormParameter(form, 'return')
			};

			cbrequire(['tinyMCE'], function(tinyMCE) {
				if (tinyMCE.majorVersion > 3) {
					tinyMCE.remove();
				}
			});

			server.replaceHtml(form.closest('.kenedo-view'), controller, task, data)
				.done(callback);
		},

		getFormParameter: function(form, key, fallback) {
			var val = form.find(':input[name='+key+']').val();
			if (typeof val === 'undefined' && typeof fallback !== 'undefined') {
				return fallback;
			}
			else {
				return val;
			}
		},

		setFormParameter: function(form, key, value) {
			form.find(':input[name='+key+']').val(value);
		},

		/** Registered handlers for list tasks a module adds, keyed by task name. */
		listTaskHandlers: {},

		/** Registered handlers for form tasks a module adds, keyed by task name. */
		formTaskHandlers: {},

		/** Callbacks run after any successful form save. @see registerAfterFormSave */
		afterFormSaveHandlers: [],

		/**
		 * Where a modal has to live to be shown: the admin's dedicated container, or one at the end of the body.
		 *
		 * Modals are moved OUT of the markup that declares them and into one container, because a
		 * modal rendered inside a form or a table cell inherits that context's stacking and overflow
		 * and can end up clipped or behind the backdrop.
		 *
		 * The fallback matters on the site side (the quick-edit links) and in any view that has no admin
		 * chrome: with no container and no fallback, appendTo() of an empty set silently does nothing and
		 * the modal never appears at all.
		 *
		 * @returns {jQuery}
		 */
		getModalParent: function() {

			const parent = cbj('.view-admin .configbox-modals');

			if (parent.length > 0) {
				return parent;
			}

			const host = cbj('body > .cb-modals-host');

			return (host.length > 0) ? host : cbj(dialogHost.create()).addClass('cb-modals-host');

		},

		/**
		 * The one modal element of a given class, created from `markup` the first time it is asked for
		 * and reused afterwards.
		 *
		 * REUSED RATHER THAN REBUILT: bootstrap registers listeners and a backdrop per element, and a
		 * fresh element per open leaves both behind. Callers therefore own emptying whatever content
		 * they put in it — the element outlives any one open.
		 *
		 * @param {String} className Distinguishing class, e.g. 'cb-iframe-modal'
		 * @param {String} markup Full element markup, used only on first call
		 * @returns {jQuery}
		 */
		getReusableModal: function(className, markup) {

			const parent = kenedo.getModalParent();

			let modal = parent.children('.' + className);

			if (modal.length === 0) {
				modal = cbj(markup).appendTo(parent);
			}

			return modal;

		},

		/**
		 * Registers a callback to run after ANY successful form save, whatever the form.
		 *
		 * Replaces the `cbFormTaskResponseReceivedGlobal` broadcast, which every listener had to
		 * subscribe to and then work out whether the save was even relevant to it — after parsing the
		 * raw response itself. A callback receives the form, the task and the normalised response.
		 *
		 * @param {function(jQuery, String, CbResponse): void} handler
		 */
		registerAfterFormSave: function(handler) {
			kenedo.afterFormSaveHandlers.push(handler);
		},

		/**
		 * Registers a handler for a form task that is not one of the built-in ones.
		 *
		 * Replaces listening for the old `cbFormTaskTriggered` event and switching on the task name. A
		 * registration is explicit, cannot fire for tasks it did not ask for, and can be asserted in a
		 * test without a DOM event.
		 *
		 * @param {String} task
		 * @param {function(jQuery, jQuery): (Promise|undefined)} handler Receives (form, btn).
		 */
		registerFormTaskHandler: function(task, handler) {
			kenedo.formTaskHandlers[task] = handler;
		},

		/**
		 * Registers a handler for a list task that is not one of the built-in ones.
		 *
		 * The list counterpart of registerFormTaskHandler: runListTask() looks the task up here
		 * before falling back to add/copy/remove. Used by screens with their own row actions, e.g.
		 * configbox/adminCurrencies for makeDefault and makeBase.
		 *
		 * @param {String} task
		 * @param {function(jQuery, jQuery): (Promise|undefined)} handler Receives (list, btn).
		 */
		registerListTaskHandler: function(task, handler) {
			kenedo.listTaskHandlers[task] = handler;
		},

		/**
		 * @param {Event} event
		 */
		onFormTaskButtonClicked: function(event) {

			const btn = cbj(this);

			if (btn.hasClass('disabled')) {
				return;
			}

			kenedo.runFormTask(btn.closest('.cb-form'), btn.data('task'), btn);

		},

		/**
		 * Runs a form task: post the form, then act on what came back.
		 *
		 * The whole path is one function now. It used to be a click handler that fired
		 * `cbFormTaskTriggered`, a listener that built an XMLHttpRequest and fired
		 * `cbFormTaskResponseReceived`, a second listener that parsed the body and switched on the task
		 * again, and finally a `cbFormTaskResponseReceivedGlobal` broadcast - four hops and two parses
		 * for one save.
		 *
		 * @param {jQuery} form
		 * @param {String} task
		 * @param {jQuery=} btn The button to re-enable when done.
		 * @returns {Promise<void>}
		 */
		runFormTask: async function(form, task, btn) {

			btn = btn || cbj();
			btn.addClass('disabled');

			try {

				kenedo.setFormParameter(form, 'task', task);

				const handler = kenedo.formTaskHandlers[task];

				if (handler) {
					await handler(form, btn);
					return;
				}

				if (task === 'cancel') {
					kenedo.closeForm(form);
					return;
				}

				if (task !== 'store' && task !== 'apply' && task !== 'storeAndNew') {
					window.console.warn('Unknown form task "' + task + '"');
					return;
				}

				const tinyMCE = await new Promise(function(resolve) { cbrequire(['tinyMCE'], resolve); });

				// Images dropped or pasted into an editor upload in the background, and until one
				// finishes the content holds a blob: URL that means nothing outside this page. Saving
				// then would store an image that is gone on reload - and silently, because the HTML
				// filter drops the blob: src on the way in. So let the uploads finish first. Editors
				// with no pending image resolve immediately, which is nearly always the case.
				//
				// ONLY INITIALIZED EDITORS. tinyMCE.get() lists editors from the moment they are
				// registered, which is well before they can be used: an editor still booting has no
				// uploader at all, and asking one for its uploads throws. That exception used to
				// escape into the form handler and take the SAVE down with it - every admin form,
				// whether or not it had an editor on it, and whether or not anyone had touched one.
				// An editor nobody can type in yet cannot be holding a pending image either, so
				// skipping it costs nothing.
				//
				// And never let this block a save: an upload that failed has already told the
				// operator so, the same way a broken external image URL does not stop a save.
				try {
					await Promise.all(
						tinyMCE.get()
							.filter(function(editor) { return editor.initialized === true; })
							.map(function(editor) { return editor.uploadImages(); })
					);
				}
				catch (error) {
					window.console.warn('Waiting for editor image uploads failed, saving anyway. Error was ' + error);
				}

				tinyMCE.triggerSave();

				const response = await server.submitForm(form.get(0));

				if (!response.ok) {
					kenedo.showResponseMessages(form, response.errors, response.messages);
					return;
				}

				await kenedo.onFormSaved(form, task, response);

			}
			finally {
				btn.removeClass('disabled');
			}

		},

		/**
		 * What happens after a successful save, per task.
		 *
		 * Where to go next is decided HERE, not by the server. The store task stores and reports what it
		 * stored; the form already knows its own return URL (it is in the form), so asking the endpoint
		 * to compute one was the server doing the client's job.
		 *
		 * @param {jQuery} form
		 * @param {String} task
		 * @param {CbResponse} response
		 * @returns {Promise<void>}
		 */
		onFormSaved: async function(form, task, response) {

			cbj.each(kenedo.afterFormSaveHandlers, function(i, handler) {
				try {
					handler(form, task, response);
				}
				catch (e) {
					window.console.error('An after-save handler threw', e);
				}
			});

			if (task === 'storeAndNew') {
				kenedo.showResponseMessages(form, response.errors, response.messages);
				// Clear the id so the next save creates a record rather than overwriting this one.
				if (response.data.id) {
					kenedo.setFormParameter(form, 'id', '');
				}
				kenedo.refreshParentIntraList(form);
				return;
			}

			// A form that closes over its message would take it along, so it stays open when there is something
			// to say about what was stored.
			const hasNotices = (response.meta.notices || []).length > 0;

			if (task === 'apply' || (hasNotices && (form.closest('.modal').length > 0 || kenedo.isInFrameDialog()))) {

				// An insert now has an id; keep editing the record we just created.
				if (response.data.id) {
					kenedo.setFormParameter(form, 'id', response.data.id);
				}

				const parent = form.closest('.kenedo-view').parent();

				kenedo.refreshForm(form, function() {
					kenedo.showResponseMessages(parent.find('.cb-form').first(), response.errors, response.messages);
				});

				kenedo.refreshParentIntraList(form);

				return;
			}

			// 'store' - save and close.
			if (form.closest('.modal').length > 0) {
				kenedo.refreshParentIntraList(form);
				kenedo.closeForm(form);
				return;
			}

			// A record shown in a frame dialog of another page: closing means closing that dialog, and
			// the page behind it is told that something was saved (it may refresh what it shows).
			if (kenedo.isInFrameDialog()) {
				window.parent.postMessage('cb-iframe-modal-saved', window.location.origin);
				window.parent.postMessage('cb-close-iframe-modal', window.location.origin);
				return;
			}

			// Where to go after a save is decided here, not by the server. A form opened from a list
			// carries the URL to return to; one opened directly (a bare task=edit link) does not, and
			// then the form's own action - the controller with no task - is its list.
			const returnParameter = kenedo.getFormParameter(form, 'return');
			const url = (returnParameter) ? kenedo.base64UrlDecode(returnParameter) : form.attr('action');

			kenedo.loadSubview(url, null, function() {
				kenedo.showResponseMessages(cbj('.cb-list').first(), response.errors, response.messages);
			});

		},

		/**
		 * Closes a form: hides its modal, or navigates back to where it said to return to.
		 *
		 * @param {jQuery} form
		 */
		closeForm: function(form) {

			const modal = form.closest('.modal');

			if (modal.length > 0) {
				bootstrap.Modal.getInstance(modal.get(0)).hide();
				modal.find('.modal-content').html('');
				return;
			}

			// In a frame dialog (in_modal=1) the list to return to would open inside the dialog.
			if (kenedo.isInFrameDialog()) {
				window.parent.postMessage('cb-close-iframe-modal', window.location.origin);
				return;
			}

			const returnUrlEncoded = form.find('input[name=return]').val();

			if (returnUrlEncoded) {
				window.location.href = kenedo.base64UrlDecode(returnUrlEncoded);
			}

		},

		/**
		 * Whether this page is a record shown in a frame dialog of another page of the same site - an
		 * address with in_modal=1 (in_modal/1 on Magento), loaded in a frame. Such a page closes by
		 * asking the page around it: postMessage 'cb-close-iframe-modal' (the sales territory map's
		 * dialog, kenedo onOpenColorBoxModal, and the dashboard's record dialog listen for it);
		 * 'cb-iframe-modal-saved' before it says a record was saved.
		 *
		 * @returns {boolean}
		 */
		isInFrameDialog: function() {

			if (window.parent === window) {
				return false;
			}

			try {
				if (window.parent.location.origin !== window.location.origin) {
					return false;
				}
			}
			catch (e) {
				return false;
			}

			return /[?&\/]in_modal[=\/]1(?:[&\/#]|$)/.test(window.location.pathname + window.location.search);

		},

		/**
		 * Refreshes the intra-list a modal form was opened from, if there is one.
		 *
		 * @param {jQuery} form
		 */
		refreshParentIntraList: function(form) {

			const modal = form.closest('.modal');
			const list = modal.data('parent-intra-list');

			if (!list) {
				return;
			}

			kenedo.refreshList(list, function() {
				const viewId = list.data('view');
				modal.data('parent-intra-list', cbj('.kenedo-view[data-view-id=' + viewId + '] .cb-list'));
			});

		},


		showResponseMessages: function(form, errors, notices) {

			const wrapper = form.find('.cb-messages').first();

			wrapper.find('.cb-messages-error').html('<ul></ul>');
			wrapper.find('.cb-messages-notice').html('<ul></ul>');

			if (errors.length !== 0) {

				cbj.each(errors, function(i, item) {
					wrapper.find('.cb-messages-error ul').append('<li>'+item+'</li>');
				});

				wrapper.find('.cb-messages-error').show();

				// A folded form opens to show what was refused (configbox/disclosure listens).
				form.get(0)?.dispatchEvent(new CustomEvent('cbx:form-errors', { bubbles: true, detail: { errors: errors } }));

				wrapper.find('.cb-messages-error').addClass('flash');
				window.setTimeout(function(){
					wrapper.find('.cb-messages-error').removeClass('flash');
				}, 1000);
			}

			if (notices.length !== 0) {

				cbj.each(notices, function(i, item) {
					wrapper.find('.cb-messages-notice ul').append('<li>'+item+'</li>');
				});

				wrapper.find('.cb-messages-notice').show();

				wrapper.find('.cb-messages-notice').addClass('flash');
				window.setTimeout(function(){
					wrapper.find('.cb-messages-notice').removeClass('flash');
				}, 1000);
			}

			if (notices.length > 0 || errors.length > 0) {
				wrapper.show();
			}

		},


		/**
		 * The address this page last pointed at a field for - so a modal or a list refreshing inside the
		 * same screen (both announce cbViewInjected) does not scroll the admin back to it.
		 */
		lastPointedAt: '',

		/**
		 * Points at the field the address names with `focus`: unfolds the groups around it, scrolls it
		 * into the middle of the screen, marks it for a few seconds and puts the caret in it. The
		 * server already unfolds the groups a link names with `open` (KenedoPropertyGroupstart); this
		 * is for the one field, and for a group the admin had folded on this page since.
		 */
		showRequestedField: function() {

			const address = window.location.href;
			const field = new URLSearchParams(window.location.search).get('focus');

			if (!field || !/^[a-zA-Z0-9_]+$/.test(field) || kenedo.lastPointedAt === address) {
				return;
			}

			// The appliesWhen pass decides which rows show on init; point after it, not before.
			window.setTimeout(function() {

				const row = cbj('.kenedo-view .property-name-' + field).filter(':not(.cb-field-group)').first();

				if (row.length === 0) {
					return;
				}

				kenedo.lastPointedAt = address;

				row.parents('.cb-field-group--closed').each(function() {
					cbj(this).removeClass('cb-field-group--closed').addClass('cb-field-group--open');
					cbj(this).find('.cb-field-group-state').first().val('opened');
					cbj(this).children('.cb-field-group-legend').children('.cb-field-group-toggle').attr('aria-expanded', 'true');
				});

				row.get(0).scrollIntoView({block: 'center', behavior: 'smooth'});
				row.addClass('cb-field--pointed-at');

				const input = row.find('input:not([type=hidden]), select, textarea').first();
				if (input.length) {
					input.get(0).focus({preventScroll: true});
				}

				window.setTimeout(function() {
					row.removeClass('cb-field--pointed-at');
				}, 4000);

			}, 150);

		},

		/**
		 * Loads a subview into the ajax target div (currently hard-coded as .configbox-ajax-target)
		 * Takes care of things like of executing the subview's loading scripts
		 * @param {(String|Event)} parameter - URL to load or event object (takes the URL from jQuery(this).attr('href') then)
		 * @param {String=} targetSelector - CSS selector of the div that gets the view
		 * @param {Function=} callbackFunction - Optional callback function
		 * @param {Boolean=} skipPushState - Optional, defaults to false. Use true to avoid a pushState call
		 */
		loadSubview: function(parameter, targetSelector, callbackFunction, skipPushState) {

			const selector = (targetSelector) ? targetSelector : '.configbox-ajax-target';

			// The URL we will load eventually
			let url;

			// If used as a click handler, get the URL through cbj(this)
			if (typeof(parameter) == 'object') {

				// Get the URL from the link
				url = parameter.value;

			}

			// If used as a regular function call, get the URL from the parameter
			if (typeof(parameter) == 'string' && parameter !== '') {
				url = parameter;
			}

			if (!url) {
				throw('loadSubview called, but no URL could be determined.');
			}

			// Change the history state and push one in (unless we deal with a load via back button)
			if (skipPushState === undefined || skipPushState === false) {
				const state = {
					isSubview: true,
					url : url,
					targetSelector: selector
				};

				// The page the browser loaded has no state of its own: without one, Back changes the address and
				// leaves the page as it is. A state somebody else has set there stays theirs - but the numbering of a
				// router (WordPress' back office leaves {idx: 0}) brings no page back, so it is kept beside ours.
				const present = window.history.state ?? {};
				if (Object.keys(present).every((key) => ['idx', 'key', 'usr'].includes(key)) && selector === '.configbox-ajax-target') {
					window.history.replaceState(Object.assign({}, present, {isSubview: true, url: window.location.href, targetSelector: selector}), '', window.location.href);
				}

				window.history.pushState(state, '', url);
			}

			// A #fragment (a section of a guide article, say) is the browser's, not the server's: it
			// stays in the address pushed above, where the injected view reads it, and is cut off here -
			// output_mode appended after it would land in the fragment and never reach the server.
			const hashAt = url.indexOf('#');
			if (hashAt !== -1) {
				url = url.substring(0, hashAt);
			}

			// Add the output_mode query string param in case it is missing
			if (url.indexOf('output_mode') === -1) {
				if (server.config.platformName === 'magento2') {
					url += 'output_mode/view_only';
				}
				else {
					url += (url.indexOf('?') === -1) ? '?' : '&';
					url += 'output_mode=view_only';
				}
			}

			cbrequire(['tinyMCE'], function(tinyMCE) {
				if (tinyMCE.majorVersion > 3) {
					tinyMCE.remove();
				}
			});

			// Load the sub view with a nice fade effect

			// First fade out the current target area
			cbj(selector).animate( {'opacity':'.0'}, 200, function() {

				// Then load the new content into the target area
				cbj(selector).load(url, function(responseText, textStatus, jqXHR){

					if (jqXHR.status !== 200) {

						let text = '<div class="view-error kenedo-view">';
						text += '<div class="cb-list">';
						text += '<p>Encountered a system error: HTTP code is ' + jqXHR.status + '. Text message is: ' + jqXHR.statusText + '</p>';
						text += '</div>';
						text += '</div>';
						cbj(selector).html(text);

					}

					// Now fade in the content
					cbj(selector).animate( {'opacity':'1'}, 200, function(){

						// When done, do the rest of the initialization
						cbj(document).trigger('cbViewInjected');

						if (typeof(callbackFunction) == 'function') {
							callbackFunction(cbj(selector));
						}

					});

				});

			});

		},

		/**
		 * Click target should have data attributes modal-width and modal-height (number telling pixel values)
		 * Click target should have href attribute for the URL to load in modal
		 * @param event
		 */
		// Opens the href in a Bootstrap 5 modal (iframe).
		onOpenColorBoxModal: function(event) {

			const btn = cbj(this);
			event.preventDefault();

			const modalWidth	= btn.data('modal-width') || 900;
			const modalHeight	= btn.data('modal-height') || 600;
			const href = btn.attr('href');

			// One iframe modal element, reused; its dialog is rebuilt below on each open so the iframe
			// reloads the href.
			const modal = kenedo.getReusableModal(
				'cb-iframe-modal',
				'<div class="modal cb-iframe-modal cb-modal" tabindex="-1" role="dialog"><div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content"><div class="modal-body"></div></div></div></div>'
			);

			// Size the dialog per the trigger's requested dimensions and point the iframe at the href.
			modal.find('.modal-dialog').css('max-width', modalWidth + 'px');
			modal.find('.modal-body')
				.css('height', modalHeight + 'px')
				.html('<iframe class="cb-modal-iframe" src="' + href + '" style="width:100%;height:100%;border:0;"></iframe>');

			// The page in the frame cannot reach this dialog itself - it asks for it to be closed.
			if (!modal.data('close-watches')) {
				modal.data('close-watches', true);
				window.addEventListener('message', function(message) {
					if (message.origin === window.location.origin && message.data === 'cb-close-iframe-modal') {
						const instance = bootstrap.Modal.getInstance(modal.get(0));
						if (instance) { instance.hide(); }
					}
				});
			}

			(bootstrap.Modal.getInstance(modal.get(0)) || new bootstrap.Modal(modal.get(0), { keyboard: true, backdrop: true })).show();

		},

		addedStylesheets: [],

		/**
		 * Adds a stylesheet to the doc's head
		 * @param {String} url
		 */
		addStylesheet: function(url) {

			if (this.addedStylesheets.indexOf(url.toLowerCase()) === -1) {
				this.addedStylesheets.push(url.toLowerCase());
				// Before the store's custom.css, which keeps the last word
				server.insertStylesheet(url);
			}

		},

		base64UrlEncode : function(input) {
			const encoded = Base64.encode(input);
			return encoded.replace(/\+/g,'-').replace(/\//g,'_').replace(/=/g,',');
		},

		base64UrlDecode : function(input) {
			const unreplaced = input.replace(/-/g,'+').replace(/_/g,'/').replace(/,/g,'=');
			return Base64.decode(unreplaced);
		},

		openDetailsFormModal: function(list, form, controller, task, id, prefillPropName, prefillValue) {

			// A list that is itself in a dialog (a record opened over a map, say) gets a second dialog
			// for its form. The one reusable dialog would otherwise swap the record for the row's form
			// and lose whatever was typed there.
			const isNested = (list && cbj(list).closest('.modal').length > 0);
			const className = isNested ? 'intra-list-modal-nested' : 'intra-list-modal';

			var modal = kenedo.getReusableModal(
				className,
				'<div class="modal ' + className + (isNested ? ' cb-form-modal-stacked' : '') + '" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content"></div></div></div>'
			);

			if (isNested && !modal.data('stack-watches')) {

				modal.data('stack-watches', true);

				const element = modal.get(0);

				// Last in the page, so it is the upper one; its backdrop goes between the two.
				element.parentNode.appendChild(element);

				// Bootstrap 5 dispatches native events.
				element.addEventListener('shown.bs.modal', function() {
					const backdrops = document.querySelectorAll('.modal-backdrop');
					if (backdrops.length > 1) {
						backdrops[backdrops.length - 1].style.zIndex = '1070';
					}
				});

				// Bootstrap takes this off the page with the last dialog it closes - one is still open.
				element.addEventListener('hidden.bs.modal', function() {
					if (document.querySelector('.modal.show')) {
						document.body.classList.add('modal-open');
					}
				});
			}

			modal.data('parent-form', form);
			modal.data('parent-intra-list', list);

			var data = {
				id: id
			};

			if (prefillPropName) {
				data['prefill_' + prefillPropName] = prefillValue;
			}

			server.injectHtml(
				modal.find('.modal-content').first(),
				controller,
				task,
				data,
				function() {

					(bootstrap.Modal.getInstance(modal.get(0)) || new bootstrap.Modal(modal.get(0), {
						keyboard: false,
						backdrop: 'static'
					})).show();

				});

		},

		openListingLink : function(event) {

			event.preventDefault();

			var link = cbj(this);

			if (link.closest('.intra-list').length > 0) {

				var list = link.closest('.cb-list');
				var form = link.closest('.cb-form');
				var controller = link.data('controller');
				var task = link.data('task');
				var id = link.data('id');
				var prefillPropName = kenedo.getListParameter(list, 'foreignKeyField');
				var prefillValue = kenedo.getListParameter(list, 'foreignKeyPresetValue');

				kenedo.openDetailsFormModal(list, form, controller, task, id, prefillPropName, prefillValue);

			}
			else {
				var url = cbj(this).attr('href');
				kenedo.loadSubview(url);
			}

		},

		/**
		 * Whether a form value satisfies ONE appliesWhen should-value. '*' means any non-empty value.
		 *
		 * Mirrors KenedoProperty::matchesShouldValue() - keep the two in step, a form whose sides
		 * disagree hides a field in the browser that the server still validates, or the reverse.
		 *
		 * @param {string} currentValue The form's current value for the tested property
		 * @param {string} shouldValue One should-value, with any leading '!' already stripped
		 * @return {boolean}
		 */
		matchesShouldValue : function(currentValue, shouldValue) {

			if (shouldValue === '*') {
				return (!!currentValue && currentValue != '0');
			}

			return (shouldValue == currentValue);

		},

		/**
		 * @listens Event:kenedoFormDataChanged
		 * @param {event} event
		 * @param {string[]} settings
		 * @param {jQuery} form Kenedo form to deal with
		 */
		setPropertyVisibility : function(event, settings, form) {

			var property;
			var propDef = {};
			var testProp;
			var currentValue;
			var shouldValues;
			var foundMatch;
			var conditionUnfulfilled;
			var showProperty;
			var groupId;
			var input;

			if (!settings) {
				settings = {};
			}

			// Group start/Group end properties do not show up in the record data, so we add them for easier processing later.
			// The group's property name comes off the wrapper's CLASS — the wrappers carry no ids.
			form.find('.cb-field-group').each(function(){
				const groupMatch = (cbj(this).attr('class') || '').match(/(?:^|\s)property-name-(\S+)/);
				if (groupMatch) {
					settings[groupMatch[1]] = '';
				}
			});

			// Loop through all current settings
			for (var propertyName in settings) {
				if (settings.hasOwnProperty(propertyName)) {

					property = form.find('.property-name-' + propertyName);
					propDef = property.data('propertyDefinition');

					// Just in case somehow there is no propdef JSON
					if (!propDef) {
						continue;
					}

					// Start with assuming that we will show the property (later on we might find reasons not to)
					showProperty = true;

					// In case we deal with an invisible field, leave it be (invisible-field comes from propDef 'invisible')
					if (property.hasClass('invisible-field')) {
						continue;
					}

					// If the prop has appliesWhen instructions, look into them
					if (propDef.appliesWhen) {

						conditionUnfulfilled = true;

						// Loop through the appliesWhens
						for (testProp in propDef.appliesWhen) {
							if (propDef.appliesWhen.hasOwnProperty(testProp)) {

								// Get the prop's current value..
								currentValue = settings[testProp];
								// ..and the should values for the appliesWhen
								shouldValues = propDef.appliesWhen[testProp];

								// Convert the shouldValues to an array if they aren't already
								if (typeof(shouldValues) != 'object') {
									shouldValues = [shouldValues];
								}

								// Plain should-values are ALTERNATIVES (an IN list), should-values with a leading '!'
								// are EXCLUSIONS that all have to hold - so ['!a','!b'] reads as "neither a nor b", and
								// mixing them means "one of the positives, and none of the negatives".
								const positives = [];
								const negatives = [];

								for (const shouldValue of shouldValues) {
									const asString = String(shouldValue);
									if (asString.substr(0, 1) === '!') {
										negatives.push(asString.substr(1));
									}
									else {
										positives.push(asString);
									}
								}

								// Any one of the positives satisfies the condition, but every negative has to.
								foundMatch = (positives.length === 0);

								for (const positive of positives) {
									if (kenedo.matchesShouldValue(currentValue, positive)) {
										foundMatch = true;
										break;
									}
								}

								for (const negative of negatives) {
									if (kenedo.matchesShouldValue(currentValue, negative)) {
										foundMatch = false;
										break;
									}
								}

								if (foundMatch === false) {
									showProperty = false;
								}

							}
						}
					}

					if (showProperty) {

						if (property.css('display') === 'none') {

							property.show();

							var defaultValue = (typeof(propDef['default']) === 'undefined') ? '' : propDef['default'];

							// Filling a freshly shown row with its default is for USER-driven changes
							// (event set). The INIT pass (event null) only corrects visibility: rows can
							// render pre-hidden now (default-form.php decides via PHP applies()), and where
							// that verdict differs from this one, "show" must not mutate the loaded record
							// - an untouched Apply has to post exactly what was stored.
							if (defaultValue && event) {

								input = property.find(':input[name=' + propertyName + ']');

								if (input.is('select')) {
									input.val(defaultValue).change().trigger('chosen:updated');
								}
								else {
									if (input.is('[type=radio]')) {
										property.find('input[value=' + defaultValue + ']').prop('checked', true);
									}
									else {
										input.val(defaultValue);
									}

								}

								input.change();

								settings[propertyName] = defaultValue;

							}

						}

					}
					else {

						if (property.css('display') !== 'none') {

							property.hide();

							var nullValue;

							input = property.find(':input[name=' + propertyName + ']');

							if (input.is('select')) {
								nullValue = (typeof(propDef['default']) === 'undefined') ? '0' : propDef['default'];
								input.val(nullValue).trigger('chosen:updated');

							}
							else {

								if (input.is('[type=radio]')) {
									nullValue = (typeof(propDef['default']) === 'undefined') ? '0' : propDef['default'];
									property.find('input[value=' + nullValue + ']').prop('checked', true);
								}
								else {
									nullValue = (typeof(propDef['default']) === 'undefined') ? '' : propDef['default'];
									input.val(nullValue);
								}

								if (property.hasClass('property-type-translatable')) {
									property.find('.form-control').val(nullValue).change();
								}

							}

							settings[propertyName] = nullValue;

						}

					}

				}
			}

		},

		/**
		 * The publish/unpublish toggle in a list row. Two calls: flip the flag, then reload the list.
		 *
		 * It used to point the LIST at the publish task and call refreshList(), i.e. ask the endpoint to
		 * run a mutation and hand back HTML to inject. publish answers with data now, so the toggle does
		 * the two steps itself.
		 *
		 * @returns {Promise<void>}
		 */
		onToggleRecordActivation: async function() {

			const btn = cbj(this);
			const list = btn.closest('.cb-list');
			const task = (btn.data('active')) ? 'unpublish' : 'publish';

			btn.find('.fa').addClass('fa-spinner fa-spin');

			const response = await server.request(kenedo.getListParameter(list, 'controller'), task, {ids: btn.data('id')});

			if (!response.ok) {
				btn.find('.fa').removeClass('fa-spinner fa-spin');
				kenedo.showResponseMessages(list, response.errors, response.messages);
				return;
			}

			kenedo.refreshList(list);

		},

		/**
		 * @param {Event} event
		 */
		onListTaskButtonClicked: function(event) {

			const btn = cbj(this);

			if (btn.hasClass('disabled')) {
				return;
			}

			kenedo.runListTask(btn.closest('.cb-list'), btn.data('task'), btn);

		},

		/**
		 * Runs a list task: mutate, check what came back, then reload the list.
		 *
		 * Those are two deliberate calls. The endpoints report what they did and never render a list, so
		 * the refresh is a separate request the client makes once it knows the mutation succeeded.
		 *
		 * @param {jQuery} list
		 * @param {String} task
		 * @param {jQuery=} btn
		 * @returns {Promise<void>}
		 */
		runListTask: async function(list, task, btn) {

			btn = btn || cbj();
			btn.addClass('disabled');

			try {

				const handler = kenedo.listTaskHandlers[task];

				if (handler) {
					await handler(list, btn);
					return;
				}

				if (task === 'add') {
					kenedo.startAdd(list);
					return;
				}

				if (task !== 'copy' && task !== 'remove' && task !== 'delete') {
					window.console.warn('Unknown list task "' + task + '"');
					return;
				}

				const controller = kenedo.getListParameter(list, 'controller');
				const ids = kenedo.getCheckedListItemIds(list).join(',');

				const response = await server.request(controller, task, {ids: ids});

				kenedo.reloadListWithMessages(list, response);

			}
			finally {
				btn.removeClass('disabled');
			}

		},

		/**
		 * Reloads a list and shows whatever the mutation had to say, on the reloaded markup.
		 *
		 * The messages have to be applied in the refresh callback: refreshList() replaces the element,
		 * so anything written to the old one would be thrown away.
		 *
		 * @param {jQuery} list
		 * @param {CbResponse} response
		 */
		reloadListWithMessages: function(list, response) {

			const viewId = list.data('view');

			kenedo.refreshList(list, function() {
				const fresh = cbj('.kenedo-view[data-view-id=' + viewId + ']').find('.cb-list');
				kenedo.showResponseMessages(fresh, response.errors, response.messages);
			});

		},

		/**
		 * The list "add" task: open the add form, in a modal for an intra-list and as a subview otherwise.
		 *
		 * @param {jQuery} list
		 */
		startAdd: function(list) {

			const isIntraList = list.closest('.intra-list').length > 0;

			if (!isIntraList) {
				kenedo.loadSubview(kenedo.base64UrlDecode(kenedo.getListParameter(list, 'add-link')));
				return;
			}

			kenedo.openDetailsFormModal(
				list,
				list.closest('.cb-form'),
				kenedo.getListParameter(list, 'controller'),
				'edit',
				0,
				kenedo.getListParameter(list, 'foreignKeyField'),
				kenedo.getListParameter(list, 'foreignKeyPresetValue')
			);

		},


		/**
		 * DEPRECATED — the subview-ready registry is gone. Views announce themselves with the
		 * bubbling native event `cbx:view-ready` (fired once per view wrapper, on initial load
		 * and after every injection; detail carries {view, wrapper}). Listen directly:
		 *
		 *   document.addEventListener('cbx:view-ready', function(event) {
		 *       if (event.detail.view === 'admintemplate') { ... }
		 *   });
		 *
		 * This shim keeps old callers working: it translates the registration into such a
		 * listener and logs the deprecation. The old 'view-' prefix on viewId is accepted and
		 * stripped.
		 *
		 * @param {String} viewId The view name, with or without the legacy 'view-' prefix
		 * @param {Function} fn Ready function, called with no arguments like it always was
		 * @deprecated listen for the cbx:view-ready event instead
		 */
		registerSubviewReadyFunction : function(viewId, fn) {

			console.warn('kenedo.registerSubviewReadyFunction is deprecated - listen for the native event cbx:view-ready (detail.view carries the view name) instead. Registered: ' + viewId);

			const viewName = String(viewId).replace(/^view-/, '');

			document.addEventListener('cbx:view-ready', function(event) {
				if (event.detail && event.detail.view === viewName && typeof(fn) === 'function') {
					fn();
				}
			});

		},

		toggleCheckboxes: function() {
			var checked = cbj(this).prop('checked');
			cbj(this).closest('.cb-list-table').find('.cb-item-checkbox').prop('checked',checked);
		}

	};


	/* KENEDO POPUP - START */

	var KenedoPopup = {

		openingDelay : 200,
		closingDelay : 200,

		openers : [],
		closers : [],

		/** Id of the popup whose trigger is being handed the focus back without opening it again */
		keepClosedOnFocus : null,

		/**
		 * Every popup gets opened by a timeout function. This method clears all opening timeouts.
		 */
		clearOpeners : function() {
			cbj.each(KenedoPopup.openers, function(i,item) {
				if (typeof(item) != 'undefined') {
					window.clearTimeout(item.timeout);
				}

			});
			KenedoPopup.openers = [];
		},

		/**
		 * Every popup gets closed by a timeout function. This method clears all closing timeouts.
		 */
		clearClosers : function() {
			cbj.each(KenedoPopup.closers, function(i,item) {
				if (typeof(item) != 'undefined') {
					window.clearTimeout(item.timeout);
				}

			});
			KenedoPopup.closers = [];
		},

		/**
		 * This method sets a timeout function that actually opens the popup.
		 * Before setting one, all existing opening timeout functions get cleared.
		 */
		scheduleOpening: function() {

			// Get the ID of the popup
			var popupId = cbj(this).attr('id').replace('kenedo-popup-trigger-', '');

			// Opening builds the popup anew from its original. A pinned one is in use - leave it be.
			// Nor does the focus that Escape hands back to the trigger open what it just closed.
			if (KenedoPopup.isPinned(popupId) || KenedoPopup.keepClosedOnFocus === popupId) {
				return;
			}

			// If that popup has already got a scheduled opening, cancel it
			if (KenedoPopup.openers[popupId]) {
				window.clearTimeout(KenedoPopup.openers[popupId].timeout);
			}

			// Set the timeout, add it to the openers
			KenedoPopup.openers[popupId] = {
				popupId : popupId,
				timeout : window.setTimeout(
					function(){
						// Pinned while this was pending: see above
						if (KenedoPopup.isPinned(popupId) === false) {
							KenedoPopup.open(popupId);
						}
					},
					KenedoPopup.openingDelay)
			};

		},

		/**
		 * This method sets a timeout function that actually closes the popup.
		 * Before setting one, all existing closing timeout functions get cleared.
		 */
		scheduleClosing: function(event) {

			var popupId;

			if (cbj(this).is('.kenedo-popup')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-', '');
			}
			if (cbj(this).is('.kenedo-popup-trigger')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-trigger-', '');
			}

			// A pinned popup stays unless the focus really moved on to something else (see pin)
			if (KenedoPopup.isPinned(popupId)) {

				const movedTo = (event && event.type === 'focusout') ? event.relatedTarget : null;

				if (!movedTo || cbj(movedTo).closest('#kenedo-popup-' + popupId + ', #kenedo-popup-trigger-' + popupId).length) {
					return;
				}

			}

			// If that popup has already got a scheduled closing, cancel it
			if (KenedoPopup.closers[popupId]) {
				window.clearTimeout(KenedoPopup.closers[popupId].timeout);
			}

			KenedoPopup.closers[popupId] = {
				popupId : popupId,
				timeout :  window.setTimeout(
					function() {
						KenedoPopup.close(popupId);
					},
					KenedoPopup.closingDelay
				)
			};

		},

		cancelOpening: function() {

			var popupId;

			if (cbj(this).is('.kenedo-popup')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-', '');
			}
			if (cbj(this).is('.kenedo-popup-trigger')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-trigger-', '');
			}

			if (KenedoPopup.openers[popupId]) {
				window.clearTimeout(KenedoPopup.openers[popupId].timeout);
			}

		},

		cancelClosing: function() {

			var popupId;

			if (cbj(this).is('.kenedo-popup')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-', '');
			}
			if (cbj(this).is('.kenedo-popup-trigger')) {
				popupId = cbj(this).attr('id').replace('kenedo-popup-trigger-', '');
			}

			if (KenedoPopup.closers[popupId]) {
				window.clearTimeout(KenedoPopup.closers[popupId].timeout);
			}

		},

		/**
		 * @param {string} popupId
		 * @returns {boolean} whether that popup is open and pinned
		 */
		isPinned: function(popupId) {
			return cbj('#kenedo-popup-' + popupId).hasClass('kenedo-popup-pinned');
		},

		/**
		 * Pins a pinnable popup: from here on it only closes on a press outside, on Escape or when the
		 * focus moves on. Handler for a press or a focus inside the popup.
		 */
		pin: function() {

			// The hidden original each popup is cloned from matches the selector too - it never shows
			if (String(this.id).indexOf('kenedo-popup-original-') === 0) {
				return;
			}

			cbj(this).addClass('kenedo-popup-pinned');
			KenedoPopup.cancelClosing.call(this);

		},

		/**
		 * Closes the pinned popups a press was not meant for - anything but the popup and its trigger.
		 * @param {Event} event
		 */
		closePinnedOnOutsidePress: function(event) {

			cbj('.kenedo-popup-pinned').each(function() {

				const popupId = this.id.replace('kenedo-popup-', '');

				if (cbj(event.target).closest('#kenedo-popup-' + popupId + ', #kenedo-popup-trigger-' + popupId).length === 0) {
					KenedoPopup.close(popupId);
				}

			});

		},

		/**
		 * Escape closes the pinned popups and hands the focus back to the trigger it came from.
		 * @param {KeyboardEvent} event
		 */
		closePinnedOnEscape: function(event) {

			if (event.key !== 'Escape') {
				return;
			}

			cbj('.kenedo-popup-pinned').each(function() {

				const popupId = this.id.replace('kenedo-popup-', '');
				const hadFocus = this.contains(document.activeElement);

				KenedoPopup.close(popupId);

				if (hadFocus) {
					// The trigger opens its popup on focus - not for this one, the popup was just dismissed
					KenedoPopup.keepClosedOnFocus = popupId;
					cbj('#kenedo-popup-trigger-' + popupId).find('.kenedo-popup-trigger-content').trigger('focus');
					KenedoPopup.keepClosedOnFocus = null;
				}

			});

		},

		open : function( popupId ) {

			const original = cbj('#kenedo-popup-original-' + popupId);
			const popup = original.clone(true);

			// Delete any existing popups
			cbj('#kenedo-popup-' + popupId).remove();

			// A pinned popup makes way for the next one - unless that one is opened from inside it
			// (the help icon in the matrix's axis picker)
			cbj('.kenedo-popup-pinned').each(function() {
				if (cbj(this).find('#kenedo-popup-trigger-' + popupId).length === 0) {
					KenedoPopup.close(this.id.replace('kenedo-popup-', ''));
				}
			});

			popup.hide();
			popup.attr('id', 'kenedo-popup-' + popupId);

			// The clone is appended to <body>, i.e. it leaves the ConfigBox wrapper that resolves
			// the admin colour scheme (data-bs-theme, see admin-theme.css). Carry the origin's
			// effective scheme along, or the popup takes whatever scheme applies at body level -
			// on the Magento admin that meant OS-dark tokens under a pinned-light admin (grey on
			// black). admin-theme.css treats .kenedo-popup as its own token root, so the stamped
			// attribute is all it needs. No stamp = 'auto': the popup follows the OS preference.
			const originScheme = original.closest('[data-bs-theme]').attr('data-bs-theme');
			if (originScheme) {
				popup.attr('data-bs-theme', originScheme);
			}

			popup.appendTo('body');

			KenedoPopup.position(popupId);

			popup.fadeIn();

			cbj('#kenedo-popup-trigger-' + popupId)
				.trigger('popup-open')
				.find('.kenedo-popup-trigger-content').attr('aria-expanded', 'true');

		},

		close : function( popupId ) {

			cbj('#kenedo-popup-' + popupId).fadeOut(200, function() {
				cbj(this).remove();
			});

			cbj('#kenedo-popup-trigger-' + popupId)
				.trigger('popup-close')
				.find('.kenedo-popup-trigger-content').attr('aria-expanded', 'false');

		},

		position : function( popupId ) {

			var popupTrigger = cbj('#kenedo-popup-trigger-' + popupId);
			var popup = cbj('#kenedo-popup-' + popupId);

			popup.css('visibility', 'hidden');
			popup.css('display', 'block');

			cbj('body').append(popup);

			var triggerContent = popupTrigger.find('.kenedo-popup-trigger-content');

			var triggerWidth = triggerContent.outerWidth();
			var triggerHeight = triggerContent.outerHeight();
			var triggerPos = triggerContent.offset();

			var popupWidth = popup.find('.kenedo-popup-content').outerWidth();
			var popupHeight = popup.find('.kenedo-popup-content').outerHeight();

			var arrowBoxWidth = 26;
			var arrowBoxHeight = 26;

			var arrowHeight = Math.sqrt(arrowBoxWidth * arrowBoxWidth + arrowBoxHeight * arrowBoxHeight) / 2;

			popup.outerWidth(popupWidth);
			popup.outerHeight(popupHeight + arrowHeight);

			var viewPortWidth = Math.max(document.documentElement.clientWidth, window.innerWidth || 0);
			var viewPortHeight = Math.max(document.documentElement.clientHeight, window.innerHeight || 0);
			var scrollTop = cbj('body').scrollTop();
			var scrollLeft = cbj('body').scrollLeft();


			var popupLeftEdge = triggerPos.left + triggerWidth / 2 - popupWidth / 2;

			var topPosTopEdge = triggerPos.top - popupHeight - arrowHeight;

			var bottomPosTopEdge = triggerPos.top + triggerHeight + arrowHeight;
			var bottomPosBottomEdge = bottomPosTopEdge + popupHeight;

			var newLeft, delta;

			// If popup goes over the viewport left edge, adjust
			if (popupLeftEdge + scrollLeft < 0) {

				newLeft = 10 + scrollLeft;
				delta = popupLeftEdge - newLeft;

				var styleEl = document.createElement('style');
				document.head.appendChild(styleEl);
				styleEl.sheet.insertRule('.kenedo-popup-content:before {left:'+ delta +'px;}', styleEl.sheet.cssRules.length);
				styleEl.sheet.insertRule('.kenedo-popup-content:after {left:'+ delta +'px;}', styleEl.sheet.cssRules.length);

				popupLeftEdge = newLeft;

			}
			else {
				var styleEl1 = document.createElement('style');
				document.head.appendChild(styleEl1);
				styleEl1.sheet.insertRule('.kenedo-popup-content:before {left:auto;}', styleEl1.sheet.cssRules.length);
				styleEl1.sheet.insertRule('.kenedo-popup-content:after {left:auto;}', styleEl1.sheet.cssRules.length);
			}

			var popupRightEdge = popupWidth + popupLeftEdge;

			// If popup goes over the viewport right edge, adjust
			if (popupRightEdge > viewPortWidth) {

				newLeft = viewPortWidth - popupWidth - 10;
				delta = popupLeftEdge - newLeft;

				var styleEl2 = document.createElement('style');
				document.head.appendChild(styleEl2);
				styleEl2.sheet.insertRule('.kenedo-popup-content:before {left:' + delta + 'px;}', styleEl2.sheet.cssRules.length);
				styleEl2.sheet.insertRule('.kenedo-popup-content:after {left:' + delta + 'px;}', styleEl2.sheet.cssRules.length);

				popupLeftEdge = newLeft;

			}

			var fitsTop = topPosTopEdge > scrollTop;
			var fitsBottom = bottomPosBottomEdge < viewPortHeight + scrollTop;

			// Figure out if popup should show on top or bottom of the trigger
			var showOnTop = null;

			// With class prefer-top and if it fits, to top
			if (popup.hasClass('position-prefer-top') && fitsTop) {
				showOnTop = true;
			}
			// Vice versa
			if (popup.hasClass('position-prefer-bottom') && fitsBottom) {
				showOnTop = false;
			}
			// Preference doesn't go, so use top if it filts, bottom otherwise
			if (showOnTop === null) {
				showOnTop = fitsTop;
			}

			if (showOnTop) {
				popup.addClass('position-top').removeClass('position-bottom');
				popup.offset({left:popupLeftEdge, top:topPosTopEdge});
			}
			else {
				popup.addClass('position-bottom').removeClass('position-top');
				popup.offset({left:popupLeftEdge, top:bottomPosTopEdge});
			}

			popup.css('display', 'none');
			popup.css('visibility', 'visible');

			return popup;

		}

	};

	/* KENEDO POPUP - END */


	/**
	 *
	 *  Base64 encode / decode
	 *  http://www.webtoolkit.info/
	 *
	 **/
	var Base64 = {

		// private property
		_keyStr : "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=",

		// public method for encoding
		encode : function (input) {
			/* jshint -W016 */
			var output = "";
			var chr1, chr2, chr3, enc1, enc2, enc3, enc4;
			var i = 0;

			input = Base64._utf8_encode(input);

			while (i < input.length) {

				chr1 = input.charCodeAt(i++);
				chr2 = input.charCodeAt(i++);
				chr3 = input.charCodeAt(i++);

				enc1 = chr1 >> 2;
				enc2 = ((chr1 & 3) << 4) | (chr2 >> 4);
				enc3 = ((chr2 & 15) << 2) | (chr3 >> 6);
				enc4 = chr3 & 63;

				if (isNaN(chr2)) {
					enc3 = enc4 = 64;
				} else if (isNaN(chr3)) {
					enc4 = 64;
				}

				output = output +
					this._keyStr.charAt(enc1) + this._keyStr.charAt(enc2) +
					this._keyStr.charAt(enc3) + this._keyStr.charAt(enc4);

			}

			return output;
		},

		// public method for decoding
		decode : function (input) {
			/* jshint -W016 */
			var output = "";
			var chr1, chr2, chr3;
			var enc1, enc2, enc3, enc4;
			var i = 0;

			input = input.replace(/[^A-Za-z0-9\+\/=]/g, "");

			while (i < input.length) {

				enc1 = this._keyStr.indexOf(input.charAt(i++));
				enc2 = this._keyStr.indexOf(input.charAt(i++));
				enc3 = this._keyStr.indexOf(input.charAt(i++));
				enc4 = this._keyStr.indexOf(input.charAt(i++));

				chr1 = (enc1 << 2) | (enc2 >> 4);
				chr2 = ((enc2 & 15) << 4) | (enc3 >> 2);
				chr3 = ((enc3 & 3) << 6) | enc4;

				output = output + String.fromCharCode(chr1);

				if (enc3 != 64) {
					output = output + String.fromCharCode(chr2);
				}
				if (enc4 != 64) {
					output = output + String.fromCharCode(chr3);
				}

			}

			output = Base64._utf8_decode(output);

			return output;

		},

		// private method for UTF-8 encoding
		_utf8_encode : function (string) {
			/* jshint -W016 */
			string = string.replace(/\r\n/g,"\n");
			var utftext = "";

			for (var n = 0; n < string.length; n++) {

				var c = string.charCodeAt(n);

				if (c < 128) {
					utftext += String.fromCharCode(c);
				}
				else if((c > 127) && (c < 2048)) {
					utftext += String.fromCharCode((c >> 6) | 192);
					utftext += String.fromCharCode((c & 63) | 128);
				}
				else {
					utftext += String.fromCharCode((c >> 12) | 224);
					utftext += String.fromCharCode(((c >> 6) & 63) | 128);
					utftext += String.fromCharCode((c & 63) | 128);
				}

			}

			return utftext;
		},

		// private method for UTF-8 decoding
		_utf8_decode : function (utftext) {
			/* jshint -W016 */
			var string = "";
			var i = 0;
			var c = 0;
			var c2 = 0;
			var c3 = 0;

			while ( i < utftext.length ) {

				c = utftext.charCodeAt(i);

				if (c < 128) {
					string += String.fromCharCode(c);
					i++;
				}
				else if((c > 191) && (c < 224)) {
					c2 = utftext.charCodeAt(i+1);
					string += String.fromCharCode(((c & 31) << 6) | (c2 & 63));
					i += 2;
				}
				else {
					c2 = utftext.charCodeAt(i+1);
					c3 = utftext.charCodeAt(i+2);
					string += String.fromCharCode(((c & 15) << 12) | ((c2 & 63) << 6) | (c3 & 63));
					i += 3;
				}

			}

			return string;
		}

	};

	return kenedo;

});
