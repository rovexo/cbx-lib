/* global define: false */
/**
 * What the administrator sees of their own Claude app: its card in the panel (part ownapp), the window that connects it
 * (part connectapp), and everybody's apps in the settings (views/adminassistantapp, part list).
 *
 * What the app does arrives from configbox/assistantapp as events on document. Its own event there:
 * `cbx:assistant-app-disconnected` {id}
 *
 * @module configbox/assistantapppanel
 */
define(['cbj', 'configbox/server', 'configbox/assistantapp'], function(cbj, server, following) {
	'use strict';

	/** Steps the browser carried out that say nothing to a reader */
	const SILENT = ['scroll', 'refresh', 'reasoning'];

	/** So many steps are listed */
	const LISTED = 50;

	/** The second click on Disconnect has to come in this time */
	const CONFIRM_MS = 5000;

	/** The panel and configbox/adminassistant, once start() has run */
	let panel = cbj();
	let assistant = null;

	/** Ids of the apps that were connected when the window opened, null while it is closed @type {number[]|null} */
	let known = null;

	/** Of the apps shown now @type {number[]} */
	let shown = [];

	/** The step that was not carried out @type {Object|null} */
	let waiting = null;

	/** @returns {string} */
	const getState = function(app) {
		return app.isPaused ? 'paused' : (app.isWorking ? 'working' : 'connected');
	};

	// ---- Pause, go on, disconnect ----------------------------------------------------------------------------

	const act = async function(button, task, data) {

		const item = button.closest('.cb-assistant-app-item');
		const buttons = item.find('button');

		buttons.prop('disabled', true);
		button.attr('aria-busy', 'true').addClass('cb-assistant-app-busy');

		let response;
		try {
			response = await server.request('adminassistantapp', task, {id: item.attr('data-app-id'), ...data});
		}
		catch (error) {
			response = {ok: false, errors: [error.message]};
		}

		buttons.prop('disabled', false);
		button.removeAttr('aria-busy').removeClass('cb-assistant-app-busy');

		item.find('.cb-assistant-app-error').remove();
		if (!response.ok) {
			item.append(cbj('<p class="cb-assistant-app-error" role="alert"></p>').text(response.errors.join(' ')));
		}

		return response.ok;
	};

	/**
	 * @param {jQuery} container
	 * @param {function(jQuery)} onDisconnected Gets the app's element
	 */
	const bindControls = function(container, onDisconnected) {

		container.on('click', '.cb-assistant-app-pause, .cb-assistant-app-go-on', async function() {
			const button = cbj(this);
			const isPause = button.hasClass('cb-assistant-app-pause');
			if (await act(button, 'setPaused', {paused: isPause ? 1 : 0})) {
				const item = button.closest('.cb-assistant-app-item');
				// The same app can be listed in the panel and in the settings
				cbj(`.cb-assistant-app-item[data-app-id="${item.attr('data-app-id')}"]`).attr('data-state', isPause ? 'paused' : 'connected');
				item.find(isPause ? '.cb-assistant-app-go-on' : '.cb-assistant-app-pause').trigger('focus');
				following.report();
			}
		});

		container.on('click', '.cb-assistant-app-disconnect', async function() {

			const button = cbj(this);

			if (!button.data('label')) {
				button.data('label', button.text()).text(button.attr('data-label-confirm'));
				window.setTimeout(function() {
					button.text(button.data('label')).removeData('label');
				}, CONFIRM_MS);
				return;
			}

			if (await act(button, 'disconnect', {})) {
				const item = button.closest('.cb-assistant-app-item');
				onDisconnected(item);
				document.dispatchEvent(new CustomEvent('cbx:assistant-app-disconnected', {detail: {id: Number(item.attr('data-app-id'))}}));
				following.report();
			}
		});
	};

	// ---- The panel -------------------------------------------------------------------------------------------

	const showApps = function(apps) {

		const section = panel.find('.cb-assistant-app');
		const list = section.find('.cb-assistant-app-list');
		const template = section.find('.cb-assistant-tpl-app').get(0);

		shown = apps.map((app) => app.id);

		list.children().filter((index, item) => !shown.includes(Number(item.dataset.appId))).remove();

		apps.forEach(function(app) {
			let item = list.children(`[data-app-id="${app.id}"]`);
			if (!item.length) {
				item = cbj(template.content.firstElementChild.cloneNode(true)).attr('data-app-id', app.id);
				item.find('.cb-assistant-app-title').text(section.attr('data-label-name').replace('%s', app.name));
				list.append(item);
			}
			// Not under the administrator's own click
			if (!item.find('[aria-busy]').length) {
				item.attr('data-state', getState(app));
			}
		});

		const has = apps.length > 0;
		const had = panel.hasClass('cb-assistant-has-app') && !section.prop('hidden');
		section.prop('hidden', !has);
		panel.toggleClass('cb-assistant-has-app', has);

		if (has) {
			section.find('.cb-assistant-app-hint').text(section.attr('data-label-hint').replace('%s', apps[0].name));
		}
		else {
			section.find('.cb-assistant-app-steps').empty();
			section.find('.cb-assistant-app-did, .cb-assistant-app-unsaved').prop('hidden', true);
		}

		if (has !== had) {
			if (!has && section.attr('data-label-not-connected')) {
				panel.find('.cb-assistant-sees').text(section.attr('data-label-not-connected'));
			}
			assistant.updateSees();
		}
	};

	const addSteps = function(events) {

		const list = panel.find('.cb-assistant-app-steps');
		const element = list.get(0);
		const isAtEnd = element.scrollHeight - element.scrollTop - element.clientHeight < 30;
		const time = new Intl.DateTimeFormat(panel.attr('data-locale') || undefined, {hour: '2-digit', minute: '2-digit'});

		events.filter((event) => !SILENT.includes(event.type) && !list.children(`[data-event-id="${event.id}"]`).length).forEach(function(event) {
			const row = assistant.getStepRow(event).attr('data-event-id', event.id);
			if (event.at) {
				row.find('.cb-assistant-step-body').append(cbj('<time class="cb-assistant-app-time"></time>').text(time.format(new Date(event.at * 1000))));
			}
			list.append(row);
		});

		list.children().slice(0, -LISTED).remove();
		panel.find('.cb-assistant-app-did').prop('hidden', list.children().length === 0);

		if (isAtEnd) {
			element.scrollTop = element.scrollHeight;
		}
	};

	const setUnsaved = function(event) {

		const card = panel.find('.cb-assistant-app-unsaved');
		const title = card.find('.cb-assistant-app-unsaved-title');

		waiting = event;
		card.prop('hidden', event === null);

		if (event) {
			title.text((event.type === 'refresh' || !event.label) ? title.attr('data-label-refresh') : title.attr('data-label').replace('%s', event.label));
		}
	};

	// ---- The window that connects an app ---------------------------------------------------------------------

	const showWay = function(dialog, way) {
		dialog.find('[data-way]').each(function() {
			const isIt = this.dataset.way === way;
			this.setAttribute('aria-selected', isIt ? 'true' : 'false');
			this.tabIndex = isIt ? 0 : -1;
		});
		dialog.find('[data-way-panel]').each(function() {
			this.hidden = this.dataset.wayPanel !== way;
		});
	};

	/**
	 * The tabs of the ways to connect, and the buttons that copy: what their data-copy says, or the <code> beside them.
	 *
	 * @param {jQuery} container
	 * @param {string} labelCopied
	 */
	const bindGuide = function(container, labelCopied) {

		container.on('click', '[data-way]', function() {
			showWay(container, this.dataset.way);
		});

		container.on('keydown', '[data-way]', function(event) {
			const step = {ArrowRight: 1, ArrowLeft: -1}[event.key];
			if (step) {
				const tabs = container.find('[data-way]');
				const next = tabs.get((tabs.index(this) + step + tabs.length) % tabs.length);
				event.preventDefault();
				showWay(container, next.dataset.way);
				next.focus();
			}
		});

		container.on('click', '.cb-assistant-app-copy-button', async function() {

			const button = cbj(this);
			const code = button.closest('.cb-assistant-app-copy').find('code').get(0);

			try {
				await navigator.clipboard.writeText(button.attr('data-copy') ?? code.textContent);
				const label = button.find('span');
				if (!button.data('label')) {
					button.data('label', label.text());
				}
				label.text(labelCopied);
				window.clearTimeout(button.data('timer'));
				button.data('timer', window.setTimeout(() => label.text(button.data('label')), 2000));
			}
			catch (error) {
				// No clipboard for the page: selected, so that the keyboard copies it
				window.getSelection().selectAllChildren(code ?? button.prev().get(0) ?? button.get(0));
			}
		});
	};

	const bindConnecting = function() {

		const dialog = panel.find('.cb-assistant-connect-app');
		const element = dialog.get(0);

		if (!element) {
			return;
		}

		cbj(document).on('click', '.cb-assistant-connect-app-open', function() {
			known = shown.slice();
			element.showModal();
			following.expectApp(true);
		});

		element.addEventListener('close', function() {
			known = null;
			following.expectApp(false);
		});

		dialog.on('click', '.cb-assistant-connect-app-close', () => element.close());

		bindGuide(dialog, panel.attr('data-label-copied'));
	};

	return {

		/**
		 * @param {jQuery} thePanel .cb-assistant
		 * @param {Object} theAssistant configbox/adminassistant
		 */
		start: function(thePanel, theAssistant) {

			panel = thePanel;
			assistant = theAssistant;

			showApps(JSON.parse(panel.find('.cb-assistant-app').attr('data-apps') || '[]'));

			bindControls(panel, function(item) {
				showApps(shown.filter((id) => id !== Number(item.attr('data-app-id'))).map(function(id) {
					const other = panel.find(`.cb-assistant-app-item[data-app-id="${id}"]`).attr('data-state');
					return {id: id, isPaused: other === 'paused', isWorking: other === 'working'};
				}));
			});
			bindConnecting();

			document.addEventListener('cbx:assistant-app-steps', function(event) {

				const answer = event.detail;
				const isNew = known !== null && answer.apps.some((app) => !known.includes(app.id));

				showApps(answer.apps);
				if (answer.apps.length) {
					addSteps([...(answer.history ?? []), ...answer.events]);
				}

				if (isNew) {
					panel.find('.cb-assistant-connect-app').get(0).close();
					assistant.setOpen(true, true);
				}
			});

			document.addEventListener('cbx:assistant-app-refused', (event) => setUnsaved(event.detail.event));
			cbj(document).on('cbViewInjected', () => setUnsaved(null));

			panel.on('click', '.cb-assistant-app-unsaved-stay', () => setUnsaved(null));
			panel.on('click', '.cb-assistant-app-unsaved-open', function() {
				const event = waiting;
				setUnsaved(null);
				following.showStepAnyway(event);
			});

			panel.on('change', '.cb-assistant-app-follow', function() {
				assistant.setFollowAlong(this.checked);
			});

			panel.on('click', '.cb-assistant-app-did-toggle', function() {
				const isOpen = this.getAttribute('aria-expanded') !== 'true';
				this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
				panel.find('.cb-assistant-app-steps').prop('hidden', !isOpen);
			});

			panel.on('click', '.cb-assistant-choose-provider', function() {
				panel.addClass('cb-assistant-choosing-provider');
				panel.find('.cb-assistant-choose').prop('hidden', true);
				panel.find('.cb-assistant-choose-form').prop('hidden', false).find('input:checked, button').first().trigger('focus');
			});
		},

		bindGuide: bindGuide,

		/**
		 * The connected apps in a list: everybody's in the settings, one's own on the pages under "AI Assistant".
		 *
		 * @param {jQuery} view
		 */
		initListEach: function(view) {
			const list = view.find('.cb-assistant-app-overview');
			const remove = function(item) {
				item.remove();
				list.find('.cb-assistant-app-none').prop('hidden', list.find('.cb-assistant-app-item').length > 0);
			};
			bindControls(list, remove);
			document.addEventListener('cbx:assistant-app-disconnected', (event) => remove(list.find(`[data-app-id="${event.detail.id}"]`)));
		},

	};

});
