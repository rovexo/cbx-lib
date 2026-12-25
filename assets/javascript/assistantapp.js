/* global define: false, cbrequire: false */
/**
 * The browser follows the administrator's own Claude app (ConfigboxAssistantApp): this tab reports what it shows, gets
 * the app's steps, and carries them out when it is the tab the administrator used last.
 *
 * A step is reported as done only once the screen shows it, because the app's tool waits for that report and tells the
 * app what the administrator now sees.
 *
 * Without a connected app the server is asked once per page and whenever the tab gets the focus back.
 *
 * Events on document, both also for a store's own scripts:
 *   cbx:assistant-app-steps    {apps, events, history, isWorking, isPaused}  after every report; apps is empty without one
 *   cbx:assistant-app-refused  {event}  a step was not carried out, because the form has unsaved input
 *
 * @module configbox/assistantapp
 * @see helpers/assistanttabs.php
 */
define(['cbj', 'configbox/server', 'configbox/adminassistantpage'], function(cbj, server, page) {
	'use strict';

	/** While the app works, a moment after, and otherwise */
	const BUSY_INTERVAL = 1200;
	const IDLE_INTERVAL = 3000;
	const BUSY_FOR = 60000;

	/** Between two tries when the server does not answer properly, at most */
	const LONGEST_PAUSE = 30000;

	/** A screen that does not come in this time is not waited for */
	const SCREEN_TIMEOUT = 8000;

	const TAB_KEY = 'cbAssistantTab';
	const LAST_KEY = 'cbAssistantTabStep';
	const REFUSED_LIMIT = 20;

	/** The builder's side, null in the back office @type {{getPlace: function, onEvent: function, refresh: function}|null} */
	let builder = null;

	let isStarted = false;
	let isLeaving = false;
	let isReporting = false;
	let isConnected = false;

	/** Whether the connect window is open and the app is expected any moment */
	let isExpected = false;

	/** Whether the page has asked for the steps before it was loaded */
	let hasHistory = false;
	let timer = null;
	let busyUntil = 0;

	/** Reports in a row that got no proper answer. The tab asks again, each time a little later. */
	let failures = 0;

	let sentScreen = '';

	/** Whether the form on the screen has input that is not saved */
	let isUnsaved = false;

	/** Whether the values being put into the form come from the app, and what it is called */
	let isProposing = false;
	let appName = '';

	/** Steps that were not carried out because of that @type {number[]} */
	const refused = [];

	const wait = function(ms) {
		return new Promise((resolve) => window.setTimeout(resolve, ms));
	};

	const getTabKey = function() {
		let key = sessionStorage.getItem(TAB_KEY);
		if (!key) {
			key = Array.from(window.crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
			sessionStorage.setItem(TAB_KEY, key);
		}
		return key;
	};

	/** @returns {boolean} */
	const hasUnsavedInput = function() {
		const root = page.getRoot();
		return isUnsaved && root.querySelector('.cb-form') !== null;
	};

	/** @returns {boolean} The switch in the panel's header; on where there is no panel */
	const isFollowAlongOn = function() {
		return document.querySelector('.cb-assistant')?.dataset.followAlong !== '0';
	};

	const readScreen = function() {
		const screen = builder ? {} : page.readScreen();
		screen.locale = document.querySelector('.cb-assistant')?.dataset.locale ?? '';
		screen.follow = isFollowAlongOn();
		screen.unsaved = !builder && hasUnsavedInput();
		screen.refused = refused.slice(-REFUSED_LIMIT);
		return JSON.stringify(screen);
	};

	// ---- Carrying out a step ---------------------------------------------------------------------------------

	const withAssistant = function(run) {
		return new Promise(function(resolve) {
			cbrequire(['configbox/adminassistant'], function(assistant) {
				resolve(run(assistant));
			});
		});
	};

	const loadScreen = function(url, isSameScreen) {
		return Promise.race([
			new Promise(function(resolve) {
				cbrequire(['kenedo'], function(kenedo) {
					kenedo.loadSubview(url, null, resolve, isSameScreen);
				});
			}),
			wait(SCREEN_TIMEOUT),
		]);
	};

	const scrollPage = function(to, target) {

		const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
		const step = Math.round(window.innerHeight * 0.8);

		if (to === 'part' || to === 'field') {
			const root = page.getRoot();
			const element = (to === 'part')
				? root.querySelector(`[data-cb-part="${CSS.escape(target)}"]`)
				: page.findWrappers(root).find((found) => found.name === target)?.wrapper;
			element?.scrollIntoView({behavior: behavior, block: 'center'});
			return;
		}

		const top = {top: 0, bottom: document.documentElement.scrollHeight, up: window.scrollY - step, down: window.scrollY + step}[to];
		window.scrollTo({top: top, behavior: behavior});
	};

	/** @returns {Promise<boolean>} False when the administrator's unsaved input was in the way */
	const carryOut = async function(event) {

		if (event.type === 'scroll' && event.data) {
			scrollPage(event.data.to, event.data.target);
			await wait(400);
			return true;
		}

		// Into the builder on the storefront, or back: the page that opens reports the step
		if (event.type === 'navigate' && event.leaves) {
			if (!builder && hasUnsavedInput()) {
				return false;
			}
			if (isFollowAlongOn()) {
				window.location.href = event.url;
				await wait(SCREEN_TIMEOUT);
			}
			return true;
		}

		if (builder) {
			if (event.type === 'refresh') {
				await Promise.race([
					new Promise((resolve) => {
						cbj(document).one('cbBuilderRefreshed', resolve);
						builder.refresh();
					}),
					wait(SCREEN_TIMEOUT),
				]);
			}
			else {
				builder.onEvent(event);
				// Another page of the shop: that one reports the step, when it is there
				await wait(150);
				if (isLeaving) {
					await wait(SCREEN_TIMEOUT);
				}
			}
			return true;
		}

		if (event.type === 'navigate') {

			if (event.tree) {
				await withAssistant((assistant) => assistant.openTreeBranch(event.tree));
			}

			if (!event.url) {
				return true;
			}

			if (hasUnsavedInput()) {
				return false;
			}

			if (isFollowAlongOn()) {
				await loadScreen(event.url);
			}
			return true;
		}

		if (event.type === 'refresh') {

			await withAssistant((assistant) => assistant.openTreeBranch({}));

			if (hasUnsavedInput()) {
				return false;
			}

			const top = window.scrollY;
			await loadScreen(window.location.href, true);
			window.scrollTo({top: top});
			return true;
		}

		// Outlining a part, proposals on the form, a draft: what the panel does for its own assistant
		if (event.data) {
			isProposing = (event.type === 'propose');
			await withAssistant((assistant) => assistant.applyPageEvent(event, true));
			isProposing = false;
		}

		return true;
	};

	// ---- Reporting -------------------------------------------------------------------------------------------

	const schedule = function() {
		window.clearTimeout(timer);
		if (failures) {
			timer = window.setTimeout(report, Math.min(failures * IDLE_INTERVAL, LONGEST_PAUSE));
		}
		else if (isConnected || isExpected) {
			timer = window.setTimeout(report, Date.now() < busyUntil ? BUSY_INTERVAL : IDLE_INTERVAL);
		}
	};

	const report = async function() {

		if (isReporting) {
			return;
		}

		isReporting = true;
		window.clearTimeout(timer);

		let hasNews = false;

		try {

			const last = sessionStorage.getItem(LAST_KEY);
			const screen = readScreen();
			const data = {
				tab: getTabKey(),
				surface: builder ? 'builder' : 'backoffice',
				isUsed: (document.hasFocus() || (sentScreen === '' && document.visibilityState === 'visible')) ? 1 : 0,
				lastEventId: last ?? '',
				place: JSON.stringify(builder ? builder.getPlace() : {}),
				withHistory: hasHistory ? 0 : 1,
			};

			// The screen is long and mostly the same as before
			if (screen !== sentScreen) {
				data.screen = screen;
			}

			const response = await server.sendRequest('adminassistantapp', 'report', data);

			// The server had a hiccup; that says nothing about the connection
			if (response.status >= 500) {
				throw new Error(`Status ${response.status}`);
			}

			failures = 0;

			if (!response.ok || !response.data.isConnected) {
				isConnected = false;
				hasHistory = false;
				document.dispatchEvent(new CustomEvent('cbx:assistant-app-steps', {detail: {apps: [], events: []}}));
				return;
			}

			isConnected = true;
			hasHistory = true;
			sentScreen = screen;

			const answer = response.data;
			appName = answer.app || answer.apps[0].name;

			if (answer.isWorking) {
				busyUntil = Date.now() + BUSY_FOR;
			}

			if (last === null) {
				sessionStorage.setItem(LAST_KEY, String(answer.lastEventId));
			}

			for (const event of answer.events) {

				// Before it is carried out: a step can load another page, which goes on from here
				sessionStorage.setItem(LAST_KEY, String(event.id));

				if (answer.isFollowing && event.isLive && await carryOut(event) === false) {
					refused.push(event.id);
					document.dispatchEvent(new CustomEvent('cbx:assistant-app-refused', {detail: {event: event}}));
				}
				hasNews = true;
			}

			document.dispatchEvent(new CustomEvent('cbx:assistant-app-steps', {detail: answer}));
		}
		catch (error) {
			// The next report tries again
			failures++;
			window.console.warn('The connected app could not be followed.', error);
		}
		finally {
			isReporting = false;
			schedule();
		}

		// The app waits to hear that it is done
		if (hasNews) {
			report();
		}
	};

	const start = function() {

		if (isStarted) {
			return;
		}

		isStarted = true;

		window.addEventListener('focus', report);
		window.addEventListener('beforeunload', function() {
			isLeaving = true;
		});
		window.addEventListener('pagehide', function() {
			if (isConnected) {
				const data = new URLSearchParams({option: 'com_configbox', controller: 'adminassistantapp', task: 'leave', output_mode: 'view_only', tab: getTabKey(), cb_form_token: server.config.formToken});
				navigator.sendBeacon(server.endpointUrl('adminassistantapp', 'leave'), data);
			}
		});
		document.addEventListener('visibilitychange', function() {
			if (document.visibilityState === 'visible') {
				report();
			}
		});

		report();
	};

	return {

		/** Notices what the administrator types into a form, so that no step of an assistant throws it away. */
		watchForm: function() {

			// Only what the person types counts, not what scripts set while a form is prepared
			['input', 'change'].forEach(function(name) {
				document.addEventListener(name, function(event) {
					if (event.isTrusted && event.target.closest('.configbox-ajax-target .cb-form')) {
						isUnsaved = true;
					}
				}, true);
			});

			document.addEventListener('cbx:assistant-proposal', function(event) {
				isUnsaved = isUnsaved || event.detail?.action === 'accepted';

				const by = event.target.querySelector(':scope > .cb-assistant-proposal-head .cb-assistant-proposal-by');
				const label = document.querySelector('.cb-assistant-app')?.dataset.labelProposed;
				if (isProposing && by && label) {
					by.textContent = label.replace('%s', appName);
				}
			});

			cbj(document).on('cbViewInjected', function() {
				isUnsaved = false;
			});

			cbrequire(['kenedo'], function(kenedo) {
				kenedo.registerAfterFormSave(function() {
					isUnsaved = false;
				});
			});
		},

		followInBackOffice: function() {
			start();
		},

		/**
		 * A step of the panel's own assistant that moves or redraws the page: scroll, refresh.
		 *
		 * @param {Object} event
		 * @returns {Promise<boolean>} False when unsaved input was in the way
		 */
		showStep: function(event) {
			return carryOut(event);
		},

		/**
		 * A step that was left out because of unsaved input, now that the administrator wants it: the input is dropped.
		 *
		 * @param {Object} event
		 * @returns {Promise<boolean>}
		 */
		showStepAnyway: function(event) {
			isUnsaved = false;
			const position = refused.indexOf(event.id);
			if (position !== -1) {
				refused.splice(position, 1);
			}
			return carryOut(event);
		},

		/**
		 * The connect window opened or closed: ask regularly whether the app is there.
		 *
		 * @param {boolean} isOpen
		 */
		expectApp: function(isOpen) {
			isExpected = isOpen;
			if (isOpen) {
				report();
			}
		},

		/** Reports now, after the administrator paused or ended an app. */
		report: report,

		/** @param {{getPlace: function, onEvent: function, refresh: function}} host */
		followInBuilder: function(host) {
			builder = host;
			start();
		},

	};

});
