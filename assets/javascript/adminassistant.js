/**
 * The back-office authoring assistant panel: the admin describes a product, the assistant builds it,
 * and this shows every step and moves the admin's screen to what it has just touched.
 *
 * WHY THE PANEL LIVES IN THE ADMIN CHROME. The ConfigBox admin navigates by AJAX - screens are
 * swapped into `.configbox-ajax-target` by kenedo.loadSubview(). The panel is rendered OUTSIDE that
 * target, by ConfigboxViewAdmin, so it is never re-rendered by a screen change: the conversation,
 * the in-flight request and the poll all survive the assistant navigating the admin around. That is
 * what makes "follow along" possible at all - with a full page load per navigation, every step would
 * kill the request that produced it.
 *
 * WHY A POLL AND NOT ONE LONG RESPONSE. A build is dozens of tool calls over minutes. The POST that
 * runs the turn does not answer until it is finished, so the trail comes from a second, tiny request
 * against the journal rows the server writes AS IT GOES (getActivity). No streaming, nothing holding
 * an FPM worker open, and a trail that is still there if the admin closes the tab and comes back.
 *
 * WHAT IT DOES ON THE PAGE is in configbox/adminassistantpage: reading the screen for the model, outlining a part,
 * proposing values in the form, inserting a drafted legal text. This module is the conversation.
 *
 * EVENTS a store's own script can listen to (bubbling, on .cb-assistant unless said otherwise):
 *   cbx:assistant-open, cbx:assistant-close       the panel opened or closed
 *   cbx:assistant-send       detail {text, context}  a message goes out
 *   cbx:assistant-turn-done  detail {turnId, reply}  an answer came back
 *   cbx:assistant-proposal, cbx:assistant-pointed, cbx:assistant-draft-inserted - see configbox/adminassistantpage
 *
 * @module configbox/adminassistant
 * @see helpers/adminassistant.php  the loop, the tools and the journal
 * @see views/adminassistant        the panel's parts, each overridable
 */
define(['cbj', 'configbox/server', 'configbox/adminassistantpage', 'configbox/backofficeaddress'], function(cbj, server, page, address) {
	"use strict";

	/** Where the open/closed preference lives. A preference, not conversation state - hence local. */
	const layoutKey = 'cbAdminAssistantOpen';

	/** Where the conversation lives, so moving around the admin does not lose it. */
	const stateKey = 'cbAdminAssistantState';

	/** How often the activity trail is re-read while a turn runs. */
	const pollInterval = 1200;

	/** How many steps a running turn shows; the older ones are behind "+ N more". */
	const visibleSteps = 6;

	/** An answer taller than this (px, about 14 lines) is folded. */
	const foldHeight = 300;

	/**
	 * What differs by the place the panel stands in. Null in the back office; the builder on the storefront
	 * (configbox/builder) sets its own with startPanel():
	 *
	 *   layoutKey          where "open" is remembered
	 *   getPlace()         what the administrator looks at and pointed at, sent with a message
	 *   getSeesLabel()     what the header says the assistant sees ("Builder · Oak desk"), optional
	 *   navigate(url)      follows a link of the steps or of an answer
	 *   onEvent(event)     a step, once, while its turn runs or when the page finds it after a reload
	 *   onSend()           a message goes out
	 */
	let host = null;

	const getLayoutKey = function() {
		return host?.layoutKey ?? layoutKey;
	};

	const state = {
		reference: '',
		messages: [],
		/** The rendered bubbles, index-aligned with messages - see persist(). */
		bubbles: [],
		/** Whether the transcript should follow new content down - see scrollToEnd(). */
		followingTail: true,
		/** Where the transcript stood at its last scroll - see rememberScrollPosition(). */
		lastScrollTop: 0,
		lastEventId: 0,
		running: false,
		followAlong: true,
		stopWanted: false,
		pollTimer: null,
		labels: {},
		/** Images added to the box and not yet sent - see addImages(). */
		pending: [],
		pendingSeq: 0,
		/** Which listConversations answer is the current one - see loadHistory(). */
		historySeq: 0,
		historyTimer: null,
		/** The last message sent, for "Try again" and "Ask another provider instead". */
		lastText: '',
		/** When the running turn started (ms, this browser's clock) - the live line's timer */
		turnStarted: 0,
		timer: null,
		/** The draft events, by event id - the cards' buttons find their draft here. */
		drafts: {},
		/** Whether the screen chip goes with the next message (× drops it until the screen changes) */
		sendScreen: true,
	};

	/**
	 * @param {string} name Of the panel's icon set (part icons)
	 * @returns {string} SVG markup, or '' when the set has no such icon
	 */
	const icon = function(name) {
		const set = document.querySelector('.cb-assistant .cb-assistant-icon-set');
		return set?.content.querySelector(`[data-icon="${name}"]`)?.innerHTML ?? '';
	};

	/**
	 * @param {string} name The template's class without the prefix: steps, changes, draft, down, key, …
	 * @returns {jQuery} A fresh copy of the template's element
	 */
	const fromTemplate = function(name) {
		const template = document.querySelector('.cb-assistant .cb-assistant-tpl-' + name);
		return template ? cbj(template.content.firstElementChild.cloneNode(true)) : cbj();
	};

	const getTemplate = function(name) {
		return document.querySelector('.cb-assistant .cb-assistant-tpl-' + name);
	};

	/**
	 * @param {HTMLElement|jQuery} target
	 * @param {string} name
	 * @param {Object} [detail]
	 */
	const emit = function(target, name, detail) {
		const element = target?.jquery ? target.get(0) : target;
		element?.dispatchEvent(new CustomEvent(name, {bubbles: true, detail: detail ?? {}}));
	};

	/**
	 * "18 s", "1 min 12 s"
	 *
	 * @param {number} ms
	 * @returns {string}
	 */
	const formatDuration = function(ms) {
		const seconds = Math.max(0, Math.round(ms / 1000));
		return (seconds < 60) ? seconds + ' s' : Math.floor(seconds / 60) + ' min ' + (seconds % 60) + ' s';
	};

	/**
	 * "0:42"
	 *
	 * @param {number} ms
	 * @returns {string}
	 */
	const formatClock = function(ms) {
		const seconds = Math.max(0, Math.floor(ms / 1000));
		return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
	};

	/**
	 * @exports configbox/adminassistant
	 */
	const module = {

		/**
		 * Wire the panel up. Runs once per full page load, declared by ConfigboxViewAdmin.
		 */
		/**
		 * Starts the panel somewhere else than in the back office.
		 *
		 * @param {Object} otherHost See `host`
		 */
		startPanel: function(otherHost) {
			host = otherHost;
			module.initPanel();
		},

		/** @returns {boolean} */
		isRunning: function() {
			return state.running;
		},

		/**
		 * Puts a text into the box and the caret behind it. Sending stays with the administrator.
		 *
		 * @param {String} text
		 */
		prepareMessage: function(text) {
			module.setOpen(true, true);
			const input = cbj('.cb-assistant-input');
			if (text) {
				input.val(text);
			}
			module.fitComposer();
			input.trigger('focus');
		},

		/**
		 * Shows the intro line and the suggestions made for the screen under the panel (data-suggestions-for: a JSON
		 * list of controller, controller:step or adminhelp:<folder of the guide page>), else the ones with an empty
		 * list. The screen is read from the view in the admin's content area, so it is right after an AJAX screen
		 * change too.
		 */
		updateSuggestions: function() {

			const parts = cbj('.cb-assistant .cb-assistant-intro [data-suggestions-for]');
			if (parts.length === 0) {
				return;
			}

			const view = document.querySelector('.configbox-ajax-target [data-view-id]');
			const controller = String(view?.dataset.viewId ?? '') || cbj('.cb-assistant').attr('data-screen') || '';
			const step = view?.dataset.step ?? '';
			const article = String(document.querySelector('.configbox-ajax-target .cb-help-article[data-article]')?.dataset.article ?? '');
			const here = [controller];
			if (step !== '') {
				here.push(controller + ':' + step);
			}
			if (article.includes('/')) {
				here.push(controller + ':' + article.split('/')[0]);
			}

			let match = null;
			parts.each(function() {
				const list = this.dataset.suggestionsFor;
				if (match === null && list && JSON.parse(list).some((name) => here.includes(name))) {
					match = this;
				}
			});

			// None for this screen: the family without screens, the general one
			match = match ?? parts.filter(function() {
				return (this.dataset.suggestionsFor || '[]') === '[]';
			}).get(0) ?? null;

			parts.each(function() {
				this.hidden = (this !== match);
			});
		},

		/**
		 * @returns {jQuery} The suggestions shown for the screen under the panel
		 */
		getSuggestions: function() {
			return cbj('.cb-assistant .cb-assistant-intro-set:not([hidden]) .cb-assistant-suggestion');
		},

		/**
		 * The header's "Sees: Settings › Legal and tax" and the composer's chip "This screen: Legal and tax ×".
		 */
		updateSees: function() {

			const panel = cbj('.cb-assistant');

			if (panel.attr('data-connected') !== '1' && !panel.hasClass('cb-assistant-has-app')) {
				return;
			}

			const sees = host?.getSeesLabel?.() ?? page.getSeesLabel();
			const crumb = host ? [] : page.getCrumb();

			panel.find('.cb-assistant-sees').text(sees ? state.labels.labelSees.replace('%s', sees) : '');

			// In the builder the chip is the place pointed at (configbox/builder puts it in .cb-assistant-context)
			if (host) {
				return;
			}

			const context = panel.find('.cb-assistant-context');
			context.find('.cb-assistant-context-chip').remove();

			// The chip names the screen (or its tab, or the open dialog), not the section scrolled to
			const screenCrumb = crumb.filter((part) => part !== page.getSectionLabel());
			const last = screenCrumb[screenCrumb.length - 1] ?? '';

			if (last === '' || !state.sendScreen) {
				return;
			}

			const chip = cbj('<span class="cb-assistant-context-chip"></span>');
			chip.append(icon('eye'));
			chip.append(cbj('<span class="cb-assistant-context-text"></span>').text(state.labels.labelThisScreen.replace('%s', last)));
			chip.append(cbj('<button type="button" class="cb-assistant-context-remove"></button>')
				.attr({'aria-label': state.labels.labelLeaveOut, title: state.labels.labelLeaveOut})
				.html(icon('close')));

			context.append(chip);

		},

		initPanel: function() {

			const panel = cbj('.cb-assistant');

			if (panel.length === 0) {
				return;
			}

			// Once per panel: bound twice, the launcher would open and close it again in one click
			if (panel.attr('data-cb-assistant-bound') === '1') {
				return;
			}
			panel.attr('data-cb-assistant-bound', '1');

			state.labels = panel.data();
			state.followAlong = (panel.attr('data-follow-along') === '1');

			// The launcher works first of all, in every state - "not set up" included, where the panel is the only way to
			// the provider picker. Nothing that follows may leave it disabled: a step that fails is reported, not fatal.
			panel.on('click', '.cb-assistant-toggle', function() {
				module.setOpen(!panel.hasClass('cb-assistant-is-open'), true);
			});

			// Closing works as surely as opening: bound here, not in bindPanel(), so that a step there failing (a host's
			// page the panel cannot read) cannot leave an open panel without its x - and the stored "open" bringing it
			// back on every page.
			panel.on('click', '.cb-assistant-close, .cb-assistant-back', function(event) {
				event.preventDefault();
				module.setOpen(false, true);
			});

			try {
				module.bindPanel(panel);
			}
			catch (e) {
				window.console?.error('Assistant panel:', e);
			}

			panel.find('.cb-assistant-toggle').prop('disabled', false);

			// Restored, it is simply there, the page beside it too: only the admin's click slides it in
			if (module.getStoredOpen()) {
				const body = cbj('body');
				panel.addClass('cb-assistant-restoring');
				body.addClass('cb-assistant-restoring');
				module.setOpen(true, false);
				// Reading a size applies the open state now, while the transitions are off
				void panel.find('.cb-assistant-window').prop('offsetWidth');
				void body.prop('offsetWidth');
				panel.removeClass('cb-assistant-restoring');
				body.removeClass('cb-assistant-restoring');
			}

		},

		/**
		 * Everything else of the panel: its handlers, the restored conversation, the suggestions and the header.
		 *
		 * @param {jQuery} panel
		 */
		bindPanel: function(panel) {

			module.restoreConversation();

			// Ctrl / (⌘ / on a Mac) opens and closes the panel from anywhere; Escape closes it from inside
			cbj(document).on('keydown.cbAssistant', function(event) {
				if (event.key === '/' && (event.ctrlKey || event.metaKey) && !event.altKey) {
					event.preventDefault();
					module.setOpen(!panel.hasClass('cb-assistant-is-open'), true);
				}
			});

			panel.on('keydown', '.cb-assistant-window', function(event) {
				if (event.key === 'Escape' && !cbj(event.target).closest('dialog').length) {
					module.setOpen(false, true);
					panel.find('.cb-assistant-toggle').trigger('focus');
				}
			});

			// Beside an open dialog (the legal text editor, a details form) the panel is above its backdrop (CSS).
			// Bootstrap's focus trap listens for focusin on the document and takes the caret back into the dialog:
			// the panel's own focus stops at the panel, so the box can be typed in while the dialog stays open.
			panel.get(0).addEventListener('focusin', function(event) {
				if (document.body.classList.contains('modal-open')) {
					event.stopPropagation();
				}
			});

			// What the panel says it sees follows a dialog opening and closing (Bootstrap's events are native)
			['shown.bs.modal', 'hidden.bs.modal'].forEach(function(name) {
				document.addEventListener(name, function() {
					module.updateSees();
				});
			});

			module.bindCards(panel);
			module.bindConnect(panel);

			// The administrator's own Claude app (part ownapp); not there where the store or the platform has none
			if (panel.find('.cb-assistant-app').length) {
				cbrequire(['configbox/assistantapppanel'], function(appPanel) {
					appPanel.start(panel, module);
				});
			}

			panel.on('click', '.cb-assistant-restart', function() {
				module.restart();
			});

			panel.on('click', '.cb-assistant-open-builder', function() {
				module.openBuilder(cbj(this));
			});

			// The builder sheet's grip: a click folds or unfolds, a drag down folds, a drag up unfolds
			let gripFrom = null;
			panel.on('pointerdown', '.cb-assistant-grip', function(event) {
				gripFrom = event.clientY;
			});
			panel.on('pointerup', '.cb-assistant-grip', function(event) {
				const moved = (gripFrom === null) ? 0 : event.clientY - gripFrom;
				gripFrom = null;
				if (Math.abs(moved) > 24) {
					this.dataset.dragged = '1';
					module.setPeeked(moved > 0);
				}
			});
			panel.on('click', '.cb-assistant-grip', function() {
				if (this.dataset.dragged === '1') {
					delete this.dataset.dragged;
					return;
				}
				module.setPeeked(!panel.hasClass('cb-assistant-peeked'));
			});
			// Folded, the line itself pulls the sheet up
			panel.on('click', '.cb-assistant-peeked .cb-assistant-heading', function() {
				module.setPeeked(false);
			});

			panel.on('click', '.cb-assistant-follow', function() {
				module.setFollowAlong(!state.followAlong);
			});

			// The suggestions fit the screen under the panel - on a full page load and after every screen change
			module.updateSuggestions();
			module.updateSees();
			cbj(document).on('cbViewInjected', function() {
				state.sendScreen = true;
				page.forgetGone();
				page.clearPointed();
				module.updateSuggestions();
				module.updateSees();
			});

			// The header follows the section scrolled to (once per frame, and only while the panel is open)
			let seesFrame = 0;
			window.addEventListener('scroll', function() {
				if (seesFrame || !document.body.classList.contains('cb-assistant-open')) {
					return;
				}
				seesFrame = window.requestAnimationFrame(function() {
					seesFrame = 0;
					module.updateSees();
				});
			}, {passive: true, capture: true});

			// A suggestion is sent at once, or put in the box to be finished ("Add an option to this product: ")
			panel.on('click', '.cb-assistant-suggestion', function() {
				const prompt = this.dataset.prompt || cbj(this).text().trim();
				if (this.dataset.send === '1' && !state.running) {
					module.send(prompt);
					return;
				}
				const input = panel.find('.cb-assistant-input');
				input.val(prompt);
				module.fitComposer();
				input.trigger('focus');
				const end = prompt.length;
				input.get(0)?.setSelectionRange?.(end, end);
			});

			panel.on('click', '.cb-assistant-context-remove', function() {
				state.sendScreen = false;
				cbj(this).closest('.cb-assistant-context-chip').remove();
			});

			// Any screen may offer a message for the assistant: a button with data-cb-assistant-prompt
			// opens the panel with that text in the box. The admin reads it and sends it.
			cbj(document).on('click', '[data-cb-assistant-prompt]', function() {
				module.offerMessage(cbj(this).attr('data-cb-assistant-prompt'));
			});

			// Delegated because rows arrive as the turn runs: a handler bound at init cannot know
			// about a link the assistant has not created yet.
			panel.on('click', '.cb-assistant-step-link', function(event) {
				if (this.dataset.external === '1') {
					return;
				}
				event.preventDefault();
				module.navigate(cbj(this).attr('href'));
			});

			// Links in the assistant's answers (cbx_backoffice_link). One into this back office opens
			// in place, like a step link - a full page load would end the conversation's request and
			// poll. Anything else is somebody else's page and gets a tab of its own.
			panel.on('click', '.cb-model-link', function(event) {

				const href = cbj(this).attr('href') || '';

				// [Show me](#cb-part-p3): outlines a part of the screen the answer is about. Taken in any form the model
				// writes it - "#cb-part-p3" or a whole address of the screen with that fragment.
				const part = module.getLinkedPart(href);
				if (part !== '') {
					event.preventDefault();
					module.showPart(part, (href.charAt(0) === '#') ? (this.dataset.cbScreenUrl || '') : href);
					return;
				}

				if (!host && module.isBackOfficeLink(href)) {
					event.preventDefault();
					module.navigate(href);
					return;
				}

				cbj(this).attr({target: '_blank', rel: 'noopener'});

			});

			panel.on('click', '.cb-assistant-history', function() {
				module.toggleHistory();
			});

			panel.on('click', '.cb-assistant-history-back', function() {
				module.setHistoryOpen(false);
			});

			// A pause after the last keystroke rather than a request per letter.
			panel.on('input', '.cb-assistant-history-query', function() {
				clearTimeout(state.historyTimer);
				state.historyTimer = setTimeout(module.loadHistory, 250);
			});

			panel.on('click', '.cb-assistant-attach', function() {
				panel.find('.cb-assistant-file').trigger('click');
			});

			panel.on('change', '.cb-assistant-file', function() {
				module.addImages(this.files);
				// Emptied, or choosing the same file again straight after removing it fires no change.
				this.value = '';
			});

			panel.on('click', '.cb-assistant-attachment-remove', function() {
				module.removePending(cbj(this).closest('.cb-assistant-attachment').attr('data-key'));
			});

			// A screenshot on the clipboard is the commonest way an image reaches a chat box. Only an
			// image paste is taken over - pasting text has to behave exactly as it always did.
			panel.on('paste', '.cb-assistant-input', function(event) {

				const files = module.filesOf(event.originalEvent.clipboardData);

				if (files.length) {
					event.preventDefault();
					module.addImages(files);
				}

			});

			// Dropped anywhere on the panel, not only on the box - the box is small and the panel is
			// the obvious target. dragover has to be cancelled for drop to fire at all.
			const panelWindow = panel.find('.cb-assistant-window');

			panelWindow.on('dragover', function(event) {

				if (!module.carriesFiles(event.originalEvent.dataTransfer) || state.running) {
					return;
				}

				event.preventDefault();
				panel.addClass('cb-assistant-dropping');

			});

			panelWindow.on('dragleave', function(event) {

				// dragleave fires for every child the pointer crosses; only leaving the panel counts.
				const into = event.originalEvent.relatedTarget;

				if (!into || !panelWindow[0].contains(into)) {
					panel.removeClass('cb-assistant-dropping');
				}

			});

			panelWindow.on('drop', function(event) {

				panel.removeClass('cb-assistant-dropping');

				const files = module.filesOf(event.originalEvent.dataTransfer);

				if (!files.length || state.running) {
					return;
				}

				event.preventDefault();
				module.addImages(files);

			});

			// Delegated: the rows arrive from the endpoint, long after this runs.
			panel.on('click', '.cb-assistant-history-resume', function() {
				module.resumeConversation(cbj(this).closest('.cb-assistant-history-row').attr('data-reference'));
			});

			// TWO STEPS, NOT A CONFIRM DIALOG. Deleting a conversation takes its trail with it - what
			// was built, what was refused, which snapshot was taken - and that is worth a second look.
			// The panel asks in place, the way the Restore affordance does, rather than throwing up a
			// browser dialog that blocks the page it is sitting on.
			panel.on('click', '.cb-assistant-history-delete', function() {
				cbj(this).closest('.cb-assistant-history-row').addClass('cb-assistant-history-asking');
			});

			panel.on('click', '.cb-assistant-history-keep', function() {
				cbj(this).closest('.cb-assistant-history-row').removeClass('cb-assistant-history-asking');
			});

			panel.on('click', '.cb-assistant-history-confirm', function() {
				module.deleteConversation(cbj(this).closest('.cb-assistant-history-row').attr('data-reference'));
			});

			panel.on('click', '.cb-assistant-latest', function() {
				module.jumpToSteps();
			});

			// BOUND DIRECTLY, NOT DELEGATED. `scroll` does not bubble, and jQuery does not synthesise
			// bubbling for it the way it does for focus - so `panel.on('scroll', '.cb-...', …)` is
			// dead code, and the button that is supposed to appear when the admin scrolls up would
			// only have appeared when the next journal event happened to arrive. The transcript
			// exists at init, so there is nothing to delegate for.
			panel.find('.cb-assistant-transcript').on('scroll', function() {
				module.rememberScrollPosition();
			});

			panel.on('click', '.cb-assistant-stop, .cb-assistant-stop-compose', function() {
				module.stop();
			});

			// Delegated for the same reason as the step links: the row does not exist at init.
			panel.on('click', '.cb-assistant-step-prompt', function() {
				const input = panel.find('.cb-assistant-input');
				input.val(cbj(this).attr('data-prompt'));
				module.fitComposer();
				input.trigger('focus');
				module.scrollToEnd();
			});

			panel.on('input', '.cb-assistant-input', function() {
				module.fitComposer();
			});

			panel.on('submit', '.cb-assistant-composer', function(event) {
				event.preventDefault();
				module.send();
			});

			// The steps' "+ N more" and the pill open the whole list
			panel.on('click', '.cb-assistant-steps-more', function() {
				cbj(this).closest('.cb-assistant-steps').addClass('cb-assistant-steps-all');
				cbj(this).remove();
			});

			// Enter sends, Shift+Enter breaks the line. The composer is two rows high and most
			// messages are one sentence, so the newline is the rarer intent.
			panel.on('keydown', '.cb-assistant-input', function(event) {
				if (event.key === 'Enter' && !event.shiftKey) {
					event.preventDefault();
					module.send();
				}
			});

			// Proposals on the form: Accept and Undo in the field's frame
			cbj(document).on('click.cbAssistant', '.cb-assistant-proposal-accept', function() {
				page.accept(cbj(this).closest('[data-cb-assistant-proposed]').attr('data-cb-assistant-proposed'), getTemplate('pending'));
				module.updateProposalButtons();
			});

			cbj(document).on('click.cbAssistant', '.cb-assistant-proposal-undo', function() {
				page.undo(cbj(this).closest('[data-cb-assistant-proposed]').attr('data-cb-assistant-proposed'), getTemplate('pending'));
				module.updateProposalButtons();
			});


			// A turn that was still running when the page was left carries on server-side (the
			// endpoint sets ignore_user_abort), so pick the trail back up rather than showing a
			// conversation that appears to have stopped mid-sentence.
			if (state.reference && state.running) {

				module.setBusy(true);

				// NOT awaiting a reply, whatever setBusy assumed. That flag means "a sendMessage of
				// THIS page is in flight and will deliver the answer", and here the request belongs to
				// the page that was reloaded away. Left set, the poll's stop condition could never come
				// true: the spinner ran for ever and the answer never arrived.
				state.awaitingReply = false;

				module.startPolling();

			}

		},

		/**
		 * @param {boolean} open
		 * @param {boolean} remember Persist the choice (a click) or not (restoring one)
		 */
		setOpen: function(open, remember) {

			const panel = cbj('.cb-assistant');

			const was = panel.hasClass('cb-assistant-is-open');

			panel.toggleClass('cb-assistant-is-open', open);
			panel.find('.cb-assistant-toggle').attr('aria-expanded', open ? 'true' : 'false');
			cbj('body').toggleClass('cb-assistant-open', open);

			if (open) {
				panel.find('.cb-assistant-badge').prop('hidden', true).text('');
				module.updateSees();
				panel.find('.cb-assistant-input, .cb-assistant-connect-key').first().trigger('focus');
				module.scrollToEnd();
			}

			if (open !== was) {
				emit(panel, open ? 'cbx:assistant-open' : 'cbx:assistant-close');
			}

			if (remember) {
				try {
					localStorage.setItem(getLayoutKey(), open ? 'yes' : 'no');
				}
				catch (e) {
					// A browser refusing storage is not a reason to refuse the panel.
				}
			}

		},

		/**
		 * Opens the panel with a message in the box, not sent. What the admin was typing stays, above it.
		 *
		 * @param {string} text
		 */
		offerMessage: function(text) {

			module.setHistoryOpen(false);
			module.setOpen(true, true);

			const input = cbj('.cb-assistant .cb-assistant-input');
			const typed = String(input.val() || '').trim();

			if (!typed.includes(text)) {
				input.val(typed === '' ? text : typed + '\n\n' + text);
			}

			module.fitComposer();
			input.trigger('focus');

		},

		/**
		 * @returns {boolean}
		 */
		getStoredOpen: function() {

			try {
				return localStorage.getItem(getLayoutKey()) === 'yes';
			}
			catch (e) {
				return false;
			}

		},

		/**
		 * Opens the builder on the storefront in a new tab, at the product whose form is open here.
		 *
		 * The tab is opened before the link is asked for: after an answer from the server a browser takes it for a
		 * popup and blocks it.
		 *
		 * @param {jQuery} button
		 * @param {number} [openProductId] Another product
		 */
		openBuilder: async function(button, openProductId) {

			const here = module.readAddress(window.location.href);
			const productId = openProductId || ((here?.controller === 'adminproducts') ? (here.params.id || '') : '');
			const tab = window.open('', '_blank');

			button.prop('disabled', true).attr('aria-busy', 'true');

			try {

				const response = await server.request('adminassistant', 'createBuilderLink', {productId: productId});

				if (!response.ok) {
					throw new Error(response.errors.join(' '));
				}

				if (tab) {
					tab.opener = null;
					tab.location.href = response.data.url;
				}
				else {
					window.location.href = response.data.url;
				}

			}
			catch (e) {
				tab?.close();
				module.renderError(e.message || state.labels.labelError);
			}
			finally {
				button.prop('disabled', false).removeAttr('aria-busy');
			}

		},

		/**
		 * @param {boolean} on
		 */
		setFollowAlong: function(on) {

			state.followAlong = on;
			// configbox/assistantapp reads it here
			cbj('.cb-assistant').attr('data-follow-along', on ? '1' : '0');

			const button = cbj('.cb-assistant-follow');

			button.attr('aria-pressed', on ? 'true' : 'false');
			button.toggleClass('cb-assistant-follow-on', on);
			button.text(on ? button.attr('data-label-on') : button.attr('data-label-off'));
			cbj('.cb-assistant-app-follow').prop('checked', on);

			const text = cbj('.cb-assistant-follow-text');
			text.text(on ? text.attr('data-label-on') : text.attr('data-label-off'));

		},

		/**
		 * Sends the composer's contents as the next message.
		 *
		 * @param {string} [given] A message from a button (a suggestion, Continue, Try again) instead of the box's
		 * @param {string} [model] Another model for this message only ("Ask Google Gemini instead")
		 */
		send: async function(given, model) {

			if (state.running) {
				return;
			}

			const panel = cbj('.cb-assistant');
			const input = panel.find('.cb-assistant-input');
			const fromBox = (typeof given !== 'string');
			const text = (fromBox ? (input.val() || '') : given).trim();
			const attachments = fromBox ? module.readyAttachments() : [];

			// An image on its own is a message ("use this for the desk"); nothing at all is not.
			if (text === '' && attachments.length === 0) {
				return;
			}

			// An image still on its way up is not part of the message yet. Sending without it would
			// quietly drop what the admin just added, so the send waits - the button says so by being
			// disabled until the upload lands.
			if (module.isUploading()) {
				return;
			}

			if (fromBox) {
				input.val('');
				module.fitComposer();
			}

			state.lastText = text;
			cbj('.cb-assistant-next').remove();

			module.addMessage('user', text, module.escape(text) + module.attachmentsHtml(attachments), attachments);

			if (fromBox) {
				module.clearPending();
			}

			const steps = module.openStepsBlock();

			// AFTER the steps block, not before. renderMessage() scrolls when it appends the bubble,
			// and then the empty block appended under it pushed the admin's own words back off the
			// bottom - so sending a message looked like nothing had happened. Forced, because this is
			// the admin's own action: wherever they had scrolled to, they want to see what they sent.
			module.scrollToEnd(true);

			module.setBusy(true);

			// The reference has to exist BEFORE the long request starts, because the trail is polled
			// by it. Only the first message of a conversation pays for this, and it costs one cheap
			// round trip. A failure here is not fatal: the turn still runs, the trail just arrives at
			// the end instead of live.
			if (!state.reference) {

				try {
					const opened = await server.request('adminassistant', 'startConversation', {
						screen: panel.attr('data-screen') || '',
					});

					if (opened.ok && opened.data.reference) {

						state.reference = opened.data.reference;

						// WRITTEN DOWN AT ONCE. Everything the resumed panel does is addressed by this
						// reference, and the only other place that persists is the end of the turn -
						// so a reload during the very turn that opened the conversation found no
						// reference in storage, restored nothing, and left the work running unwatched.
						module.persist();

						// The admin may already have pressed Stop while this was in flight.
						module.sendStop();

					}
				}
				catch (e) {
					// Fall through; sendMessage will make the conversation itself.
				}

			}

			module.startPolling();

			const place = JSON.stringify(host?.getPlace() ?? {});
			host?.onSend();

			// What the admin looks at, read now: the model explains it, points at its parts and fills its fields
			const context = (host || !state.sendScreen) ? {} : page.readScreen();

			emit(panel, 'cbx:assistant-send', {text: text, context: context});

			server.request('adminassistant', 'sendMessage', {
				messages: JSON.stringify(state.messages),
				reference: state.reference,
				place: place,
				screen: panel.attr('data-screen') || '',
				context: JSON.stringify(context),
				model: model || '',
			})
				.then(function(response) {

					module.stopPolling();

					// The endpoint answers in the migrated shape, so the status IS the outcome and
					// `ok` is the only thing worth reading. Never `data.success` - on this shape the
					// field does not exist, and treating a missing field as false turns every
					// successful build into a reported failure.
					if (!response.ok) {
						module.finishTurn(steps);
						module.renderFailure(response);
						return;
					}

					const data = response.data;

					state.reference = data.reference || state.reference;
					state.stopWanted = false;

					// One last read: the poll runs on a timer, so the final few events almost always
					// land after its last tick and before this resolves.
					module.applyEvents(data.events || []);
					module.finishTurn(steps, data.durationMs);

					if (data.reply && !data.stoppedEarly) {
						module.addMessage('assistant', data.reply, data.replyHtml || module.escape(data.reply));
					}

					if (data.stoppedEarly) {
						module.renderPaused(data.replyHtml || module.escape(data.reply || ''), data.reply || '');
					}

					module.afterAnswer(steps, data);

					module.persist();

				})
				.catch(function(error) {
					module.stopPolling();
					module.finishTurn(steps);
					module.renderError(error.message);
				})
				.then(function() {
					module.setBusy(false);
				});

		},

		/**
		 * Grows the composer to fit what is in it.
		 *
		 * Two rows is right for the one-sentence messages this mostly takes, and wrong for the one the
		 * Restore affordance writes - which names a product and a snapshot file and runs to three
		 * lines. Being asked to approve something destructive that you can only see two thirds of is
		 * not a thing to ship, and a permanently taller composer would spend the room on every message
		 * to fix one.
		 *
		 * The CEILING IS THE STYLESHEET'S (max-height on .cb-assistant-input), not a number here: one
		 * owner for it, and it stays in the file that knows the panel's sizing.
		 */
		fitComposer: function() {

			const input = cbj('.cb-assistant-input');

			if (input.length === 0) {
				return;
			}

			const element = input.get(0);

			// Back to the natural height first, or this can only ever grow: scrollHeight of an
			// already-tall box is its own height, so each call would keep the previous value.
			element.style.height = 'auto';
			element.style.height = element.scrollHeight + 'px';

		},

		/**
		 * Asks the running turn to stop.
		 *
		 * The turn is executing in another request, which reads the ask between rounds - so this
		 * cannot be instant, and the button says so rather than looking broken for the ten or thirty
		 * seconds the current model call still needs. The turn then ends the ordinary way, with a
		 * reply listing what it managed to build.
		 */
		stop: function() {

			if (!state.running) {
				return;
			}

			const button = cbj('.cb-assistant-stop');

			button.prop('disabled', true).find('span').text(button.attr('data-label-stopping'));
			cbj('.cb-assistant-stop-compose').prop('disabled', true);

			// REMEMBERED, NOT DROPPED. The busy strip goes up the instant a turn starts, but on the
			// first message of a conversation the reference the stop is ADDRESSED to only exists once
			// startConversation answers - a round trip later. A click in that window used to return
			// here and do nothing at all, with a button that had looked live. Now the intent is kept
			// and sendMessage fires it as soon as it has somewhere to send it.
			state.stopWanted = true;

			module.sendStop();

		},

		/**
		 * Sends a remembered stop, if there is one and there is now a reference for it.
		 */
		sendStop: function() {

			if (!state.stopWanted || !state.reference) {
				return;
			}

			state.stopWanted = false;

			server.request('adminassistant', 'stopTurn', {reference: state.reference})
				.catch(function() {
					// Nothing to do about it here: if the ask did not land, the turn finishes as it
					// would have, and the button is back the next time one starts.
				});

		},

		/**
		 * Re-reads the activity trail. Runs on a timer while a turn is in flight.
		 */
		poll: function() {

			if (!state.reference) {
				return;
			}

			server.request('adminassistant', 'getActivity', {
				reference: state.reference,
				sinceId: state.lastEventId,
			})
				.then(function(response) {

					if (!response.ok) {
						return;
					}

					module.applyEvents(response.data.events || []);
					module.updateLive(response.data);

					// The server is the authority on whether the work is finished - the browser may
					// have been away while it ran, and if it was, this is where the turn ends.
					if (state.running && response.data.running === false && !state.awaitingReply) {
						module.finishResumedTurn(response.data);
					}

				})
				.catch(function() {
					// A dropped poll is not worth telling anybody about; the next tick retries and
					// the final read after the POST catches anything missed.
				});

		},

		/**
		 * Ends a turn this page did not start - the one a reload left running.
		 *
		 * The ordinary ending lives in sendMessage's promise, and that promise died with the page that
		 * made it: nothing cleared the busy state, nothing collapsed the steps block, and the reply had
		 * nobody to deliver it to. This is the same ending, driven by the poll, with the answer read
		 * from the journal instead of from a response.
		 *
		 * @param {Object} data The poll payload - running, plus the finished turn's reply
		 */
		finishResumedTurn: function(data) {

			module.stopPolling();
			const steps = cbj('.cb-assistant-steps').last();
			module.finishTurn(steps, data.durationMs);

			if (data.reply) {
				module.addMessage('assistant', data.reply, data.replyHtml || module.escape(data.reply));
			}

			module.afterAnswer(steps, data);

			state.stopWanted = false;

			module.setBusy(false);
			module.scrollToEnd();
			module.persist();

		},

		startPolling: function() {

			module.stopPolling();
			state.pollTimer = window.setInterval(module.poll, pollInterval);

		},

		stopPolling: function() {

			if (state.pollTimer) {
				window.clearInterval(state.pollTimer);
				state.pollTimer = null;
			}

		},

		/**
		 * Renders trail rows that have not been seen yet, and follows any navigation among them.
		 *
		 * @param {Array} events
		 */
		applyEvents: function(events) {

			events.forEach(function(event) {

				if (event.id <= state.lastEventId) {
					return;
				}

				state.lastEventId = event.id;

				module.renderStep(event);
				module.applyPageEvent(event, state.running);

				if (state.running && (event.type === 'scroll' || event.type === 'refresh')) {
					cbrequire(['configbox/assistantapp'], function(assistantApp) {
						assistantApp.showStep(event);
					});
					return;
				}

				// Into the builder on the storefront, or back
				if (event.type === 'navigate' && event.leaves) {
					if (state.running && state.followAlong) {
						window.location.href = event.url;
					}
					return;
				}

				if (host) {
					if (state.running) {
						host.onEvent(event);
					}
					return;
				}

				if (event.type === 'navigate' && state.followAlong) {

					// The tree first: opening the branch is what makes the record the middle is about
					// to load findable in the menu beside it. A product-tree navigation carries only
					// this and no url - the tree IS the destination.
					if (event.tree) {
						module.openTreeBranch(event.tree);
					}

					if (event.url) {
						module.navigate(event.url);
					}

				}

			});

			if (events.length) {
				module.updateStepCount();
				module.scrollToEnd();
			}

		},

		/**
		 * What a step does beyond its row: a part outlined, values proposed in the form (both only while the turn
		 * runs - a conversation brought back later does not change the form again), a draft card.
		 *
		 * @param {Object} event
		 * @param {boolean} live
		 */
		applyPageEvent: function(event, live) {

			if (!event.data || host) {
				return;
			}

			if (event.type === 'point' && live) {
				page.point(event.data.part, getTemplate('pointed'));
			}

			if (event.type === 'propose' && live) {
				const count = page.propose(event.data.proposals, {frame: getTemplate('frame'), was: getTemplate('was'), pending: getTemplate('pending')});
				if (count) {
					module.renderProposalButtons();
				}
			}

			if (event.type === 'draft') {
				state.drafts[event.id] = event.data;
				module.renderDraft(event);
				// Asked from inside the open editor dialog: the draft lands there at once (unsaved, with its banner)
				if (live && document.querySelector(`.cb-sa-legal-dialog.show[data-legal-text="${CSS.escape(String(event.data.text || ''))}"]`)) {
					const insert = cbj(`.cb-assistant-draft[data-event="${event.id}"] .cb-assistant-draft-insert`).first();
					module.insertDraft(event.id, insert);
				}
			}

		},

		/**
		 * The live line of the running turn: what it does right now, and for how long.
		 *
		 * @param {Object} data getActivity's answer
		 */
		updateLive: function(data) {

			const block = cbj('.cb-assistant-steps-running').last();

			if (!block.length || !data.running) {
				return;
			}

			if (data.now) {
				block.find('.cb-assistant-now').text(data.now);
			}

			// The server knows when the turn began; a reloaded page picks the clock up from there
			if (data.elapsedMs) {
				state.turnStarted = Date.now() - data.elapsedMs;
			}

		},

		startTimer: function() {

			module.stopTimer();

			if (!state.turnStarted) {
				state.turnStarted = Date.now();
			}

			const tick = function() {
				cbj('.cb-assistant-steps-running .cb-assistant-timer').last().text(formatClock(Date.now() - state.turnStarted));
				module.updatePeek();
			};

			tick();
			state.timer = window.setInterval(tick, 1000);

		},

		stopTimer: function() {
			if (state.timer) {
				window.clearInterval(state.timer);
				state.timer = null;
			}
			module.updatePeek();
		},

		/**
		 * The folded sheet's one line: what the running turn does now and for how long, or nothing when it is done.
		 */
		updatePeek: function() {
			const running = cbj('.cb-assistant-steps-running').last();
			const now = running.length ? [running.find('.cb-assistant-now').text(), running.find('.cb-assistant-timer').text()].filter(Boolean).join(' · ') : '';
			cbj('.cb-assistant-peek-now').text(now);
			cbj('.cb-assistant').toggleClass('cb-assistant-peek-live', now !== '');
		},

		/**
		 * Folds the builder's sheet down to its header line, or pulls it up again.
		 *
		 * @param {boolean} folded
		 */
		setPeeked: function(folded) {
			const panel = cbj('.cb-assistant');
			const grip = panel.find('.cb-assistant-grip');
			panel.toggleClass('cb-assistant-peeked', folded);
			grip.attr({'aria-expanded': folded ? 'false' : 'true', 'aria-label': grip.attr(folded ? 'data-label-unfold' : 'data-label-fold')});
			module.updatePeek();
			emit(panel, 'cbx:assistant-peek', {folded: folded});
		},

		/**
		 * Reads an address of this back office the way the platform writes it (configbox/backofficeaddress, with the form
		 * the panel carries in data-cb-backoffice-address).
		 *
		 * @param {String} href
		 * @returns {{params: Object, controller: String, focus: String, part: String}|null} null for an address outside
		 */
		readAddress: function(href) {
			const form = address.getFormOf(document.querySelector('.cb-assistant'), window.location.href);
			return address.read(href, form, window.location.href);
		},

		/**
		 * Whether a link leads into this back office's ConfigBox screens - same site, the back office's entry point, a
		 * ConfigBox screen - so it can open as a subview.
		 *
		 * @param {String} href
		 * @returns {Boolean}
		 */
		isBackOfficeLink: function(href) {
			return module.readAddress(href) !== null;
		},

		/**
		 * The part a link of an answer points at: "#cb-part-p3", or an address in this back office ending in that
		 * fragment (models sometimes put the screen's address in front, and an admin's copied link has it too).
		 *
		 * @param {String} href
		 * @returns {String} The part's id, '' when the link is no "Show me"
		 */
		getLinkedPart: function(href) {
			const read = module.readAddress(href);
			return read?.part ?? '';
		},

		/**
		 * Whether an address is the screen the admin has in front of them: same screen and record, whatever the
		 * address says besides (a group to open, a field to point at, a fragment, Magento's secret key).
		 *
		 * @param {String} url
		 * @returns {Boolean}
		 */
		isCurrentScreen: function(url) {

			const target = module.readAddress(url);
			const here = module.readAddress(window.location.href);

			if (target === null || here === null) {
				return false;
			}

			const view = String(document.querySelector('.configbox-ajax-target [data-view-id]')?.dataset.viewId ?? '');

			// The back office's own start page has no controller: it is whatever view is shown
			const controllerOf = (read) => read.controller || view;

			return ['task', 'id', 'product_id', 'article'].every((key) => (target.params[key] || '') === (here.params[key] || ''))
				&& controllerOf(target) === controllerOf(here);

		},

		/**
		 * "Show me": outlines a part of the screen. A part of another screen (the answer was about the screen the admin
		 * has since left) opens that screen first; part ids are given in the order of the screen, so they hold again.
		 *
		 * @param {String} part The part's id (data-cb-part)
		 * @param {String} screenUrl The screen the part belongs to; '' for the one shown
		 */
		showPart: function(part, screenUrl) {

			const pointHere = function() {
				page.readScreen();
				page.point(part, getTemplate('pointed'));
			};

			const url = String(screenUrl || '').replace(/#.*$/, '');

			if (url === '' || host || module.isCurrentScreen(url) || !module.isBackOfficeLink(url)) {
				pointHere();
				return;
			}

			// A screen draws parts of itself after it is shown (the dashboard's Commerce figures render once their script ran,
			// replacing what was outlined): for a few seconds, outline the part again whenever it is not.
			module.navigate(url, function() {
				let tries = 0;
				const attempt = function() {
					const element = document.querySelector(`.configbox-ajax-target [data-cb-part="${CSS.escape(part)}"]`);
					if (!element) {
						page.readScreen();
					}
					if (!element?.classList.contains('cb-assistant-pointed')) {
						page.point(part, getTemplate('pointed'));
					}
					if (++tries < 12) {
						window.setTimeout(attempt, 250);
					}
				};
				attempt();
			});

		},

		/**
		 * Puts the address of the screen shown into every "Show me" (#cb-part-…) link of an answer, so that the link
		 * still finds its part after the admin moved on to another screen. Done before the answer is kept, so a
		 * restored conversation keeps it too.
		 *
		 * @param {String} html
		 * @returns {String}
		 */
		stampPartLinks: function(html) {

			if (host || String(html).indexOf('#cb-part-') === -1) {
				return html;
			}

			const box = document.createElement('div');
			box.innerHTML = html;
			box.querySelectorAll('a.cb-model-link[href^="#cb-part-"]:not([data-cb-screen-url])').forEach(function(link) {
				link.dataset.cbScreenUrl = window.location.href.replace(/#.*$/, '');
			});

			return box.innerHTML;

		},

		/**
		 * Loads a back-office screen into the admin's content area, leaving the panel alone.
		 *
		 * @param {String} url
		 * @param {Function=} done Called once the screen is there (not for a page load)
		 */
		navigate: function(url, done) {

			if (!url) {
				return;
			}

			if (host) {
				host.navigate(url);
				return;
			}

			// Leads out of the back office, into the shop
			if (/openBuilder/.test(url)) {
				window.location.href = url;
				return;
			}

			cbrequire(['kenedo'], function(kenedo) {
				try {
					kenedo.loadSubview(url, undefined, function() {
						// A new screen starts at its top, as a page load would - unless it points at one of its fields,
						// which scrolls there itself. Left as it was, a long screen left at its bottom showed the new one's
						// end, and the link seemed to do nothing.
						if ((module.readAddress(url)?.focus ?? '') === '') {
							window.scrollTo({top: 0});
						}
						if (typeof done === 'function') {
							done();
						}
					});
				}
				catch (e) {
					// A screen that cannot be loaded as a subview is still reachable the ordinary way,
					// and a broken navigation must not take the conversation down with it.
					window.location.href = url;
				}
			});

		},

		/**
		 * Shows a branch of the product tree in the LEFT-HAND MENU, where the tree actually lives.
		 *
		 * Two halves, and both are needed. The menu section has to be open, because a branch expanded
		 * inside a collapsed "Products" is a change nobody can see; and the tree has to be re-read,
		 * because it was rendered when the page loaded and knows nothing of what the assistant has
		 * built since. Re-reading is also the whole of what a refresh is, which is why the assistant
		 * can ask for one with no branch at all.
		 *
		 * @param {{productId: Number, open: Object, activeType: String, activeId: Number}} tree
		 */
		openTreeBranch: function(tree) {

			// addClass, not a click: the menu's own handler TOGGLES, so synthesising a click on an
			// already-open section would close it.
			const section = cbj('.view-adminmainmenu .item-adminproducttree');

			section.children('.trigger-toggle-sub-items').addClass('opened');
			section.children('.cb-menu-subitems').addClass('opened');

			// An empty `open` means "read the tree again and leave what is open alone" - the refresh
			// the assistant calls after adding or deleting records.
			const named = tree.open
				&& ((tree.open.products || []).length || (tree.open.pages || []).length || (tree.open.questions || []).length);

			cbrequire(['configbox/productTree'], function(productTree) {
				productTree.reloadTree(named ? tree.open : null, tree.activeType, tree.activeId);
			});

		},

		toggleHistory: function() {
			module.setHistoryOpen(cbj('.cb-assistant-history-panel').prop('hidden'));
		},

		/**
		 * @param {boolean} open
		 */
		setHistoryOpen: function(open) {

			const panel = cbj('.cb-assistant');

			panel.find('.cb-assistant-history-panel').prop('hidden', !open);
			panel.find('.cb-assistant-history').attr('aria-expanded', open ? 'true' : 'false');
			panel.toggleClass('cb-assistant-history-open', open);

			if (open) {

				// Every visit starts from the whole list; a search left over from last time would read
				// as conversations having gone missing.
				panel.find('.cb-assistant-history-query').val('');
				module.loadHistory();

				// The admin just asked for the list, so the caret belongs in its search box.
				panel.find('.cb-assistant-history-query').trigger('focus');

			}

		},

		/**
		 * Re-reads the list every time it is opened, rather than caching it: another tab, another
		 * machine and the assistant's own work all change what is in it, and it is one small request.
		 */
		loadHistory: function() {

			const list = cbj('.cb-assistant-history-list');
			const note = cbj('.cb-assistant-history-note');
			const query = (cbj('.cb-assistant-history-query').val() || '').trim();

			// Typing ahead fires several requests, and they need not come back in order. Only the
			// answer to the newest one is drawn - an older, slower answer would otherwise put back a
			// list the admin has already narrowed.
			const sequence = ++state.historySeq;

			list.attr('aria-busy', 'true');

			server.request('adminassistant', 'listConversations', {search: query})
				.then(function(response) {

					if (sequence !== state.historySeq) {
						return;
					}

					list.attr('aria-busy', 'false').empty();

					if (!response.ok) {
						module.renderError(response.errors.join(' ') || state.labels.labelError);
						return;
					}

					const conversations = response.data.conversations || [];

					if (conversations.length === 0) {
						list.append(cbj('<li class="cb-assistant-history-empty"></li>')
							.text(query !== '' ? state.labels.labelNoMatches : state.labels.labelNoConversations));
					}

					conversations.forEach(function(conversation) {
						list.append(module.renderHistoryRow(conversation));
					});

					// These expire - the assistant's conversations are deleted a fixed number of days
					// after their last message - so a way back with a deadline says when.
					const days = parseInt(response.data.retentionDays, 10) || 0;

					note.prop('hidden', days <= 0)
						.text(days > 0 ? state.labels.labelRetention.replace('%s', days) : '');

				})
				.catch(function(error) {
					list.attr('aria-busy', 'false');
					module.renderError(error.message);
				});

		},

		/**
		 * @param {Object} conversation
		 * @returns {jQuery}
		 */
		renderHistoryRow: function(conversation) {

			const row = cbj('<li class="cb-assistant-history-row"></li>')
				.attr('data-reference', conversation.reference);

			if (conversation.reference === state.reference) {
				row.addClass('cb-assistant-history-current');
			}

			const open = cbj('<button type="button" class="cb-assistant-history-resume"></button>');

			open.append(cbj('<span class="cb-assistant-history-opener"></span>').text(conversation.opener || conversation.reference));

			const turns = (conversation.turns === 1) ? state.labels.labelTurn : state.labels.labelTurns;
			const meta = [module.formatWhen(conversation.updatedAt), conversation.turns + ' ' + turns];

			if (conversation.running) {
				meta.push(state.labels.labelRunning);
				row.addClass('cb-assistant-history-running');
			}

			// filter(Boolean): updated_at is nullable, and formatWhen answers an unreadable stamp with
			// an empty string - joined unfiltered that reads as a stray separator before the count.
			open.append(cbj('<span class="cb-assistant-history-meta"></span>').text(meta.filter(Boolean).join(' · ')));

			row.append(open);

			row.append(cbj('<button type="button" class="cb-assistant-history-delete"></button>')
				.attr('title', state.labels.labelDelete)
				.attr('aria-label', state.labels.labelDelete)
				.html(icon('trash')));

			row.append(cbj('<span class="cb-assistant-history-ask"></span>')
				.append(cbj('<span></span>').text(state.labels.labelConfirmDelete))
				.append(cbj('<button type="button" class="cb-assistant-history-confirm"></button>').text(state.labels.labelDelete))
				.append(cbj('<button type="button" class="cb-assistant-history-keep"></button>').text(state.labels.labelCancel)));

			return row;

		},

		/**
		 * A date the admin reads at a glance. Times come from the server as UTC-free "Y-m-d H:i:s",
		 * which Safari refuses to parse with a bare Date(); the pieces are handed over explicitly.
		 *
		 * @param {String} stamp
		 * @returns {String}
		 */
		formatWhen: function(stamp) {

			const parts = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(stamp || '');

			if (!parts) {
				return '';
			}

			const when = new Date(+parts[1], +parts[2] - 1, +parts[3], +parts[4], +parts[5]);
			const today = new Date();
			const sameDay = when.toDateString() === today.toDateString();

			// In the back office's language, not the browser's: an en-GB admin reads 14:05, not 2:05 PM
			const locale = [cbj('.cb-assistant').attr('data-locale') || document.documentElement.lang || undefined].filter(Boolean);
			const time = {hour: '2-digit', minute: '2-digit'};

			try {
				return sameDay
					? when.toLocaleTimeString(locale, time)
					: when.toLocaleDateString(locale, {day: 'numeric', month: 'short'}) + ' ' + when.toLocaleTimeString(locale, time);
			}
			catch (e) {
				// A tag the browser does not know
				return sameDay
					? when.toLocaleTimeString([], time)
					: when.toLocaleDateString([], {day: 'numeric', month: 'short'}) + ' ' + when.toLocaleTimeString([], time);
			}

		},

		/**
		 * Puts a conversation from the journal back on the screen, transcript, trail and all.
		 *
		 * THE POINT OF THE WHOLE FEATURE. sessionStorage lives exactly as long as the tab, so a
		 * logout, a browser restart or a second window used to end a build's thread for good - while
		 * the journal held every word of it. What comes back is rebuilt from that journal rather than
		 * from anything the browser kept, which is why it survives all three.
		 *
		 * @param {String} reference
		 */
		resumeConversation: function(reference) {

			if (!reference || state.running) {
				return;
			}

			server.request('adminassistant', 'loadConversation', {reference: reference})
				.then(function(response) {

					if (!response.ok) {
						module.renderError(response.errors.join(' ') || state.labels.labelError);
						module.loadHistory();
						return;
					}

					module.stopPolling();

					state.reference = response.data.reference;
					state.messages = [];
					state.bubbles = [];
					state.lastEventId = 0;
					state.followingTail = true;

					cbj('.cb-assistant-transcript').empty();

					// ONE LOOP over the turns, because messages and bubbles are index-aligned by
					// contract - addMessage() exists so nothing can push to one and forget the other.
					(response.data.turns || []).forEach(function(turn) {

						if (turn.message) {

							const parts = module.splitUploadLines(turn.message);

							// The CONTENT keeps its upload lines - they are how the model finds an
							// image's id on the next turn - while the bubble shows them as images.
							module.addMessage('user', turn.message, module.escape(parts.text) + module.attachmentsHtml(parts.attachments));

						}

						const block = module.openStepsBlock();

						(turn.events || []).forEach(function(event) {
							state.lastEventId = Math.max(state.lastEventId, event.id);
							module.renderStep(event);
							module.applyPageEvent(event, false);
						});

						if (turn.running) {
							return;
						}

						module.finishTurn(block, turn.durationMs);

						if (turn.reply) {
							module.addMessage('assistant', turn.reply, turn.replyHtml || module.escape(turn.reply));
						}

					});

					module.setHistoryOpen(false);
					module.scrollToEnd(true);

					// A conversation whose last turn is still working resumes INTO its busy state and
					// waits for the ending, exactly as a reloaded page does.
					if (response.data.running) {
						module.setBusy(true);
						state.awaitingReply = false;
						module.startPolling();
					}
					else {
						module.persist();
					}

				})
				.catch(function(error) {
					module.renderError(error.message);
				});

		},

		/**
		 * @param {String} reference
		 */
		deleteConversation: function(reference) {

			server.request('adminassistant', 'deleteConversation', {reference: reference})
				.then(function(response) {

					if (!response.ok) {
						module.renderError(response.errors.join(' ') || state.labels.labelError);
					}

					// The one being deleted may be the one on screen, in which case what is left is a
					// transcript with nothing behind it - so the panel starts a fresh conversation
					// rather than holding a reference the server has forgotten.
					if (response.ok && reference === state.reference) {
						module.startFresh();
					}

					module.loadHistory();

				})
				.catch(function(error) {
					module.renderError(error.message);
				});

		},

		/**
		 * Opens the collapsible block that this turn's steps go into.
		 *
		 * @returns {jQuery}
		 */
		openStepsBlock: function() {

			const block = fromTemplate('steps');

			block.on('click', '.cb-assistant-steps-summary', function() {
				const open = !block.hasClass('cb-assistant-steps-collapsed');
				block.toggleClass('cb-assistant-steps-collapsed', open);
				block.toggleClass('cb-assistant-steps-all', !open);
				cbj(this).attr('aria-expanded', open ? 'false' : 'true');
			});

			// Hidden, not removed: its suggestions are offered again as "Next" after each answer
			cbj('.cb-assistant-intro').prop('hidden', true);
			cbj('.cb-assistant-transcript').append(block);

			// ONE follow-along line with Stop, moved into the turn that runs - tests and stores find it by its class
			const status = cbj('.cb-assistant .cb-assistant-status');
			block.append(status);

			return block;

		},

		/**
		 * @param {jQuery} block
		 */
		/**
		 * @param {jQuery} block
		 * @param {number} [durationMs] How long the turn took, from the server
		 */
		finishTurn: function(block, durationMs) {

			const wasRunning = block.hasClass('cb-assistant-steps-running');

			block.removeClass('cb-assistant-steps-running');

			if (durationMs || (wasRunning && state.turnStarted)) {
				block.attr('data-duration', durationMs || (Date.now() - state.turnStarted));
			}

			// The follow-along line goes back where it waits for the next turn
			cbj('.cb-assistant .cb-assistant-status-home').append(block.find('.cb-assistant-status'));

			// Finished work collapses itself into the pill ("7 steps · 18 s"): the interesting thing once a
			// turn is over is the answer, not forty rows of tool calls - and they stay one click away.
			block.addClass('cb-assistant-steps-collapsed').removeClass('cb-assistant-steps-all');
			block.find('.cb-assistant-steps-summary').attr('aria-expanded', 'false');
			block.find('.cb-assistant-steps-more').remove();
			block.toggleClass('cb-assistant-steps-empty', block.find('.cb-assistant-step').length === 0);

			module.stopTimer();
			state.turnStarted = 0;

			module.updateStepCount();
			module.renderChanges(block);

		},

		updateStepCount: function() {

			cbj('.cb-assistant-steps').each(function() {

				const block = cbj(this);
				const rows = block.find('.cb-assistant-step');
				const count = rows.length;
				const duration = parseInt(block.attr('data-duration'), 10) || 0;

				const pill = (count === 1 && state.labels.labelPillOne) ? state.labels.labelPillOne : state.labels.labelPill;
				block.find('.cb-assistant-steps-count').text(duration
					? pill.replace('%1$s', count).replace('%2$s', formatDuration(duration))
					: pill.replace('%1$s', count).replace(' · %2$s', '').replace('%2$s', ''));

				// While it runs, the newest few; "+ N more" opens the rest
				if (block.hasClass('cb-assistant-steps-running') && !block.hasClass('cb-assistant-steps-all')) {
					rows.each(function(index) {
						this.classList.toggle('cb-assistant-step-older', index < count - visibleSteps);
					});
					const hidden = Math.max(0, count - visibleSteps);
					let more = block.find('.cb-assistant-steps-more');
					if (hidden && !more.length) {
						more = cbj('<button type="button" class="cb-assistant-link cb-assistant-steps-more"></button>');
						block.find('.cb-assistant-steps-list').before(more);
					}
					more.text(state.labels.labelMore.replace('%s', hidden)).prop('hidden', hidden === 0);
				}
				else {
					rows.removeClass('cb-assistant-step-older');
				}

			});

		},

		/**
		 * One row in the activity trail.
		 *
		 * @param {Object} event
		 */
		renderStep: function(event) {

			const block = cbj('.cb-assistant-steps').last();

			if (block.length === 0) {
				return;
			}

			if (event.type === 'record_written' && event.verb !== 'deleted') {
				const written = block.data('written') || [];
				written.push(event);
				block.data('written', written);
			}

			if (event.type === 'undo') {
				(block.data('written') || []).forEach((item) => { item.undone = true; });
				cbj('.cb-assistant-changes[data-turn="' + event.turnId + '"]').find('.cb-assistant-undo-all').remove();
				return;
			}

			block.find('.cb-assistant-steps-list').append(module.getStepRow(event));

			if (event.type === 'reasoning' && block.hasClass('cb-assistant-steps-running')) {
				// Its first sentence: up to the first . ! ? or : followed by a space (no lookbehind - the minified build is ES2016)
				const now = cbj('<div>').html(event.detailHtml || module.escape(event.detail)).text();
				block.find('.cb-assistant-now').text((now.match(/^[\s\S]*?[.!?:](?=\s)/) || [now])[0].slice(0, 200));
			}

		},

		/**
		 * One step as a row of a list: icon, what was done, and a link to it.
		 *
		 * @param {Object} event
		 * @returns {jQuery} An <li>
		 */
		getStepRow: function(event) {

			const row = cbj('<li class="cb-assistant-step"></li>').addClass('cb-assistant-step-' + event.type);

			if (event.outcome === 'error') {
				row.addClass('cb-assistant-step-failed');
			}

			row.append(cbj('<span class="cb-assistant-step-icon" aria-hidden="true"></span>').html(icon(module.iconFor(event))));

			const body = cbj('<span class="cb-assistant-step-body"></span>');

			if (event.type === 'reasoning') {

				// The model writes markdown here as readily as in a reply, so the server renders it
				// (this component never renders text in JavaScript) and the plain text is the
				// fallback for a row journaled before that existed.
				const said = cbj('<span class="cb-assistant-step-said"></span>');

				if (event.detailHtml) {
					said.html(event.detailHtml);
				}
				else {
					said.text(event.detail);
				}

				body.append(said);

			}
			else {

				const verb = module.verbFor(event);

				if (verb) {
					body.append(cbj('<span class="cb-assistant-step-verb"></span>').text(verb));
				}

				body.append(cbj('<span class="cb-assistant-step-what"></span>').text(event.label || event.detail || event.tool));

			}

			row.append(body);

			if (event.url && event.external) {
				// The store's website, read for a proposal: opens in a tab of its own
				row.append(cbj('<a class="cb-assistant-step-link" data-external="1" target="_blank" rel="noopener"></a>')
					.attr('href', event.url)
					.text(state.labels.labelShowShort));
			}
			else if (event.url) {
				row.append(cbj('<a class="cb-assistant-step-link"></a>')
					.attr('href', event.url)
					.text(state.labels.labelShowShort));
			}
			else if (event.type === 'point' && event.data?.part && !host) {
				row.append(cbj('<button type="button" class="cb-assistant-step-link"></button>')
					.text(state.labels.labelShowShort)
					.on('click', function() {
						page.point(event.data.part, getTemplate('pointed'));
					}));
			}
			else if (event.tree) {

				// A tree navigation has no url - it opens a branch of the menu. Without this the row
				// would be the one kind of navigation the admin cannot follow from the trail. The
				// event is captured rather than serialised into an attribute: the row is built here
				// and the handler can simply keep it.
				row.append(cbj('<button type="button" class="cb-assistant-step-link"></button>')
					.text(state.labels.labelShowShort)
					.on('click', function() {
						module.openTreeBranch(event.tree);
					}));

			}

			// FILLS THE COMPOSER, DOES NOT RESTORE. Putting a snapshot back is an exact-mode import:
			// it deletes every page, question and answer made since, and saved cart rows with them.
			// That is not a thing to hang on a one-click button in a trail the admin is skimming - so
			// this writes the request and leaves the sending, and the assistant's warning, to them.
			if (event.prompt) {
				row.append(cbj('<button type="button" class="cb-assistant-step-prompt"></button>')
					.attr('data-prompt', event.prompt)
					.text(state.labels.labelRestore));
			}

			return row;

		},

		/**
		 * @param {Object} event
		 * @returns {String}
		 */
		iconFor: function(event) {

			if (event.outcome === 'error') {
				return 'alert';
			}

			switch (event.type) {
				case 'reasoning':
					return 'sparkle';
				case 'navigate':
					return 'eye';
				case 'record_written':
					return (event.verb === 'deleted') ? 'trash' : 'pencil';
				case 'snapshot':
					return 'lock';
				case 'stop_requested':
				case 'stopped':
					return 'pause';
				case 'error':
					return 'alert';
				case 'point':
					return 'target';
				case 'propose':
					return 'pencil';
				case 'draft':
					return 'file';
				default:
					if (/verify|check|health/.test(event.tool || '')) {
						return 'check';
					}
					if (event.external || /website|get_entity|read/.test(event.tool || '')) {
						return 'eye';
					}
					return 'search';
			}

		},

		/**
		 * The human verb in front of a step. Translated strings come off the panel's data attributes;
		 * this component cannot translate in JavaScript.
		 *
		 * @param {Object} event
		 * @returns {String}
		 */
		verbFor: function(event) {

			if (event.type === 'navigate') {
				return state.labels.labelOpened;
			}

			if (event.type === 'record_written') {

				if (event.verb === 'created') {
					return state.labels.labelCreated;
				}

				if (event.verb === 'deleted') {
					return state.labels.labelDeleted;
				}

				return state.labels.labelUpdated;

			}

			// Read steps carry no verb: their label is already a sentence about what was read
			// ("Checked the product works"), and a verb in front of it reads as "CheckedChecked".
			return '';

		},

		/**
		 * Adds a message to the conversation and to the screen.
		 *
		 * ONE PLACE, because there are two records of the same thing and they have to stay in step:
		 * `messages` is what goes back to the model and holds plain text (the Messages API takes a
		 * role and a content and nothing else), while `bubbles` holds what the message LOOKS like and
		 * is what a reload re-renders from. Pushed apart, a dropped push in one of them would shift
		 * every bubble after it onto the wrong message.
		 *
		 * @param {String} role
		 * @param {String} content The plain text the model sees
		 * @param {String} html What to show
		 */
		addMessage: function(role, content, html, attachments) {

			const message = {role: role, content: content};

			// REFERENCES, NEVER THE BYTES. This array is persisted to sessionStorage and posted with
			// every message, and a single photo as base64 would overflow the one and bloat the other.
			// The server looks each id up in the caller's own uploads.
			if (attachments && attachments.length) {
				message.attachments = attachments.map(function(attachment) {
					return {id: attachment.id, name: attachment.name, width: attachment.width, height: attachment.height, bytes: attachment.bytes};
				});
			}

			if (role === 'assistant') {
				html = module.stampPartLinks(html);
			}

			state.messages.push(message);
			state.bubbles.push({role: role, html: html});

			module.renderMessage(role, html);

		},

		/**
		 * @param {String} role
		 * @param {String} html Already-safe markup
		 */
		renderMessage: function(role, html) {

			// Hidden, not removed: its suggestions are offered again as "Next" after each answer
			cbj('.cb-assistant-intro').prop('hidden', true);

			const message = cbj('<div class="cb-assistant-message"></div>')
				.addClass('cb-assistant-message-' + role)
				.append(cbj('<div class="cb-assistant-bubble"></div>').html(html));

			// The answer comes first, then what was changed (the card is drawn when the steps finish)
			const transcript = cbj('.cb-assistant-transcript');
			const changes = (role === 'assistant') ? transcript.children().last().filter('.cb-assistant-changes') : cbj();
			if (changes.length) {
				changes.before(message);
			}
			else {
				transcript.append(message);
			}

			if (role === 'assistant') {

				message.append(fromTemplate('meta'));

				// A long answer is folded; "Show the whole answer" unfolds it
				const bubble = message.find('.cb-assistant-bubble');
				if (bubble.prop('scrollHeight') > foldHeight * 1.3) {
					message.addClass('cb-assistant-message-folded');
					const unfold = fromTemplate('unfold');
					unfold.on('click', function() {
						message.removeClass('cb-assistant-message-folded');
						unfold.remove();
					});
					bubble.after(unfold);
				}

			}

			module.scrollToEnd();

		},

		/**
		 * @param {String} text
		 */
		renderError: function(text) {

			cbj('.cb-assistant-transcript').append(
				cbj('<div class="cb-assistant-alert cb-assistant-alert-error"></div>')
					.append(cbj('<span class="cb-assistant-alert-icon" aria-hidden="true"></span>').html(icon('alert')))
					.append(cbj('<span></span>').text(text || state.labels.labelError))
			);

			module.scrollToEnd();

		},

		/**
		 * @param {String} text
		 */
		renderNotice: function(text) {

			cbj('.cb-assistant-transcript').append(
				cbj('<div class="cb-assistant-alert cb-assistant-alert-notice"></div>')
					.append(cbj('<span class="cb-assistant-alert-icon" aria-hidden="true"></span>').html(icon('info')))
					.append(cbj('<span></span>').text(text))
			);

			module.scrollToEnd();

		},

		/**
		 * The busy state. Every long action gets one: without it a four-minute build is
		 * indistinguishable from a broken button.
		 *
		 * @param {boolean} busy
		 */
		setBusy: function(busy) {

			state.running = busy;
			state.awaitingReply = busy;

			const panel = cbj('.cb-assistant');

			panel.toggleClass('cb-assistant-busy', busy);
			panel.find('.cb-assistant-status').prop('hidden', !busy);
			panel.find('.cb-assistant-send').prop('hidden', busy);
			panel.find('.cb-assistant-stop-compose').prop('hidden', !busy).prop('disabled', false);

			if (busy) {
				module.startTimer();
			}
			else {
				module.stopTimer();
			}
			// The strip takes its height from the transcript: back to the end, for an admin who was there.
			module.scrollToEnd();
			panel.find('.cb-assistant-input').prop('disabled', busy);
			module.updateSendState();

			// Back to an armed Stop for the next turn - the label is swapped in place when it is used.
			const stop = panel.find('.cb-assistant-stop');
			stop.prop('disabled', false).find('span').text(stop.attr('data-label-stop'));

			// THE CURSOR GOES BACK IN THE BOX when the work is done, so the next message needs no
			// click. After prop('disabled') above, because focusing a disabled field does nothing.
			//
			// Guarded, though, and the guard is the point: this panel is deliberately not a modal
			// ("the admin must stay free to work there"), a turn can finish minutes after it started,
			// and finishResumedTurn() ends turns this page never began. Stealing the caret out of a
			// form the admin is filling in would be worse than the click it saves.
			if (!busy && panel.hasClass('cb-assistant-is-open') && module.nothingElseIsFocused()) {
				panel.find('.cb-assistant-input').trigger('focus');
			}

			module.persist();

		},

		/**
		 * Whether the caret is somewhere the panel may take it from - nowhere in particular, or the
		 * panel's own box. A field, a select or an editor anywhere else is the admin at work.
		 *
		 * @returns {boolean}
		 */
		nothingElseIsFocused: function() {

			const active = document.activeElement;

			if (!active || active === document.body) {
				return true;
			}

			if (cbj(active).is('.cb-assistant-input')) {
				return true;
			}

			return !cbj(active).is('input, textarea, select, [contenteditable="true"]');

		},

		/**
		 * Whether the transcript is scrolled to its bottom right now.
		 *
		 * @returns {boolean}
		 */
		isAtBottom: function() {

			const transcript = cbj('.cb-assistant-transcript')[0];

			if (!transcript) {
				return true;
			}

			// A few pixels of slack: a transcript scrolled to the bottom is rarely at exactly
			// scrollHeight, and fractional device pixels make the exact test flicker.
			return (transcript.scrollHeight - transcript.scrollTop - transcript.clientHeight) < 40;

		},

		/**
		 * Remembers whether the admin is following the work or reading back through it.
		 *
		 * A FLAG RATHER THAN A MEASUREMENT AT SCROLL TIME, and the difference is the whole feature.
		 * Asking "am I at the bottom" AFTER appending answers about the thing just appended: a reply
		 * thirty lines long is instantly taller than the panel, so the transcript reads as scrolled
		 * away from the tail the moment it arrives - and the panel stops following its own work, for
		 * good. The question is where the admin was standing BEFORE it arrived, and the only event
		 * that changes that answer is a scroll.
		 *
		 * ONLY A SCROLL UPWARDS LEAVES THE TAIL. The browser reports a scroll late, and scrollToEnd()'s
		 * own one too: by then the busy strip may have made the transcript shorter, or the answer may
		 * be there, and "not at the bottom" would be read as the admin having left. The answer to every
		 * message after the first then arrived out of sight.
		 */
		rememberScrollPosition: function() {

			const scrollTop = cbj('.cb-assistant-transcript').scrollTop() || 0;

			if (module.isAtBottom()) {
				state.followingTail = true;
			}
			else if (scrollTop < state.lastScrollTop) {
				state.followingTail = false;
			}

			state.lastScrollTop = scrollTop;
			module.updateJumpVisibility();

		},

		/**
		 * @param {boolean} [force] Scroll even if the admin has scrolled up. For their OWN actions -
		 *        sending a message, asking to see the steps - never for a step arriving on its own.
		 */
		scrollToEnd: function(force) {

			const transcript = cbj('.cb-assistant-transcript');

			// NOT UNCONDITIONAL ANY MORE. A build writes a step every few seconds, and each one used
			// to yank the transcript back down - so reading what the assistant did thirty seconds ago
			// was impossible while it was still working. Scrolling follows the tail only while the
			// admin was at the tail before this arrived.
			if (transcript.length && (force || state.followingTail)) {
				transcript.scrollTop(transcript.prop('scrollHeight'));
				state.lastScrollTop = transcript.scrollTop();
				state.followingTail = true;
			}

			module.updateJumpVisibility();

		},

		/**
		 * Takes the admin to the running steps, opening them if they are collapsed.
		 *
		 * IT USED TO BE scrollToEnd() AND NOTHING ELSE, which - since every event scrolled there
		 * anyway - meant clicking it did nothing at all, every time. It is worth having for the case
		 * it was named for: the admin has scrolled up to read, and wants back to the work.
		 */
		jumpToSteps: function() {

			const block = cbj('.cb-assistant-steps').last();

			block.removeClass('cb-assistant-steps-collapsed');
			block.find('.cb-assistant-steps-summary').attr('aria-expanded', 'true');

			module.scrollToEnd(true);

		},

		/**
		 * The jump button is offered only when there is somewhere to jump TO. A control that does
		 * nothing when pressed teaches the admin to stop pressing it.
		 */
		updateJumpVisibility: function() {
			cbj('.cb-assistant-latest').prop('hidden', state.followingTail);
		},

		/**
		 * Drops the conversation and starts a fresh one. The journal keeps the old one.
		 */
		restart: function() {
			module.startFresh();
			window.location.reload();
		},

		/**
		 * Drops the conversation the panel is holding, without touching the journal. The reload in
		 * restart() is what re-renders the empty state; deleting the conversation you are looking at
		 * needs the same forgetting without the reload, which would lose the list you are standing in.
		 */
		startFresh: function() {

			module.stopPolling();

			state.reference = '';
			state.messages = [];
			state.bubbles = [];
			state.followingTail = true;
			state.lastEventId = 0;
			state.running = false;
			state.drafts = {};

			module.persist();

		},

		/**
		 * Conversation state survives a full page load - which the admin still does often enough
		 * (a browser refresh, arriving from a Joomla menu) that losing the transcript there would
		 * make the panel feel unreliable.
		 */
		persist: function() {

			try {
				sessionStorage.setItem(stateKey, JSON.stringify({
					reference: state.reference,
					messages: state.messages,
					// The RENDERED bubbles, kept beside the plain text rather than in it: `messages`
					// is the conversation history posted to the model, and the Messages API takes a
					// role and a content and nothing else. Without this a reload re-rendered every
					// reply as escaped text, asterisks and all - the markdown was rendered once, by
					// the server, and thrown away by the browser.
					bubbles: state.bubbles,
					lastEventId: state.lastEventId,
					running: state.running,
				}));
			}
			catch (e) {
				// Storage refused: the conversation simply does not survive a reload.
			}

		},

		restoreConversation: function() {

			let stored = null;

			try {
				stored = JSON.parse(sessionStorage.getItem(stateKey) || 'null');
			}
			catch (e) {
				return;
			}

			if (!stored || !stored.reference) {
				return;
			}

			state.reference = stored.reference;
			state.messages = Array.isArray(stored.messages) ? stored.messages : [];
			state.bubbles = Array.isArray(stored.bubbles) ? stored.bubbles : [];
			state.lastEventId = 0;
			state.running = !!stored.running;

			state.messages.forEach(function(message, index) {
				const bubble = state.bubbles[index];
				module.renderMessage(message.role, (bubble && bubble.html) ? bubble.html : module.escape(message.content));
			});

			// The trail is replayed from the journal rather than stored in the browser: it is the
			// server's record of what was actually done, and it is the same read the poll makes.
			if (state.messages.length) {
				module.openStepsBlock();
				module.poll();
			}

		},


		/**
		 * The cards' buttons - delegated, the cards arrive with the answers.
		 *
		 * @param {jQuery} panel
		 */
		bindCards: function(panel) {

			// Provider down: the same message again, or the same message to another provider
			panel.on('click', '.cb-assistant-retry', function() {
				cbj(this).closest('.cb-assistant-card').remove();
				module.resend();
			});

			panel.on('click', '.cb-assistant-error-other', function() {
				const model = this.dataset.model;
				cbj(this).closest('.cb-assistant-card').remove();
				module.resend(model);
			});

			// Key refused: a new key, checked and stored, then the message again
			// (the card is a div with the form inside: a host's reset of <form> must not take the card's padding)
			panel.on('submit', '.cb-assistant-error-key form', async function(event) {
				event.preventDefault();
				const form = cbj(this).closest('.cb-assistant-error-key');
				const connected = await module.connect(form, form.attr('data-provider'), form.find('.cb-assistant-key-input').val());
				if (connected) {
					form.remove();
					module.resend();
				}
			});

			// Paused after the round limit
			panel.on('click', '.cb-assistant-continue', function() {
				cbj(this).closest('.cb-assistant-card').remove();
				module.send(state.labels.labelContinuePrompt);
			});

			panel.on('click', '.cb-assistant-show-done', function() {
				const block = cbj(this).closest('.cb-assistant-card').prevAll('.cb-assistant-steps').first();
				block.removeClass('cb-assistant-steps-collapsed').addClass('cb-assistant-steps-all');
				block.find('.cb-assistant-steps-summary').attr('aria-expanded', 'true');
				block.get(0)?.scrollIntoView({block: 'start', behavior: 'smooth'});
			});

			// What I changed
			panel.on('click', '.cb-assistant-undo-all', function() {
				module.undoTurn(cbj(this).closest('.cb-assistant-changes'));
			});

			panel.on('click', '.cb-assistant-change-show', function(event) {
				event.preventDefault();
				const place = this.dataset.place;
				if (place && host?.showPlace) {
					host.showPlace(JSON.parse(place), cbj(this).attr('href') === '#' ? '' : cbj(this).attr('href'));
					return;
				}
				module.navigate(cbj(this).attr('href'));
			});

			// Proposals on the form, all at once
			panel.on('click', '.cb-assistant-accept-all', function() {
				page.acceptAll(getTemplate('pending'));
				module.updateProposalButtons();
			});

			panel.on('click', '.cb-assistant-undo-proposals', function() {
				page.undoAll(getTemplate('pending'));
				module.updateProposalButtons();
			});

			// Drafts
			panel.on('click', '.cb-assistant-draft .cb-assistant-draft-preview', function() {
				module.openPreview(cbj(this).closest('.cb-assistant-draft').attr('data-event'));
			});

			panel.on('click', '.cb-assistant-draft .cb-assistant-draft-insert', function() {
				module.insertDraft(cbj(this).closest('.cb-assistant-draft').attr('data-event'), cbj(this));
			});

		},

		/**
		 * The part connect: a provider and a key, checked with the provider and stored in Settings › AI. Also the copy
		 * note for whoever may not connect one.
		 *
		 * @param {jQuery} panel
		 */
		bindConnect: function(panel) {

			panel.on('change', 'input[name="cb-assistant-provider"]', function() {
				const form = cbj(this).closest('form');
				form.find('label[for="cb-assistant-connect-key"]').text(this.dataset.keyLabel);
				form.find('.cb-assistant-connect-console').attr('href', this.dataset.console).prop('hidden', !this.dataset.console);
				form.find('.cb-assistant-connect-data').text(this.dataset.note);
				form.find('.cb-assistant-connect-result').prop('hidden', true).text('');
			});

			panel.on('click', '.cb-assistant-connect-more', function() {
				const open = this.getAttribute('aria-expanded') !== 'true';
				this.setAttribute('aria-expanded', open ? 'true' : 'false');
				cbj(this).closest('form').find('.cb-assistant-provider[data-more]').prop('hidden', !open);
			});

			panel.on('submit', '.cb-assistant-connect', async function(event) {
				event.preventDefault();
				const form = cbj(this);
				const provider = form.find('input[name="cb-assistant-provider"]:checked').val() || '';
				if (await module.connect(form, provider, form.find('.cb-assistant-connect-key').val())) {
					// The panel is rendered for a connected assistant on the next page load - the screen stays
					window.location.reload();
				}
			});

			panel.on('click', '.cb-assistant-copy-note', async function() {
				const button = cbj(this);
				const url = new URL(this.dataset.url || '', window.location.href).href;
				const text = String(this.dataset.note || '').replace('%s', url);
				try {
					await navigator.clipboard.writeText(text);
					button.find('span').text(state.labels.labelCopied);
				}
				catch (e) {
					window.prompt('', text);
				}
			});

		},

		/**
		 * Checks a key with the provider and stores it (task connectProvider), with a busy state on the form.
		 *
		 * @param {jQuery} form
		 * @param {string} provider
		 * @param {string} key
		 * @returns {Promise<boolean>}
		 */
		connect: async function(form, provider, key) {

			const result = form.find('.cb-assistant-connect-result');
			const button = form.find('button[type="submit"]');

			if (!String(key || '').trim()) {
				form.find('input[type="password"]').trigger('focus');
				return false;
			}

			form.addClass('cb-assistant-running').attr('aria-busy', 'true');
			button.prop('disabled', true);
			result.prop('hidden', true).text('');

			let response;
			try {
				response = await server.request('adminassistant', 'connectProvider', {provider: provider, key: String(key).trim()});
			}
			catch (e) {
				response = {ok: false, errors: [e.message]};
			}

			form.removeClass('cb-assistant-running').removeAttr('aria-busy');
			button.prop('disabled', false);

			if (!response.ok) {
				result.text(response.errors.join(' ') || state.labels.labelError).prop('hidden', false);
				return false;
			}

			if (response.data.modelLabel) {
				cbj('.cb-assistant-model').text(response.data.modelLabel);
			}

			return true;

		},

		/**
		 * Sends the last message again - after a failure, nothing of it reached the conversation's answer side.
		 *
		 * @param {string} [model]
		 */
		resend: function(model) {

			if (!state.lastText || state.running) {
				return;
			}

			// The failed message is still the last one; it goes again instead of twice
			const last = state.messages[state.messages.length - 1];
			if (last && last.role === 'user') {
				state.messages.pop();
				state.bubbles.pop();
				cbj('.cb-assistant-message-user').last().remove();
				cbj('.cb-assistant-steps').last().remove();
			}

			module.send(state.lastText, model);

		},

		/**
		 * A failed message: the provider did not answer, refused the key, or something else.
		 *
		 * @param {Object} response Normalised
		 */
		renderFailure: function(response) {

			const failure = response.problem?.assistant ?? null;

			if (!failure) {
				module.renderError(response.errors.join(' ') || state.labels.labelError);
				return;
			}

			let card;

			if (failure.kind === 'key') {
				card = fromTemplate('key');
				card.attr('data-provider', failure.providerId);
				const text = card.find('.cb-assistant-error-text');
				text.text(text.attr('data-label').replace('%s', failure.provider));
				const label = card.find('.cb-assistant-key-label');
				label.text(label.attr('data-label').replace('%s', failure.provider));
				card.find('.cb-assistant-key-form').prop('hidden', !failure.mayReplaceKey);
				card.find('.cb-assistant-key-ask').prop('hidden', !!failure.mayReplaceKey);
			}
			else {
				card = fromTemplate('down');
				const title = card.find('.cb-assistant-error-title');
				title.text(title.attr('data-label').replace('%s', failure.provider));
				card.find('.cb-assistant-error-details').text(failure.details || response.errors.join(' '));
				const other = card.find('.cb-assistant-error-other');
				if (failure.alternative) {
					other.text(other.attr('data-label').replace('%s', failure.alternative.provider))
						.attr('data-model', failure.alternative.model)
						.prop('hidden', false);
				}
			}

			cbj('.cb-assistant-transcript').append(card);
			module.scrollToEnd(true);

		},

		/**
		 * The round limit: what it said so far, Continue and Show what is done.
		 *
		 * @param {string} html
		 * @param {string} text
		 */
		renderPaused: function(html, text) {

			const card = fromTemplate('paused');
			card.find('.cb-assistant-paused-text').html(html);

			// The reply is part of the conversation all the same: the model reads it on Continue
			state.messages.push({role: 'assistant', content: text});
			state.bubbles.push({role: 'assistant', html: html});

			cbj('.cb-assistant-transcript').append(card);
			module.scrollToEnd();

		},

		/**
		 * After an answer: the screen's other suggestions, the badge on a closed panel, the event for a store.
		 *
		 * @param {jQuery} steps
		 * @param {Object} data
		 */
		/**
		 * A text reduced to its words, for telling whether two texts say the same: lower case, no punctuation.
		 *
		 * @param {string} text
		 * @returns {string}
		 */
		sameWords: function(text) {
			return String(text || '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
		},

		afterAnswer: function(steps, data) {

			const panel = cbj('.cb-assistant');

			if (!host) {
				// Never what was just done or asked for: a suggestion whose prompt or title is one of the admin's own
				// messages in this conversation ("Draft our privacy notice" right after the draft) is left out
				const said = new Set(state.messages.filter((message) => message.role === 'user')
					.map((message) => module.sameWords(Array.isArray(message.content) ? message.content.map((part) => part?.text ?? '').join(' ') : message.content)));
				said.add(module.sameWords(state.lastText || ''));
				const offered = module.getSuggestions().filter(function() {
					const title = cbj(this).find('.cb-assistant-suggestion-title').text() || cbj(this).text();
					return !said.has(module.sameWords(this.dataset.prompt || '')) && !said.has(module.sameWords(title));
				}).slice(0, 2);
				if (offered.length) {
					const next = fromTemplate('next');
					offered.each(function() {
						next.find('.cb-assistant-suggestions').append(cbj(this).clone());
					});
					cbj('.cb-assistant-transcript').append(next);
				}
			}

			// A long job that finished while the panel was closed: a dot on the launcher
			if (!panel.hasClass('cb-assistant-is-open')) {
				const badge = panel.find('.cb-assistant-badge');
				badge.text(String((parseInt(badge.text(), 10) || 0) + 1)).prop('hidden', false);
			}

			emit(panel, 'cbx:assistant-turn-done', {turnId: data.turnId ?? 0, reply: data.reply ?? ''});

			module.scrollToEnd();

		},

		/**
		 * "What I changed" under a finished turn: every record it wrote, with before and after, and Undo all.
		 *
		 * @param {jQuery} block The turn's steps
		 */
		renderChanges: function(block) {

			const written = block.data('written') || [];

			if (!written.length) {
				return;
			}

			const card = fromTemplate('changes');
			card.attr('data-turn', written[0].turnId);

			written.forEach(function(event) {

				// An update names the fields it changed, as the form does ("Withdrawal button  Off → On"), one row
				// each; something created or deleted names the record with its verb
				const changes = (event.changes || []).filter((change) => change.before !== null && change.after !== null);
				const rows = (event.verb === 'updated' && changes.length) ? changes.slice(0, 3) : [null];

				rows.forEach(function(change, index) {

					const row = fromTemplate('change');

					if (change) {
						row.find('.cb-assistant-change-what').text(change.label || change.field);
						row.find('.cb-assistant-change-before').text(change.before === '' ? state.labels.labelEmpty : change.before.slice(0, 60));
						row.find('.cb-assistant-change-after').text(change.after === '' ? state.labels.labelEmpty : change.after.slice(0, 60));
						if (index === rows.length - 1 && changes.length > rows.length) {
							row.find('.cb-assistant-change-after').append(cbj('<span class="cb-assistant-change-more"></span>').text(' ' + state.labels.labelMore.replace('%s', changes.length - rows.length)));
						}
					}
					else {
						// The server's plain sentence ('Added the price calculation "Desk price"'), else verb and label
						const verb = module.verbFor(event);
						row.find('.cb-assistant-change-what').text(event.sentence || ((verb ? verb + ' ' : '') + (event.label || event.detail)));
						row.find('.cb-assistant-change-values').remove();
					}

					// In the builder: the place in the shop, shown on the page
					if (host?.showPlace && event.place) {
						row.find('.cb-assistant-change-show').attr({href: event.url || '#', 'data-place': JSON.stringify(event.place)});
					}
					else if (event.url) {
						row.find('.cb-assistant-change-show').attr('href', event.url);
					}
					else {
						row.find('.cb-assistant-change-show').remove();
					}

					card.find('.cb-assistant-changes-list').append(row);

				});

			});

			if (written.some((event) => event.undone)) {
				card.find('.cb-assistant-undo-all').remove();
			}

			block.after(card);

		},

		/**
		 * Undo all: the turn's changes written back (task undoTurn).
		 *
		 * @param {jQuery} card
		 */
		undoTurn: async function(card) {

			const button = card.find('.cb-assistant-undo-all');
			const result = card.find('.cb-assistant-changes-result');

			button.prop('disabled', true).addClass('cb-assistant-running').attr('aria-busy', 'true');

			let response;
			try {
				response = await server.request('adminassistant', 'undoTurn', {reference: state.reference, turnId: card.attr('data-turn')});
			}
			catch (e) {
				response = {ok: false, errors: [e.message]};
			}

			button.removeClass('cb-assistant-running').removeAttr('aria-busy');

			if (!response.ok) {
				button.prop('disabled', false);
				result.text(response.errors.join(' ') || state.labels.labelError).prop('hidden', false);
				return;
			}

			button.remove();
			card.addClass('cb-assistant-changes-undone');

			const lines = [state.labels.labelUndone.replace('%s', response.data.undone)];
			if ((response.data.left || []).length) {
				lines.push(state.labels.labelNotUndone.replace('%s', response.data.left.join('; ')));
			}
			result.text(lines.join(' ')).prop('hidden', false);

			// The screen under the panel may show what was just put back: read again, without a new history entry
			if (host) {
				host.refresh?.();
			}
			else if (document.querySelector('.configbox-ajax-target')) {
				cbrequire(['kenedo'], function(kenedo) {
					kenedo.loadSubview(window.location.href, undefined, undefined, true);
				});
			}

		},

		/**
		 * Accept all / Undo all under the answer that proposed values.
		 */
		renderProposalButtons: function() {
			if (!cbj('.cb-assistant-transcript .cb-assistant-proposals').length) {
				cbj('.cb-assistant-transcript').append(fromTemplate('proposals'));
			}
			module.updateProposalButtons();
		},

		updateProposalButtons: function() {
			const count = page.countProposals();
			const box = cbj('.cb-assistant-transcript .cb-assistant-proposals').last();
			box.find('.cb-assistant-accept-all').text(state.labels.labelAcceptAll.replace('%s', count.waiting)).prop('hidden', count.waiting === 0);
			box.find('.cb-assistant-undo-proposals').prop('hidden', count.waiting + count.accepted === 0);
			box.prop('hidden', count.waiting + count.accepted === 0);
		},

		/**
		 * A draft's card: what it is built from, its gaps, Preview, Insert.
		 *
		 * @param {Object} event
		 */
		renderDraft: function(event) {

			const draft = event.data;
			const card = fromTemplate('draft').attr('data-event', event.id);

			const title = card.find('.cb-assistant-draft-title');
			title.text(title.attr('data-label').replace('%s', draft.title));

			const lang = card.find('.cb-assistant-draft-lang');
			lang.text(lang.attr('data-label').replace('%1$s', draft.languageLabel).replace('%2$s', (draft.sections || []).length));

			(draft.sources || []).forEach(function(source) {
				card.find('.cb-assistant-draft-sources').append(cbj('<span class="cb-assistant-source"></span>').text(source));
			});

			const gaps = draft.gaps || [];
			const gapsTitle = card.find('.cb-assistant-draft-gaps-title');
			gapsTitle.text(gapsTitle.attr('data-label').replace('%s', gaps.length)).prop('hidden', gaps.length === 0);
			gaps.forEach(function(gap) {
				const item = cbj('<li class="cb-assistant-draft-gap"></li>');
				item.append(cbj('<span class="cb-assistant-draft-gap-label"></span>').text(gap.label));
				if (gap.why) {
					item.append(cbj('<span class="cb-assistant-draft-gap-why"></span>').text(' – ' + gap.why));
				}
				card.find('.cb-assistant-draft-gaps').append(item);
			});

			// After the answer, or where the steps block of the turn ends
			const block = cbj('.cb-assistant-steps').last();
			const holder = block.data('drafts') || [];
			holder.push(card);
			block.data('drafts', holder);

			if (block.hasClass('cb-assistant-steps-running')) {
				block.after(card);
			}
			else {
				cbj('.cb-assistant-transcript').append(card);
			}

		},

		/**
		 * The draft's preview: the whole text, sources marked, gaps highlighted.
		 *
		 * @param {string|number} eventId
		 */
		openPreview: function(eventId) {

			const draft = state.drafts[eventId];

			if (!draft) {
				return;
			}

			cbj('.cb-assistant-preview').each(function() {
				this.close?.();
				this.remove();
			});

			const dialog = fromTemplate('preview');
			const title = dialog.find('.cb-assistant-preview-title');
			title.text(title.attr('data-label').replace('%s', draft.title));
			dialog.find('.cb-assistant-preview-heading').text(draft.title);
			const sub = dialog.find('.cb-assistant-preview-sub');
			sub.text(sub.attr('data-label').replace('%1$s', draft.storeName).replace('%2$s', draft.date));

			const text = dialog.find('.cb-assistant-preview-text');
			(draft.sections || []).forEach(function(section) {
				const part = cbj('<section class="cb-assistant-preview-section"></section>');
				part.append(cbj('<h4></h4>').text(section.heading));
				part.append(cbj('<div class="cb-assistant-preview-section-text"></div>').html(section.html));
				if ((section.sources || []).length) {
					// The section's sources as chips at the end of its text, as on the board
					const chips = cbj('<span class="cb-assistant-preview-sources"></span>');
					section.sources.forEach((source) => chips.append(cbj('<span class="cb-assistant-source"></span>').text(source), ' '));
					const last = part.find('.cb-assistant-preview-section-text').children().last();
					(last.length && last.is('p') ? last : part.find('.cb-assistant-preview-section-text')).append(' ', chips);
				}
				text.append(part);
			});

			dialog.attr('data-event', eventId);
			dialog.on('click', '.cb-assistant-preview-close', function() {
				dialog.get(0).close();
			});
			dialog.on('click', '.cb-assistant-draft-insert', function() {
				dialog.get(0).close();
				module.insertDraft(eventId, cbj(this));
			});
			dialog.on('close', function() {
				dialog.remove();
			});

			cbj('.cb-assistant').append(dialog);
			dialog.get(0).showModal();

		},

		/**
		 * Into the legal text editor - opened on the legal step if it is not open - as a draft, never saved.
		 *
		 * @param {string|number} eventId
		 * @param {jQuery} button
		 */
		insertDraft: async function(eventId, button) {

			const draft = state.drafts[eventId];

			if (!draft || host) {
				return;
			}

			const panel = cbj('.cb-assistant');
			const languages = JSON.parse(panel.attr('data-languages') || '[]');
			const other = languages.find((language) => language.tag !== draft.language) ?? null;

			button.prop('disabled', true).attr('aria-busy', 'true');

			const done = await page.insertDraft(draft, {
				stepUrl: panel.attr('data-legal-step-url') || '',
				banner: getTemplate('legal-banner'),
				navigate: module.navigate,
				otherLanguage: other,
				onOther: function(language) {
					module.setOpen(true, true);
					module.send(state.labels.labelDraftOther.replace('%1$s', draft.title).replace('%2$s', language.label));
				},
			});

			button.prop('disabled', false).removeAttr('aria-busy');

			if (!done) {
				module.renderError(state.labels.labelError);
			}

		},

		/**
		 * @param {String} text
		 * @returns {String}
		 */
		escape: function(text) {
			return cbj('<div></div>').text(text || '').html();
		},

		/**
		 * The files in a paste or a drop. Text and links are left to the browser's own handling, and so is
		 * a paste that carries text beside a file: a copied table or paragraph brings its picture along.
		 *
		 * @param {DataTransfer} transfer
		 * @returns {File[]}
		 */
		filesOf: function(transfer) {
			const hasText = Array.from(transfer?.types || []).indexOf('text/plain') !== -1;
			return Array.from(transfer?.files || []).filter(function(file) {
				return /^image\//.test(file.type) || !hasText;
			});
		},

		/**
		 * Whether a drag carries files at all - its files are not readable until the drop.
		 *
		 * @param {DataTransfer} transfer
		 * @returns {boolean}
		 */
		carriesFiles: function(transfer) {
			return Array.from(transfer?.types || []).indexOf('Files') !== -1;
		},

		/**
		 * Uploads images for the next message, as many as a message may carry.
		 *
		 * @param {FileList|File[]} files
		 */
		addImages: function(files) {

			const max = parseInt(state.labels.maxImages, 10) || 5;
			const room = max - state.pending.length;
			const list = Array.from(files || []);

			if (list.length > room) {
				module.renderError(state.labels.labelTooManyImages.replace('%s', max));
			}

			list.slice(0, Math.max(0, room)).forEach(function(file) {
				module.uploadImage(file);
			});

		},

		/**
		 * Uploads one image straight away, showing it in the tray while it goes.
		 *
		 * SENT AS FormData THROUGH cbj.ajax, not through server.request(), which serialises an object
		 * and cannot carry a file; the product transfer screen uploads its packages the same way. The
		 * answer still goes through server.normaliseResponse(), so it reads like every other response.
		 *
		 * @param {File} file
		 */
		uploadImage: function(file) {

			const item = {
				key: 'image-' + (++state.pendingSeq),
				id: '',
				name: file.name || 'image',
				width: 0,
				height: 0,
				bytes: file.size || 0,
				uploading: true,
				// A thumbnail from the file the browser already has - nothing is fetched back.
				previewUrl: (window.URL?.createObjectURL && /^image\//.test(file.type)) ? window.URL.createObjectURL(file) : '',
			};

			state.pending.push(item);
			module.renderPending();

			const payload = new FormData();
			payload.append('image', file);
			payload.append('option', 'com_configbox');
			payload.append('controller', 'adminassistant');
			payload.append('task', 'uploadImage');
			payload.append('output_mode', 'view_only');

			cbj.ajax({
				url: server.endpointUrl('adminassistant', 'uploadImage'),
				data: payload,
				type: 'post',
				dataType: 'text',
				processData: false,
				contentType: false,
			})
				.done(function(text, textStatus, jqXhr) {
					module.finishUpload(item, server.normaliseResponse(jqXhr.status, text));
				})
				.fail(function(jqXhr) {
					module.finishUpload(item, server.normaliseResponse(jqXhr.status, jqXhr.responseText || ''));
				});

		},

		/**
		 * @param {Object} item The tray entry
		 * @param {Object} response Normalised
		 */
		finishUpload: function(item, response) {

			// Removed from the tray while it was still on its way up.
			if (state.pending.indexOf(item) === -1) {
				return;
			}

			if (!response.ok || !response.data?.upload) {
				module.removePending(item.key);
				module.renderError(response.errors?.join(' ') || state.labels.labelError);
				return;
			}

			const upload = response.data.upload;

			item.id = upload.id;
			item.name = upload.name;
			item.width = upload.width;
			item.height = upload.height;
			item.bytes = upload.bytes;
			item.uploading = false;

			module.renderPending();

		},

		/**
		 * Redraws the tray above the box.
		 */
		renderPending: function() {

			const tray = cbj('.cb-assistant-attachments').empty();

			state.pending.forEach(function(item) {

				const chip = cbj('<li class="cb-assistant-attachment"></li>')
					.attr('data-key', item.key)
					.toggleClass('cb-assistant-attachment-uploading', item.uploading);

				if (item.previewUrl) {
					chip.append(cbj('<img class="cb-assistant-attachment-thumb" alt="">').attr('src', item.previewUrl));
				}
				else {
					chip.append(cbj('<span class="cb-assistant-attachment-thumb" aria-hidden="true"></span>').html(icon('file')));
				}

				chip.append(cbj('<span class="cb-assistant-attachment-name"></span>').text(item.name));

				if (item.uploading) {
					chip.append('<span class="cb-assistant-spinner" aria-hidden="true"></span>');
				}

				chip.append(
					cbj('<button type="button" class="cb-assistant-attachment-remove"></button>').html(icon('close'))
						.attr('title', state.labels.labelRemoveImage)
						.attr('aria-label', state.labels.labelRemoveImage + ': ' + item.name)
				);

				tray.append(chip);

			});

			tray.prop('hidden', state.pending.length === 0);
			module.updateSendState();

		},

		/**
		 * @param {String} key
		 */
		removePending: function(key) {

			state.pending = state.pending.filter(function(item) {

				if (item.key !== key) {
					return true;
				}

				if (item.previewUrl) {
					window.URL.revokeObjectURL(item.previewUrl);
				}

				return false;

			});

			module.renderPending();

		},

		/**
		 * Empties the tray once its images have gone with a message. The uploads themselves stay on
		 * the server - the message refers to them.
		 */
		clearPending: function() {

			state.pending.forEach(function(item) {
				if (item.previewUrl) {
					window.URL.revokeObjectURL(item.previewUrl);
				}
			});

			state.pending = [];
			module.renderPending();

		},

		/**
		 * @returns {Object[]} The uploaded images, as the message carries them
		 */
		readyAttachments: function() {
			return state.pending.filter(function(item) {
				return !item.uploading && item.id;
			}).map(function(item) {
				return {id: item.id, name: item.name, width: item.width, height: item.height};
			});
		},

		/**
		 * @returns {boolean}
		 */
		isUploading: function() {
			return state.pending.some(function(item) {
				return item.uploading;
			});
		},

		/**
		 * The send and attach buttons, from the one place that knows every reason to disable them.
		 */
		updateSendState: function() {

			const panel = cbj('.cb-assistant');
			const max = parseInt(state.labels.maxImages, 10) || 5;

			panel.find('.cb-assistant-send').prop('disabled', state.running || module.isUploading());
			panel.find('.cb-assistant-attach').prop('disabled', state.running || state.pending.length >= max);

		},

		/**
		 * Images, as a bubble shows them. Name and size rather than a thumbnail: the bubble is persisted
		 * as markup and rebuilt after a reload or from the journal, and a preview of a file the browser
		 * held once would be a broken image by then.
		 *
		 * @param {Object[]} attachments
		 * @returns {String} Safe markup
		 */
		attachmentsHtml: function(attachments) {

			if (!attachments || !attachments.length) {
				return '';
			}

			const items = attachments.map(function(attachment) {
				const isImage = parseInt(attachment.width, 10) > 0;
				const size = isImage
					? parseInt(attachment.width, 10) + ' × ' + (parseInt(attachment.height, 10) || 0)
					: Math.max(1, Math.ceil((parseInt(attachment.bytes, 10) || 0) / 1024)) + ' KB';
				return '<li class="cb-assistant-message-image">'
					+ '<span class="cb-assistant-message-image-icon" aria-hidden="true">' + icon(isImage ? 'eye' : 'file') + '</span>'
					+ '<span class="cb-assistant-message-image-name">' + module.escape(attachment.name) + '</span>'
					+ '<span class="cb-assistant-message-image-size">' + size + '</span>'
					+ '</li>';
			});

			return '<ul class="cb-assistant-message-images">' + items.join('') + '</ul>';

		},

		/**
		 * Separates what the admin typed from the upload lines the server appended to it.
		 *
		 * @param {String} text A message as the journal holds it
		 * @returns {{text: String, attachments: Object[]}}
		 * @see ConfigboxAssistantUploadHelper::MARKER_PATTERN - the same line, and it has to stay the same
		 */
		splitUploadLines: function(text) {

			const attachments = [];

			const clean = String(text || '').replace(/^\[(?:Image|File) upload ([a-f0-9]{32}): ([^\]\r\n]*), (?:(\d+) x (\d+) px|(\d+) KB)\]$/gm, function(match, id, name, width, height, kb) {
				attachments.push({id: id, name: name, width: width || 0, height: height || 0, bytes: (kb || 0) * 1024});
				return '';
			});

			return {text: clean.trim(), attachments: attachments};

		},

	};

	return module;

});
