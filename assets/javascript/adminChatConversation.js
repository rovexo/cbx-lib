/**
 * @module configbox/adminChatConversation
 *
 * The conversation detail's interactive parts: the lessons-learned analysis; and the journal
 * list's: clickable rows, the filters that load the list in place, and the button that runs the
 * scheduled analysis once.
 *
 * The analysis is a live model call that takes seconds. It used to be a plain form POST, which
 * reloaded the whole detail screen - so on a long conversation the reader lost their place and
 * found the result announced in a system message above a fresh render. It runs over AJAX now and
 * the server answers with the lessons panel re-rendered FROM ITS OWN TEMPLATE, so the page swaps
 * one element and there is still exactly one place that knows what an analysed conversation looks
 * like. Rendering it here from JSON would have been a second one to keep honest.
 *
 * The plain POST is still what the form does without JavaScript; this only intercepts it.
 */
define(['cbj', 'configbox/server', 'configbox/periodPicker'], function(cbj, server, periodPicker) {

	"use strict";

	/**
	 * @exports configbox/adminChatConversation
	 */
	const module = {

		initConversationOnce: function() {
			cbj(document).on('submit', '[data-cadv-analyze-form]', module.onAnalyzeSubmit);
			// The staleness banner's button is the same action as the header's, said where the
			// reader learns the review is out of date.
			cbj(document).on('click', '[data-cadv-analyze-again]', module.onAnalyzeAgain);
		},

		/**
		 * The journal LIST: the whole row opens the conversation, not just the small reference
		 * link (a real manager clicked the row, got nothing, and read it as broken). Clicks on
		 * real links inside the row keep their own behavior.
		 *
		 * EVERY FILTER APPLIES IN PLACE. The filter row is still a plain GET form and every page,
		 * source and clear control a plain link - that is what works without JavaScript and what makes
		 * a filtered journal an address one can send. Here they are intercepted: the same address is
		 * requested as an XHR, the server renders the view from its own template, and the view is
		 * swapped (loadJournal). Nothing about the list is rendered in JS.
		 *
		 * Bound to the document, so they hold for every copy of the view that is swapped in; what
		 * has to be bound to the elements themselves is in initJournalList().
		 */
		initJournalListOnce: function() {
			cbj(document).on('click', 'tr[data-cadv-open]', function(event) {
				if (cbj(event.target).closest('a').length) {
					return;
				}
				window.location.href = cbj(this).attr('data-cadv-open');
			});

			// A signal or the product applies as it is chosen. The pill shows its new state at once -
			// the request may take a moment, and a pill that stays as it was reads as a missed click.
			cbj(document).on('change', '.view-adminchatconversations .cadv-journal-filters [data-cadv-autosubmit]', function() {
				if (this.type === 'checkbox') {
					cbj(this).closest('.cadv-filter-pill').toggleClass('cadv-filter-pill-active', this.checked);
				}
				module.loadJournalForm(this.form, this);
			});

			// The search: its button, or Enter in the box.
			cbj(document).on('submit', '.view-adminchatconversations .cadv-journal-filters', function(event) {
				event.preventDefault();
				module.loadJournalForm(this, document.activeElement);
			});

			cbj(document).on('change', '.view-adminchatconversations [data-cadv-limit]', function() {
				module.loadJournal(cbj(this).attr('data-url').replace('__LIMIT__', encodeURIComponent(this.value)), {trigger: this});
			});

			// Humans / Agents / Both, Clear all filters, and the page links. A click meant for a new
			// tab or window stays the browser's.
			cbj(document).on('click', '.view-adminchatconversations [data-cb-source], .view-adminchatconversations .cadv-filters-clear, .view-adminchatconversations .cb-pagination-pages a.page-link', function(event) {
				if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
					return;
				}
				event.preventDefault();
				module.loadJournal(this.href, {trigger: this});
			});

			cbj(document).on('click', '[data-cadv-run-analysis]', module.onRunAnalysis);

			// The entry the journal was opened with gets a state of its own, so that Back to it is
			// recognised as the journal's. An entry the admin's own navigation made (a menu link loads
			// the journal in place, kenedo.loadSubview) has one already and is left to it.
			if (window.history.state === null) {
				window.history.replaceState({cadvJournal: true}, '', window.location.href);
			}

			window.addEventListener('popstate', module.onJournalPopState);
		},

		/**
		 * Each copy of the list view, as it comes in.
		 *
		 * @param {jQuery} view
		 */
		initJournalList: function(view) {
			module.bindJournalPeriod(cbj(view).get(0));
		},

		/**
		 * The period of last activity: the picker reports the choice, the form carries it.
		 *
		 * periodPicker.bind() adds a listener to the document for each picker it binds, and one is
		 * bound per swapped-in view. Those of views that are gone only ever find their popover closed
		 * and do nothing - not worth a teardown API.
		 *
		 * @param {HTMLElement} view
		 */
		bindJournalPeriod: function(view) {

			const form = view ? view.querySelector('.cadv-journal-filters') : null;
			const control = form ? form.querySelector('.cb-period') : null;

			if (!control) {
				return;
			}

			periodPicker.bind(control, (period) => {
				form.elements.filter_period.value = (period === 'all') ? '' : period;
				module.loadJournalForm(form, document.activeElement);
			});
		},

		/**
		 * The latest journal request: only ITS answer is shown. Rapid clicks each send one, and the
		 * answers need not come back in the order they were sent - an earlier, slower one arriving
		 * last would put the list back to a state the user already left.
		 */
		journalSequence: 0,

		/**
		 * The filter form's current state, as the address it would submit to.
		 *
		 * @param {HTMLFormElement} form
		 * @param {Element=} trigger the control that was used
		 */
		loadJournalForm: function(form, trigger) {

			const url = new URL(form.getAttribute('action'), window.location.href);

			// What the browser would send, without the empty fields - an empty parameter in the
			// address says nothing. The page starts at 1 again: the form carries no limitstart.
			new FormData(form).forEach((value, key) => {
				if (value !== '') {
					url.searchParams.set(key, value);
				}
			});

			module.loadJournal(url.toString(), {trigger: trigger});
		},

		/**
		 * Loads the journal at an address and swaps it in for the one on show.
		 *
		 * The address is requested as it is (the server reads the same parameters from the XHR as
		 * from a page load) and the server renders the whole view - filter row, stat cards, table,
		 * pagination - from its template: every control comes back in the state that address means,
		 * which is also what Back and Forward need. The address bar then gets the address the server
		 * says the list has (data-cadv-list-url), so getListUrl() alone decides how it reads.
		 *
		 * While it loads, the results dim under a spinner and the pill that was used shows that it is
		 * pending; the controls stay usable - a further click sends a newer request. If anything goes
		 * wrong, the address is loaded as a page: slower, but what the user asked for.
		 *
		 * @param {string} url
		 * @param {Object=} options
		 * @param {Element=} options.trigger the control that was used; it gets the focus back
		 * @param {boolean=} options.push false when the address bar already shows it (Back/Forward)
		 */
		loadJournal: function(url, options) {

			const settings = Object.assign({trigger: null, push: true}, options || {});
			const view = cbj('.view-adminchatconversations').first();

			if (!view.length) {
				window.location.href = url;
				return;
			}

			const sequence = ++module.journalSequence;
			const focusKey = module.getJournalFocusKey(settings.trigger);

			view.addClass('cadv-loading').attr('aria-busy', 'true');
			view.find('.cadv-filter-pill-pending').removeClass('cadv-filter-pill-pending');
			if (settings.trigger) {
				cbj(settings.trigger).closest('.cadv-filter-pill-wrap').addClass('cadv-filter-pill-pending');
			}
			if (settings.trigger && settings.trigger.closest && settings.trigger.closest('.cb-period')) {
				view.find('.cb-period-busy').prop('hidden', false);
			}

			const data = {};
			new URL(url, window.location.href).searchParams.forEach((value, key) => {
				data[key] = value;
			});
			// fetchHtml() sets these itself; Joomla's own would only get in the way.
			['option', 'controller', 'task', 'output_mode', 'format', 'tmpl'].forEach((key) => delete data[key]);

			// Filters the user has open stay open - also once "Clear all filters" took away what kept
			// them open. Same as a refreshed stock list (kenedo.sendListRefresh).
			const filtersShown = view.find('.cadv-journal-filters').is(':visible');

			server.fetchHtml('adminchatconversations', 'display', data)
				.done((html) => {

					if (sequence !== module.journalSequence) {
						return;
					}

					const fresh = cbj(cbj.parseHTML(String(html), document, true));
					const freshView = fresh.filter('.view-adminchatconversations').add(fresh.find('.view-adminchatconversations')).first();

					if (!freshView.length) {
						window.location.href = url;
						return;
					}

					if (filtersShown) {
						freshView.find('.cb-filters--collapsible').first().addClass('cb-filters--shown');
					}

					module.closeJournalPopups(view);

					const current = cbj('.view-adminchatconversations').first();
					current.replaceWith(freshView);

					if (settings.push) {
						const listUrl = new URL(freshView.find('.cadv-journal-filters').attr('data-cadv-list-url') || url, window.location.href).toString();
						if (listUrl !== window.location.href) {
							window.history.pushState({cadvJournal: true}, '', listUrl);
						}
					}

					cbj(document).trigger('cbViewInjected');

					module.restoreJournalFocus(freshView, focusKey);

				})
				.fail(() => {
					if (sequence !== module.journalSequence) {
						return;
					}
					window.location.href = url;
				});
		},

		/**
		 * Back and Forward between journal states load that state in place. When the journal is no
		 * longer on screen (the admin's menu loaded another screen in place), the page is loaded.
		 *
		 * @param {PopStateEvent} event
		 */
		onJournalPopState: function(event) {

			if (!event.state || event.state.cadvJournal !== true) {
				return;
			}

			if (cbj('.view-adminchatconversations').length === 0) {
				window.location.reload();
				return;
			}

			module.loadJournal(window.location.href, {push: false});
		},

		/**
		 * How to find the control that was used in the view that replaces this one.
		 *
		 * @param {Element|null} element
		 * @returns {string|null} a selector within the view
		 */
		getJournalFocusKey: function(element) {

			if (!element || !element.closest || !element.closest('.view-adminchatconversations')) {
				return null;
			}

			const $element = cbj(element);

			// Gone once the filters are cleared: the first signal is where the hand was.
			if ($element.is('.cadv-filters-clear')) {
				return '.cadv-filter-pills input[type=checkbox]';
			}
			if ($element.closest('.ts-wrapper').length) {
				return 'select[name="filter_product_id"]';
			}
			if ($element.is('[data-cadv-limit]')) {
				return '[data-cadv-limit]';
			}
			if ($element.is('[data-cb-source]')) {
				return '[data-cb-source="' + element.getAttribute('data-cb-source') + '"]';
			}
			if ($element.is('.cb-period-option')) {
				return '.cb-period-option[data-period="' + element.getAttribute('data-period') + '"]';
			}
			if ($element.closest('.cb-period').length) {
				return '.cb-period-custom';
			}
			if ($element.is('.page-link')) {
				return '.cb-pagination-pages .page-item.active .page-link';
			}
			if ($element.is('.cb-list-filter-btn')) {
				return '.cadv-journal-filters .cb-list-filter-btn';
			}
			if (element.name) {
				return '.cadv-journal-filters [name="' + element.name + '"]';
			}

			return null;
		},

		/**
		 * @param {jQuery} view the view just swapped in
		 * @param {string|null} focusKey from getJournalFocusKey()
		 */
		restoreJournalFocus: function(view, focusKey) {

			if (!focusKey) {
				return;
			}

			const target = view.find(focusKey).get(0);

			if (!target) {
				return;
			}

			// The product dropdown is replaced by Tom Select once the view's init has run, which is
			// asynchronous. Its own control takes the focus - quietly, without opening the list.
			if (target.tagName === 'SELECT' && target.classList.contains('cb-list-filter')) {
				let attempts = 0;
				const focusEnhanced = () => {
					if (target.tomselect) {
						target.tomselect.ignoreFocus = true;
						target.tomselect.focus_node.focus();
						target.tomselect.ignoreFocus = false;
						return;
					}
					if (++attempts < 40) {
						window.setTimeout(focusEnhanced, 50);
					}
				};
				focusEnhanced();
				return;
			}

			target.focus({preventScroll: true});

			// Back in the search box, the caret goes behind the text, where typing goes on.
			if (target.type === 'search') {
				target.setSelectionRange(target.value.length, target.value.length);
			}
		},

		/**
		 * An open explanation belongs to an icon of the view being replaced - it would stay on
		 * screen with nothing to close it (Kenedo's popups are clones appended to the body).
		 *
		 * @param {jQuery} view
		 */
		closeJournalPopups: function(view) {
			view.find('.kenedo-popup-trigger').each(function() {
				cbj('#' + this.id.replace('kenedo-popup-trigger-', 'kenedo-popup-')).remove();
			});
		},

		/**
		 * Runs once what the scheduled job does, and says how it went. The answer's wording comes
		 * from the server; a run that analysed something ends in a reload, because the list, the
		 * stat cards and the status line all changed.
		 *
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onRunAnalysis: async function(event) {

			const button = cbj(event.currentTarget);
			const bar = button.closest('[data-cadv-schedule]');
			const result = bar.find('.cadv-schedule-result');

			// The first call is already out. The server would refuse a second one, but there is
			// no reason to ask.
			if (bar.hasClass('cadv-running')) {
				return;
			}

			bar.addClass('cadv-running');
			button.prop('disabled', true);
			result.prop('hidden', true).removeClass('cadv-schedule-result-problem').text('');

			let reload = false;

			try {

				const response = await server.request('adminchatconversations', 'runAnalysisAjax', {});

				if (!response.ok) {
					result.addClass('cadv-schedule-result-problem').text(response.errors.join(' '));
				}
				else {
					result.toggleClass('cadv-schedule-result-problem', !response.data.ok).text(response.data.message);
					reload = (response.data.reload === true);
				}

			}
			catch (error) {
				result.addClass('cadv-schedule-result-problem').text(error.message);
			}

			result.prop('hidden', false);

			if (reload) {
				// Long enough to read what happened; the reloaded page then shows it.
				window.setTimeout(() => window.location.reload(), 2500);
				return;
			}

			bar.removeClass('cadv-running');
			button.prop('disabled', false);
		},

		/**
		 * @param {Event} event
		 */
		onAnalyzeAgain: function(event) {
			cbj(event.currentTarget).closest('[data-cadv-lessons]').find('[data-cadv-analyze-form]').submit();
		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onAnalyzeSubmit: async function(event) {

			event.preventDefault();

			const form = cbj(event.currentTarget);
			const panel = form.closest('[data-cadv-lessons]');

			// The first call is already out, and a second would run the analysis twice.
			if (panel.hasClass('cadv-running')) {
				return;
			}

			panel.addClass('cadv-running').find('.cadv-analyze-error').text('');
			form.find('button[type=submit]').prop('disabled', true);

			try {

				const response = await server.request('adminchatconversations', 'analyzeAjax', {
					id: form.find('input[name=id]').val(),
					// Where Close leads - the re-rendered panel's form carries it on.
					'return': form.find('input[name=return]').val() ?? '',
				});

				if (!response.ok) {
					module.showError(panel, response.errors.join(' '));
					return;
				}

				// The server-rendered panel, in place of this one. Everything below it - the whole
				// timeline - is untouched, so the reader keeps their place.
				panel.replaceWith(response.data.html);

			}
			catch (error) {
				module.showError(panel, error.message);
			}

		},

		/**
		 * @param {Object} panel
		 * @param {string} message
		 */
		showError: function(panel, message) {
			panel.removeClass('cadv-running');
			panel.find('button[type=submit]').prop('disabled', false);
			panel.find('.cadv-analyze-error').text(message);
		}

	};

	return module;

});
