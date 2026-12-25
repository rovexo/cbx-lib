/**
 * @module configbox/adminChatConversation
 *
 * One conversation's interactive part: reading it once more for what it taught us; and the list's:
 * the filters that load it in place, "What happened", days of one's own, and the button that runs the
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
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @exports configbox/adminChatConversation
	 */
	const module = {

		initConversationOnce: function() {
			cbj(document).on('submit', '[data-cadv-analyze-form]', module.onAnalyzeSubmit);
		},

		/** Whether "What happened" is open, and on a phone all filters: they stay so while the list changes behind them. */
		signalsOpen: false,
		filtersOpen: false,

		/**
		 * The LIST. EVERY FILTER APPLIES IN PLACE. The filters are still a plain GET form and every tab,
		 * figure, chip and "Show more" a plain link - that is what works without JavaScript and what makes
		 * a filtered list an address one can send. Here they are intercepted: the same address is
		 * requested as an XHR, the server renders the view from its own template, and the view is
		 * swapped (loadJournal). Nothing about the list is rendered in JS.
		 *
		 * Bound to the document, so it holds for every copy of the view that is swapped in.
		 */
		initJournalListOnce: function() {

			const inView = (selector) => selector.split(', ').map((part) => '.view-adminchatconversations ' + part).join(', ');

			// A tick, the product or the customer applies as it is chosen.
			cbj(document).on('change', inView('.cadv-journal-filters [data-cadv-autosubmit]'), function() {
				module.loadJournalForm(this.form, this);
			});

			// The period too - except for days of one's own, which are chosen first.
			cbj(document).on('change', inView('[data-cbc-period]'), function() {
				const range = this.form.querySelector('[data-cbc-range]');
				if (this.value === 'custom') {
					range.hidden = false;
					range.querySelector('[data-cbc-from]').focus();
					return;
				}
				range.hidden = true;
				this.form.elements.filter_period.value = this.value;
				module.loadJournalForm(this.form, this);
			});

			cbj(document).on('click', inView('[data-cbc-range-apply]'), function() {
				module.applyRange(this.form, this);
			});

			// The search: Enter in the box, or its own little cross.
			cbj(document).on('submit', inView('.cadv-journal-filters'), function(event) {
				event.preventDefault();
				const range = this.querySelector('[data-cbc-range]');
				if (range.contains(document.activeElement)) {
					module.applyRange(this, document.activeElement);
					return;
				}
				module.loadJournalForm(this, document.activeElement);
			});
			cbj(document).on('search', inView('.cadv-search'), function() {
				if (this.value === '' && this.defaultValue !== '') {
					module.loadJournalForm(this.form, this);
				}
			});

			cbj(document).on('click', inView('[data-cbc-toggle-signals], [data-cbc-signals-done]'), function() {
				module.signalsOpen = !module.signalsOpen;
				if (!module.signalsOpen) {
					module.filtersOpen = false;
				}
				module.showPanels(this.closest('.view-adminchatconversations'));
			});
			cbj(document).on('click', inView('[data-cbc-toggle-filters]'), function() {
				module.filtersOpen = !module.filtersOpen;
				module.signalsOpen = module.filtersOpen;
				module.showPanels(this.closest('.view-adminchatconversations'));
			});

			// Tabs, figures, chips, "Show more". A click meant for a new tab or window stays the browser's.
			cbj(document).on('click', inView('[data-cb-source], [data-cbc-load]'), function(event) {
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
		 * @param {HTMLElement} view
		 */
		showPanels: function(view) {

			const signals = view.querySelector('[data-cbc-signals]');

			if (!signals) {
				return;
			}

			signals.hidden = !module.signalsOpen;
			view.querySelector('.cadv-journal-filters').classList.toggle('cbc-filters--open', module.filtersOpen);
			view.querySelector('[data-cbc-toggle-signals]').setAttribute('aria-expanded', String(module.signalsOpen));
			view.querySelector('[data-cbc-toggle-filters]').setAttribute('aria-expanded', String(module.filtersOpen));

			if (!module.signalsOpen && view.contains(document.activeElement) && document.activeElement.offsetParent === null) {
				const toggles = [view.querySelector('[data-cbc-toggle-signals]'), view.querySelector('[data-cbc-toggle-filters]')];
				toggles.find((toggle) => toggle.offsetParent !== null)?.focus();
			}
		},

		/**
		 * Days of one's own, once both are there and in order.
		 *
		 * @param {HTMLFormElement} form
		 * @param {Element} trigger
		 */
		applyRange: function(form, trigger) {

			const from = form.querySelector('[data-cbc-from]').value;
			const to = form.querySelector('[data-cbc-to]').value;
			const problem = form.querySelector('[data-cbc-range-problem]');

			problem.textContent = (!from || !to) ? problem.dataset.textIncomplete : ((from > to) ? problem.dataset.textBackwards : '');
			problem.hidden = (problem.textContent === '');

			if (!problem.hidden) {
				return;
			}

			form.elements.filter_period.value = from + '..' + to;
			module.loadJournalForm(form, trigger);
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
			// address says nothing.
			new FormData(form).forEach((value, key) => {
				if (value !== '' && value !== '0') {
					url.searchParams.set(key, value);
				}
			});

			module.loadJournal(url.toString(), {trigger: trigger});
		},

		/**
		 * Loads the journal at an address and swaps it in for the one on show.
		 *
		 * The address is requested as it is (the server reads the same parameters from the XHR as
		 * from a page load) and the server renders the whole view - figures, filters, list - from its
		 * templates: every control comes back in the state that address means,
		 * which is also what Back and Forward need. The address bar then gets the address the server
		 * says the list has (data-cadv-list-url), so getListUrl() alone decides how it reads.
		 *
		 * While it loads, the results dim under a spinner; the controls stay usable - a further click sends a newer request. If anything goes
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
			const data = {};
			new URL(url, window.location.href).searchParams.forEach((value, key) => {
				data[key] = value;
			});
			// fetchHtml() sets these itself; Joomla's own would only get in the way.
			['option', 'controller', 'task', 'output_mode', 'format', 'tmpl'].forEach((key) => delete data[key]);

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

					module.showPanels(freshView.get(0));

					const current = cbj('.view-adminchatconversations').first();
					current.replaceWith(freshView);

					if (settings.push) {
						const listUrl = new URL(freshView.find('[data-cadv-list-url]').attr('data-cadv-list-url') || url, window.location.href).toString();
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

			if ($element.closest('.ts-wrapper').length) {
				return 'select.cb-list-filter';
			}
			if ($element.is('[data-cb-source]')) {
				return '[data-cb-source="' + element.getAttribute('data-cb-source') + '"]';
			}
			if ($element.is('[data-cbc-stage]')) {
				return '[data-cbc-stage="' + element.getAttribute('data-cbc-stage') + '"]';
			}
			if ($element.closest('[data-cbc-range]').length || $element.is('[data-cbc-period]')) {
				return '[data-cbc-period]';
			}
			// The first of the conversations that came in
			if ($element.is('[data-cbc-more]')) {
				return '.cbc-row:eq(' + cbj('.view-adminchatconversations .cbc-row').length + ') .cbc-row-title';
			}
			if ($element.is('[data-cbc-clear-signals]')) {
				return '[data-cbc-signals-done]';
			}
			// Gone once it is used: the search box is where one goes on
			if ($element.is('[data-cbc-load]')) {
				return '.cadv-search';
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
		 * Runs once what the scheduled job does, and says how it went. The answer's wording comes
		 * from the server; a run that analysed something ends in a reload, because the list, the
		 * figures and the status line all changed.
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
