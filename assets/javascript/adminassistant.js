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
 * @module configbox/adminassistant
 * @see helpers/adminassistant.php  the loop, the tools and the journal
 */
define(['cbj', 'configbox/server', 'kenedo', 'configbox/productTree'], function(cbj, server, kenedo, productTree) {
	"use strict";

	/** Where the open/closed preference lives. A preference, not conversation state - hence local. */
	const layoutKey = 'cbAdminAssistantOpen';

	/** Where the conversation lives, so moving around the admin does not lose it. */
	const stateKey = 'cbAdminAssistantState';

	/** How often the activity trail is re-read while a turn runs. */
	const pollInterval = 1200;

	const state = {
		reference: '',
		messages: [],
		/** The rendered bubbles, index-aligned with messages - see persist(). */
		bubbles: [],
		/** Whether the transcript should follow new content down - see scrollToEnd(). */
		followingTail: true,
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
	};

	/**
	 * @exports configbox/adminassistant
	 */
	const module = {

		/**
		 * Wire the panel up. Runs once per full page load, declared by ConfigboxViewAdmin.
		 */
		initPanel: function() {

			const panel = cbj('.cb-assistant');

			if (panel.length === 0) {
				return;
			}

			state.labels = panel.data();
			state.followAlong = (panel.attr('data-follow-along') === '1');

			module.restoreConversation();

			panel.on('click', '.cb-assistant-toggle', function() {
				module.setOpen(true, true);
			});

			panel.on('click', '.cb-assistant-close', function() {
				module.setOpen(false, true);
			});

			panel.on('click', '.cb-assistant-restart', function() {
				module.restart();
			});

			panel.on('click', '.cb-assistant-follow', function() {
				module.setFollowAlong(!state.followAlong);
			});

			panel.on('click', '.cb-assistant-suggestion', function() {
				const input = panel.find('.cb-assistant-input');
				input.val(cbj(this).text().trim());
				input.trigger('focus');
			});

			// Delegated because rows arrive as the turn runs: a handler bound at init cannot know
			// about a link the assistant has not created yet.
			panel.on('click', '.cb-assistant-step-link', function(event) {
				event.preventDefault();
				module.navigate(cbj(this).attr('href'));
			});

			// Links in the assistant's answers (cbx_backoffice_link). One into this back office opens
			// in place, like a step link - a full page load would end the conversation's request and
			// poll. Anything else is somebody else's page and gets a tab of its own.
			panel.on('click', '.cb-model-link', function(event) {

				const href = cbj(this).attr('href') || '';

				if (module.isBackOfficeLink(href)) {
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

				const files = module.imageFilesOf(event.originalEvent.clipboardData);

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

				const files = module.imageFilesOf(event.originalEvent.dataTransfer);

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

			panel.on('click', '.cb-assistant-status-jump', function() {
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

			panel.on('click', '.cb-assistant-stop', function() {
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

			// Enter sends, Shift+Enter breaks the line. The composer is two rows high and most
			// messages are one sentence, so the newline is the rarer intent.
			panel.on('keydown', '.cb-assistant-input', function(event) {
				if (event.key === 'Enter' && !event.shiftKey) {
					event.preventDefault();
					module.send();
				}
			});

			panel.find('.cb-assistant-toggle').prop('disabled', false);

			if (module.getStoredOpen()) {
				module.setOpen(true, false);
			}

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

			panel.toggleClass('cb-assistant-is-open', open);
			panel.find('.cb-assistant-toggle').attr('aria-expanded', open ? 'true' : 'false');
			cbj('body').toggleClass('cb-assistant-open', open);

			if (open) {
				panel.find('.cb-assistant-input').trigger('focus');
				module.scrollToEnd();
			}

			if (remember) {
				try {
					localStorage.setItem(layoutKey, open ? 'yes' : 'no');
				}
				catch (e) {
					// A browser refusing storage is not a reason to refuse the panel.
				}
			}

		},

		/**
		 * @returns {boolean}
		 */
		getStoredOpen: function() {

			try {
				return localStorage.getItem(layoutKey) === 'yes';
			}
			catch (e) {
				return false;
			}

		},

		/**
		 * @param {boolean} on
		 */
		setFollowAlong: function(on) {

			state.followAlong = on;

			const button = cbj('.cb-assistant-follow');

			button.attr('aria-pressed', on ? 'true' : 'false');
			button.toggleClass('cb-assistant-follow-on', on);
			button.attr('title', on ? button.attr('data-label-on') : button.attr('data-label-off'));

		},

		/**
		 * Sends the composer's contents as the next message.
		 */
		send: async function() {

			if (state.running) {
				return;
			}

			const panel = cbj('.cb-assistant');
			const input = panel.find('.cb-assistant-input');
			const text = (input.val() || '').trim();
			const attachments = module.readyAttachments();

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

			input.val('');
			module.fitComposer();

			module.addMessage('user', text, module.escape(text) + module.attachmentsHtml(attachments), attachments);
			module.clearPending();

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

			server.request('adminassistant', 'sendMessage', {
				messages: JSON.stringify(state.messages),
				reference: state.reference,
				screen: panel.attr('data-screen') || '',
			})
				.then(function(response) {

					module.stopPolling();

					// The endpoint answers in the migrated shape, so the status IS the outcome and
					// `ok` is the only thing worth reading. Never `data.success` - on this shape the
					// field does not exist, and treating a missing field as false turns every
					// successful build into a reported failure.
					if (!response.ok) {
						module.finishTurn(steps);
						module.renderError(response.errors.join(' ') || state.labels.labelError);
						return;
					}

					const data = response.data;

					state.reference = data.reference || state.reference;
					state.stopWanted = false;

					// One last read: the poll runs on a timer, so the final few events almost always
					// land after its last tick and before this resolves.
					module.applyEvents(data.events || []);
					module.finishTurn(steps);

					if (data.reply) {
						module.addMessage('assistant', data.reply, data.replyHtml || module.escape(data.reply));
					}

					if (data.stoppedEarly) {
						module.renderNotice(state.labels.labelStopped);
					}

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

			button.prop('disabled', true).text(button.attr('data-label-stopping'));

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
			module.finishTurn(cbj('.cb-assistant-steps').last());

			if (data.reply) {
				module.addMessage('assistant', data.reply, data.replyHtml || module.escape(data.reply));
			}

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
		 * Whether a link leads into this back office's ConfigBox screens - same site, same back-office
		 * entry point, a ConfigBox screen - so it can open as a subview.
		 *
		 * @param {String} href
		 * @returns {Boolean}
		 */
		isBackOfficeLink: function(href) {

			let target;

			try {
				target = new URL(href, window.location.href);
			}
			catch (e) {
				return false;
			}

			// "/administrator/" and "/administrator/index.php" are the same entry point.
			const entryPoint = (path) => path.replace(/index\.php$/, '');

			return target.origin === window.location.origin
				&& entryPoint(target.pathname) === entryPoint(window.location.pathname)
				&& (target.searchParams.get('option') === 'com_configbox' || target.pathname === window.location.pathname);

		},

		/**
		 * Loads a back-office screen into the admin's content area, leaving the panel alone.
		 *
		 * @param {String} url
		 */
		navigate: function(url) {

			if (!url) {
				return;
			}

			try {
				kenedo.loadSubview(url);
			}
			catch (e) {
				// A screen that cannot be loaded as a subview is still reachable the ordinary way,
				// and a broken navigation must not take the conversation down with it.
				window.location.href = url;
			}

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

			productTree.reloadTree(named ? tree.open : null, tree.activeType, tree.activeId);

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
				.append(cbj('<span class="fa fa-trash" aria-hidden="true"></span>')));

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

			return sameDay
				? when.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'})
				: when.toLocaleDateString([], {day: 'numeric', month: 'short'})
					+ ' ' + when.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});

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
						});

						module.finishTurn(block);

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

			const block = cbj(
				'<div class="cb-assistant-steps cb-assistant-steps-running">'
				+ '<button type="button" class="cb-assistant-steps-summary" aria-expanded="true">'
				+ '<span class="cb-assistant-steps-count"></span>'
				+ '</button>'
				+ '<ol class="cb-assistant-steps-list"></ol>'
				+ '</div>'
			);

			block.on('click', '.cb-assistant-steps-summary', function() {
				const open = !block.hasClass('cb-assistant-steps-collapsed');
				block.toggleClass('cb-assistant-steps-collapsed', open);
				cbj(this).attr('aria-expanded', open ? 'false' : 'true');
			});

			cbj('.cb-assistant-transcript').append(block);

			return block;

		},

		/**
		 * @param {jQuery} block
		 */
		finishTurn: function(block) {

			block.removeClass('cb-assistant-steps-running');

			// Finished work collapses itself: the interesting thing once a turn is over is the
			// assistant's summary, not forty rows of tool calls - and they stay one click away.
			if (block.find('.cb-assistant-step').length > 2) {
				block.addClass('cb-assistant-steps-collapsed');
				block.find('.cb-assistant-steps-summary').attr('aria-expanded', 'false');
			}

			module.updateStepCount();

		},

		updateStepCount: function() {

			cbj('.cb-assistant-steps').each(function() {
				const block = cbj(this);
				const count = block.find('.cb-assistant-step').length;
				block.find('.cb-assistant-steps-count').text(count + ' ' + state.labels.labelSteps);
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

			const row = cbj('<li class="cb-assistant-step"></li>').addClass('cb-assistant-step-' + event.type);

			if (event.outcome === 'error') {
				row.addClass('cb-assistant-step-failed');
			}

			row.append(cbj('<span class="cb-assistant-step-icon fa" aria-hidden="true"></span>')
				.addClass(module.iconFor(event)));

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

			if (event.url) {
				row.append(cbj('<a class="cb-assistant-step-link"></a>')
					.attr('href', event.url)
					.text(state.labels.labelShow));
			}
			else if (event.tree) {

				// A tree navigation has no url - it opens a branch of the menu. Without this the row
				// would be the one kind of navigation the admin cannot follow from the trail. The
				// event is captured rather than serialised into an attribute: the row is built here
				// and the handler can simply keep it.
				row.append(cbj('<button type="button" class="cb-assistant-step-link"></button>')
					.text(state.labels.labelShow)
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

			block.find('.cb-assistant-steps-list').append(row);

		},

		/**
		 * @param {Object} event
		 * @returns {String}
		 */
		iconFor: function(event) {

			if (event.outcome === 'error') {
				return 'fa-exclamation-triangle';
			}

			switch (event.type) {
				case 'reasoning':
					return 'fa-comment-o';
				case 'navigate':
					return 'fa-location-arrow';
				case 'record_written':
					return (event.verb === 'deleted') ? 'fa-trash' : 'fa-check';
				case 'snapshot':
					return 'fa-archive';
				case 'stop_requested':
				case 'stopped':
					return 'fa-hand-paper-o';
				case 'error':
					return 'fa-exclamation-triangle';
				default:
					return 'fa-search';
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
					return {id: attachment.id, name: attachment.name, width: attachment.width, height: attachment.height};
				});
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

			cbj('.cb-assistant-intro').remove();

			cbj('.cb-assistant-transcript').append(
				cbj('<div class="cb-assistant-message"></div>')
					.addClass('cb-assistant-message-' + role)
					.append(cbj('<div class="cb-assistant-bubble"></div>').html(html))
			);

			module.scrollToEnd();

		},

		/**
		 * @param {String} text
		 */
		renderError: function(text) {

			cbj('.cb-assistant-transcript').append(
				cbj('<div class="cb-assistant-alert cb-assistant-alert-error"></div>')
					.append(cbj('<span class="fa fa-exclamation-triangle" aria-hidden="true"></span>'))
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
					.append(cbj('<span class="fa fa-info-circle" aria-hidden="true"></span>'))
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
			module.updateJumpVisibility();
			panel.find('.cb-assistant-input').prop('disabled', busy);
			module.updateSendState();

			// Back to an armed Stop for the next turn - the label is swapped in place when it is used.
			const stop = panel.find('.cb-assistant-stop');
			stop.prop('disabled', false).text(stop.attr('data-label-stop'));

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
		 */
		rememberScrollPosition: function() {
			state.followingTail = module.isAtBottom();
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
			cbj('.cb-assistant-status-jump').prop('hidden', state.followingTail);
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
		 * @param {String} text
		 * @returns {String}
		 */
		escape: function(text) {
			return cbj('<div></div>').text(text || '').html();
		},

		/**
		 * The image files in a paste or a drop. Anything else - text, a link, a PDF - is left to the
		 * browser's own handling.
		 *
		 * @param {DataTransfer} transfer
		 * @returns {File[]}
		 */
		imageFilesOf: function(transfer) {
			return Array.from(transfer?.files || []).filter(function(file) {
				return /^image\//.test(file.type);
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
				uploading: true,
				// A thumbnail from the file the browser already has - nothing is fetched back.
				previewUrl: window.URL?.createObjectURL ? window.URL.createObjectURL(file) : '',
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
					chip.append('<span class="cb-assistant-attachment-thumb fa fa-picture-o" aria-hidden="true"></span>');
				}

				chip.append(cbj('<span class="cb-assistant-attachment-name"></span>').text(item.name));

				if (item.uploading) {
					chip.append('<span class="cb-assistant-spinner" aria-hidden="true"></span>');
				}

				chip.append(
					cbj('<button type="button" class="cb-assistant-attachment-remove"><span class="fa fa-times" aria-hidden="true"></span></button>')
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
				return '<li class="cb-assistant-message-image">'
					+ '<span class="fa fa-picture-o" aria-hidden="true"></span>'
					+ '<span class="cb-assistant-message-image-name">' + module.escape(attachment.name) + '</span>'
					+ '<span class="cb-assistant-message-image-size">' + (parseInt(attachment.width, 10) || 0) + ' × ' + (parseInt(attachment.height, 10) || 0) + '</span>'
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

			const clean = String(text || '').replace(/^\[Image upload ([a-f0-9]{32}): ([^\]\r\n]*), (\d+) x (\d+) px\]$/gm, function(match, id, name, width, height) {
				attachments.push({id: id, name: name, width: width, height: height});
				return '';
			});

			return {text: clean.trim(), attachments: attachments};

		},

	};

	return module;

});
