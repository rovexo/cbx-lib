/* global define: false */
/**
 * The builder on the storefront: the bar at the top, the assistant's panel beside the page, and the page that follows
 * what the assistant writes.
 *
 * The page is not reloaded for that. The configurator draws its page again in place (configurator.switchPage(), quiet),
 * a product list its products (configbox/productlist refresh()). Only going to another product loads a page; a running
 * turn carries on at the server meanwhile, and the panel finds it again by its conversation.
 *
 * Events on document: `cbBuilderReady`, `cbBuilderRefreshed` [place], `cbBuilderPointed` [{entity, id}].
 *
 * @module configbox/builder
 * @see configbox/adminassistant  the conversation
 */
define(['cbj', 'configbox/server', 'configbox/adminassistant'], function(cbj, server, assistant) {

	'use strict';

	/** The newest step the page has reacted to, so that a page load does not react to it again */
	const HANDLED_KEY = 'cbBuilderHandledEvent';

	/** Records added since the last message, for their "New" tag */
	const NEW_KEY = 'cbBuilderNewQuestions';

	/** Several writes in a row are one refresh */
	const REFRESH_AFTER_MS = 500;

	/** On the address of the tab "View as a visitor" opens, and in that tab's sessionStorage from then on */
	const PREVIEW_PARAM = 'cb_preview';
	const PREVIEW_KEY = 'cbBuilderPreview';

	const QUESTION = '.view-configuratorpage .question[id^="question-"]';

	let mount = null;
	let isStarted = false;
	let refreshTimer = null;
	let isRefreshing = false;
	/** What to do once the timer is up: {pageId, questionId} */
	let wanted = null;

	/** Questions the assistant wrote since the last refresh @type {Set<number>} */
	const writtenQuestions = new Set();
	/** @type {{entity: string, id: number, label: string}|null} */
	let pointed = null;

	const place = {type: 'other', productId: 0, pageId: 0, listId: 0};

	const read = function(key, fallback) {
		try {
			return JSON.parse(sessionStorage.getItem(key)) ?? fallback;
		}
		catch (e) {
			return fallback;
		}
	};

	const remember = function(key, value) {
		try {
			sessionStorage.setItem(key, JSON.stringify(value));
		}
		catch (e) {
			// Without storage a page load reacts to the last steps once more
		}
	};

	const text = function(key) {
		return document.getElementById('cb-builder-texts')?.content.querySelector('[data-key="' + key + '"]')?.textContent ?? '';
	};

	const copyOf = function(templateId) {
		return document.getElementById(templateId)?.content.firstElementChild.cloneNode(true) ?? null;
	};

	const setBusy = function(button, isBusy) {
		button.disabled = isBusy;
		button.classList.toggle('is-busy', isBusy);
		if (isBusy) {
			button.setAttribute('aria-busy', 'true');
		}
		else {
			button.removeAttribute('aria-busy');
		}
	};

	/** @returns {Promise<Object>} The answer's data; an error message is thrown */
	const ask = async function(controller, task, data) {
		const response = await server.request(controller, task, data);
		if (!response.ok) {
			throw new Error(response.errors.join(' '));
		}
		return response.data;
	};

	// ---- The page follows ------------------------------------------------------------------------------------

	const findQuestion = function(questionId) {
		return document.getElementById('question-' + questionId);
	};

	const scrollTo = function(element) {
		element?.scrollIntoView({behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center'});
	};

	/** Puts the "New" tags and the frame of what is pointed at back: the page's HTML has been exchanged */
	const decorate = function() {

		read(NEW_KEY, []).forEach(function(questionId) {
			const question = findQuestion(questionId);
			if (question && !question.querySelector('.cb-builder-new')) {
				const tag = copyOf('cb-builder-new');
				if (tag) {
					(question.querySelector('.question-heading') ?? question).appendChild(tag);
				}
			}
		});

		// Products of a list that visitors do not see yet
		const hiddenIds = (mount.querySelector('.cb-builder-bar')?.dataset.hiddenProducts ?? '').split(',').filter(Boolean);
		document.querySelectorAll('.cb-builder-hidden').forEach((tag) => tag.remove());

		hiddenIds.forEach(function(productId) {
			document.querySelectorAll('.cb-product-card [data-id="' + productId + '"]').forEach(function(link) {
				const title = link.closest('.cb-product-card').querySelector('.cb-product-card-title');
				const tag = title && !title.querySelector('.cb-builder-hidden') ? copyOf('cb-builder-hidden') : null;
				if (tag) {
					title.appendChild(tag);
				}
			});
		});

		// What it says about buying goes with the bar: is something hidden?
		const isUnreleased = mount.querySelector('[data-cb-builder-state="hidden"], [data-cb-builder-state="changes"], [data-cb-builder-state="copy"]') !== null;
		const finish = document.querySelector('.cb-pricebar-finish');

		document.body.classList.toggle('cb-builder-unreleased', isUnreleased);
		document.querySelectorAll('.cb-builder-unreleased-note').forEach((note) => note.remove());

		if (isUnreleased && finish) {
			const note = copyOf('cb-builder-unreleased-note');
			if (note) {
				finish.before(note);
			}
		}

		if (pointed) {
			showPointed();
		}

	};

	const refreshBar = async function() {
		const html = await server.fetchHtml('adminbuilder', 'getBar', {productId: place.productId, pageId: place.pageId});
		const mode = document.body.classList.contains('cb-builder-pointing') ? 'point' : 'try';
		mount.querySelector('.cb-builder-bar').outerHTML = html;
		setMode(mode);
	};

	const refreshConfigurator = function(pageId) {
		return new Promise(function(resolve) {
			cbrequire(['configbox/configurator'], function(configurator) {

				// A choice of the administrator on its way to the server comes first
				const start = function() {
					if (!configurator.isSettled()) {
						window.setTimeout(start, 100);
						return;
					}
					const focused = document.activeElement?.closest('.view-configuratorpage') ? document.activeElement.id : '';
					configurator.switchPage(pageId, function() {
						place.pageId = pageId;
						if (focused) {
							document.getElementById(focused)?.focus({preventScroll: true});
						}
						resolve();
					}, {quiet: true});
				};

				start();

			});
		});
	};

	const refresh = async function() {

		if (isRefreshing) {
			schedule({});
			return;
		}

		const target = wanted ?? {};
		wanted = null;
		isRefreshing = true;

		try {

			if (place.type === 'configurator') {

				const written = Array.from(writtenQuestions);
				writtenQuestions.clear();

				if (written.length) {
					// Not worth stopping for: the page is right without it, only nothing is preselected
					await ask('adminbuilder', 'applyPreselected', {productId: place.productId, questionIds: written.join(',')}).catch((error) => console.warn(error));
				}

				await refreshConfigurator(target.pageId || place.pageId);
			}
			else if (place.type === 'list') {
				await new Promise(function(resolve) {
					cbrequire(['configbox/productlist'], function(productlist) {
						productlist.refresh().then(resolve, resolve);
					});
				});
			}
			else if (place.type === 'product') {
				window.location.reload();
				return;
			}

			await refreshBar();
			decorate();

			if (target.questionId) {
				scrollTo(findQuestion(target.questionId));
			}

			cbj(document).trigger('cbBuilderRefreshed', [Object.assign({}, place)]);

		}
		finally {
			isRefreshing = false;
		}

	};

	/** @param {{pageId: number=, questionId: number=}} target */
	const schedule = function(target) {
		wanted = Object.assign(wanted ?? {}, target);
		window.clearTimeout(refreshTimer);
		refreshTimer = window.setTimeout(refresh, REFRESH_AFTER_MS);
	};

	const goTo = function(url) {
		if (url) {
			window.location.href = url;
		}
	};

	/** What the administrator looks at and pointed at */
	const getPlace = function() {
		return {
			productId: place.productId,
			pageId: place.type === 'configurator' ? place.pageId : 0,
			listId: place.listId,
			entity: pointed?.entity ?? '',
			id: pointed?.id ?? 0,
		};
	};

	/** Shows a place of the shop: in this page where it is on it, by loading its page otherwise */
	const show = function(target, url) {

		const isHere = place.type === 'configurator' && target.productId === place.productId;

		if (!isHere) {
			goTo(url);
		}
		else if (target.pageId && target.pageId !== place.pageId) {
			schedule({pageId: target.pageId, questionId: target.questionId});
		}
		else if (target.questionId) {
			scrollTo(findQuestion(target.questionId));
		}

	};

	/** A step of the assistant */
	const onEvent = function(event) {

		if (event.id <= read(HANDLED_KEY, 0)) {
			return;
		}

		remember(HANDLED_KEY, event.id);

		const target = event.place;

		// A screen of the back office is a link in the steps, not a place to go
		if (!target) {
			return;
		}

		if (event.type === 'navigate') {
			show(target, event.url);
			return;
		}

		if (event.type !== 'record_written') {
			return;
		}

		if (event.verb === 'created' && event.entity === 'question') {
			remember(NEW_KEY, read(NEW_KEY, []).concat(event.recordId));
		}

		if (event.verb === 'deleted' && event.entity === 'product' && target.productId === place.productId) {
			goTo(mount.getAttribute('data-home-url') || '/');
			return;
		}

		const isThisProduct = target.productId && target.productId === place.productId;

		// The page shown is gone: the product's own address leads to its first one
		if (isThisProduct && event.verb === 'deleted' && event.entity === 'page' && target.pageId === place.pageId) {
			goTo(event.url || mount.getAttribute('data-home-url') || '/');
			return;
		}

		if (isThisProduct && place.type === 'configurator') {
			if (target.questionId && event.verb !== 'deleted') {
				writtenQuestions.add(target.questionId);
			}
			schedule(event.verb === 'created' ? {pageId: target.pageId, questionId: target.questionId} : {});
			return;
		}

		// A product gets something to look at with its first page. Until then its list shows it.
		if (target.pageId && event.verb !== 'deleted') {
			goTo(event.url);
			return;
		}

		if (place.type === 'list' || isThisProduct) {
			schedule({});
		}

	};

	// ---- Point at it -----------------------------------------------------------------------------------------

	const setMode = function(mode) {
		document.body.classList.toggle('cb-builder-pointing', mode === 'point');
		mount.querySelectorAll('.cb-builder-mode').forEach(function(button) {
			button.setAttribute('aria-pressed', button.dataset.mode === mode ? 'true' : 'false');
		});
		if (mode !== 'point') {
			clearPointed(false);
		}
	};

	/** @returns {{entity: string, id: number}|null} What of the catalogue an element of the page belongs to */
	const identify = function(element) {

		const number = function(value) {
			return parseInt(String(value ?? '').replace(/^\D+/, ''), 10) || 0;
		};

		const answer = element.closest('.view-configuratorpage .answer[id^="answer-"]');
		if (answer) {
			return {entity: 'answer', id: number(answer.id)};
		}

		const question = element.closest(QUESTION);
		if (question) {
			return {entity: 'question', id: number(question.id)};
		}

		const card = element.closest('[id^="cb-product-"]');
		if (card) {
			return {entity: 'product', id: number(card.id)};
		}

		if (element.closest('.cb-configurator-title') && place.pageId) {
			return {entity: 'page', id: place.pageId};
		}

		return null;

	};

	const findPointed = function() {
		const ids = {
			answer: 'answer-',
			question: 'question-',
			product: 'cb-product-',
		};
		return ids[pointed.entity]
			? document.getElementById(ids[pointed.entity] + pointed.id)
			: document.querySelector('.cb-configurator-title');
	};

	const removeFrame = function() {
		document.querySelectorAll('.cb-builder-pointed').forEach((element) => element.classList.remove('cb-builder-pointed'));
		document.querySelectorAll('.cb-builder-toolbar').forEach((element) => element.remove());
	};

	const showPointed = async function() {

		removeFrame();

		const element = findPointed();

		if (!element) {
			return;
		}

		element.classList.add('cb-builder-pointed');

		const asked = pointed;
		const html = await server.fetchHtml('adminbuilder', 'getToolbar', Object.assign({productId: place.productId}, {entity: asked.entity, id: asked.id}));

		// Something else was pointed at meanwhile, or the page was drawn again
		if (pointed !== asked || !element.isConnected || document.querySelector('.cb-builder-toolbar')) {
			return;
		}

		const toolbar = cbj(cbj.parseHTML(html)).filter('.cb-builder-toolbar').get(0);

		if (!toolbar) {
			return;
		}

		// Under the whole question, also for one of its answers: a tile has no room
		const anchor = element.closest(QUESTION) ?? element;
		if (anchor === element && asked.entity === 'page') {
			anchor.after(toolbar);
		}
		else {
			anchor.appendChild(toolbar);
		}

		// The price bar stands over the lower end of the page
		if (toolbar.getBoundingClientRect().bottom > window.innerHeight - 110) {
			scrollTo(anchor);
		}

		pointed.label = toolbar.dataset.label;
		showChip();
		cbj(document).trigger('cbBuilderPointed', [{entity: asked.entity, id: asked.id}]);

	};

	const showChip = function() {

		document.querySelectorAll('.cb-builder-chip').forEach((element) => element.remove());
		const input = document.querySelector('.cb-assistant-input');

		if (!input) {
			return;
		}

		input.dataset.placeholder = input.dataset.placeholder ?? input.placeholder;
		input.placeholder = pointed ? text('placeholder') : input.dataset.placeholder;

		if (pointed) {
			const chip = copyOf('cb-builder-chip');
			chip.querySelector('.cb-builder-chip-text').textContent = pointed.label;
			// In the panel's context line, where the back office shows "This screen: …"
			const context = document.querySelector('.cb-assistant-context');
			if (context) {
				context.append(chip);
			}
			else {
				document.querySelector('.cb-assistant-composer-box').before(chip);
			}
		}

	};

	const clearPointed = function(isSent) {
		pointed = null;
		removeFrame();
		if (!isSent || document.querySelector('.cb-builder-chip')) {
			showChip();
		}
	};

	const isPartOfBuilder = function(element) {
		return element.closest('[data-cb-builder], .cb-builder-toolbar, .cb-dialog-host, .modal') !== null;
	};

	/** In "Point at it" a click on the page chooses, and does nothing else */
	const onClickCaptured = function(event) {

		if (!document.body.classList.contains('cb-builder-pointing') || !(event.target instanceof Element) || isPartOfBuilder(event.target)) {
			return;
		}

		const found = identify(event.target);

		if (!found) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		// A label sends a second click to its field
		if (event.type === 'click' && !(pointed?.entity === found.entity && pointed?.id === found.id)) {
			pointed = Object.assign({label: ''}, found);
			showPointed();
		}

	};

	const onToolbarClick = async function(event) {

		const button = event.target.closest('.cb-builder-ask, .cb-builder-move, .cb-builder-delete');

		if (!button) {
			return;
		}

		event.preventDefault();

		if (button.classList.contains('cb-builder-ask')) {
			assistant.prepareMessage('');
			return;
		}

		const record = {entity: pointed.entity, id: pointed.id};
		const isDeletion = button.classList.contains('cb-builder-delete');

		if (isDeletion) {
			const dialog = await new Promise((resolve) => cbrequire(['configbox/dialog'], resolve));
			if (await dialog.open('cb-dialog-builder-delete', button.dataset.text) === false) {
				return;
			}
		}

		setBusy(button, true);

		try {

			const answer = await ask('adminbuilder', isDeletion ? 'deleteRecord' : 'moveUp', Object.assign({listId: place.listId}, record));

			if (isDeletion) {
				clearPointed(false);
			}

			// The steps at the top are not part of what the configurator draws again
			if (record.entity === 'page') {
				if (answer.redirectUrl) {
					goTo(answer.redirectUrl);
				}
				else {
					window.location.reload();
				}
				return;
			}

			schedule({});
		}
		catch (error) {
			assistant.prepareMessage('');
			assistant.renderError(error.message);
		}
		finally {
			setBusy(button, false);
		}

	};

	// ---- The bar ---------------------------------------------------------------------------------------------

	const openReleaseDialog = async function(button) {

		setBusy(button, true);

		try {

			const [bootstrap, dialogHost] = await new Promise(function(resolve) {
				cbrequire(['bootstrap', 'configbox/dialogHost'], function(first, second) {
					resolve([first, second]);
				});
			});
			const html = await server.fetchHtml('adminbuilder', 'getReleaseDialog', {productId: place.productId});
			const element = cbj(cbj.parseHTML(html)).filter('.modal').get(0);
			const dialogElement = dialogHost.add(element);
			const modal = new bootstrap.Modal(element);

			element.addEventListener('hidden.bs.modal', function() {
				modal.dispose();
				dialogElement.remove();
				mount.querySelector('.cb-builder-release')?.focus();
			});

			element.querySelector('.cb-builder-lists-search')?.addEventListener('input', function() {
				const query = this.value.trim().toLowerCase();
				element.querySelectorAll('.cb-builder-list').forEach(function(list) {
					list.hidden = !list.textContent.toLowerCase().includes(query);
				});
			});

			element.querySelector('.cb-builder-translate')?.addEventListener('click', function() {
				const request = text('translate').replace('%s', this.dataset.languages);
				modal.hide();
				assistant.prepareMessage(request);
			});

			element.querySelector('.cb-builder-release-now').addEventListener('click', async function() {

				const problem = element.querySelector('.cb-builder-release-error');
				const listIds = Array.from(element.querySelectorAll('.cb-builder-list input:checked')).map((input) => input.value);

				problem.hidden = true;
				setBusy(this, true);

				try {
					const answer = await ask('adminbuilder', 'release', {productId: place.productId, pageId: place.pageId, listIds: listIds.join(',')});
					remember(NEW_KEY, []);

					// A working copy is gone now, and the product has its changes
					if (answer.redirectUrl) {
						goTo(answer.redirectUrl);
						return;
					}

					modal.hide();
					document.querySelectorAll('.question .cb-builder-new').forEach((tag) => tag.remove());
					await refreshBar();
					decorate();
				}
				catch (error) {
					problem.textContent = error.message;
					problem.hidden = false;
					setBusy(this, false);
				}

			});

			modal.show();

		}
		finally {
			setBusy(button, false);
		}

	};

	/** From the product to its working copy, or back where that one is discarded */
	const switchToCopy = async function(button, task) {

		setBusy(button, true);

		try {
			const answer = await ask('adminbuilder', task, {productId: place.productId, pageId: place.pageId});
			goTo(answer.redirectUrl);
		}
		catch (error) {
			setBusy(button, false);
			assistant.setOpen(true, false);
			assistant.renderError(error.message);
		}

	};

	const onBarClick = async function(event) {

		const button = event.target.closest('button, a.cb-builder-visitor-view');

		if (!button) {
			return;
		}

		if (button.matches('.cb-builder-mode')) {
			setMode(button.dataset.mode);
		}
		else if (button.matches('.cb-builder-release')) {
			openReleaseDialog(button);
		}
		else if (button.matches('.cb-builder-chip-remove')) {
			clearPointed(false);
		}
		else if (button.matches('.cb-builder-visitor-view')) {
			// A link into a new tab; the address of the page at hand goes in just before the browser follows it
			const url = new URL(window.location.href);
			url.searchParams.set(PREVIEW_PARAM, '1');
			url.hash = '';
			button.href = url.href;
		}
		else if (button.matches('.cb-builder-start-copy')) {
			switchToCopy(button, 'startWorkingCopy');
		}
		else if (button.matches('.cb-builder-discard-copy')) {
			const dialog = await new Promise((resolve) => cbrequire(['configbox/dialog'], resolve));
			if (await dialog.open('cb-dialog-builder-discard', button.dataset.text) !== false) {
				switchToCopy(button, 'discardWorkingCopy');
			}
		}
		else if (button.matches('.cb-builder-close')) {
			setBusy(button, true);
			const answer = await ask('builder', 'close', {});
			window.location.href = answer.redirectUrl;
		}

	};

	/** The place, from the page where it knows better than the address */
	const readPlace = function() {

		place.type = mount.dataset.pageType;
		place.productId = parseInt(mount.dataset.productId, 10) || 0;
		place.pageId = parseInt(mount.dataset.pageId, 10) || 0;
		place.listId = parseInt(mount.dataset.listId, 10) || 0;

		if (place.type === 'configurator' && !document.querySelector('.view-configuratorpage #configurator-data')) {
			place.type = 'other';
		}

	};

	/**
	 * "View as a visitor" is a tab of its own: the shop as it is once everything hidden is released, without the
	 * builder. The address opens it, sessionStorage keeps it while the administrator looks around in that tab.
	 *
	 * @returns {boolean}
	 */
	const isPreview = function() {
		const url = new URL(window.location.href);
		if (url.searchParams.has(PREVIEW_PARAM)) {
			remember(PREVIEW_KEY, true);
			url.searchParams.delete(PREVIEW_PARAM);
			window.history.replaceState(window.history.state, '', url.href);
		}
		return read(PREVIEW_KEY, false) === true;
	};

	const startPreview = async function() {
		mount.innerHTML = '';
		document.body.prepend(mount);
		mount.innerHTML = await server.fetchHtml('adminbuilder', 'getPreviewBar', {productId: place.productId, pageId: place.pageId});
		mount.querySelector('.cb-builder-preview-close')?.addEventListener('click', function() {
			remember(PREVIEW_KEY, false);
			window.location.reload();
		});
		mount.setAttribute('data-cb-builder-preview', '');
	};

	const module = {

		init: async function() {

			mount = document.querySelector('[data-cb-builder]');

			if (!mount || isStarted) {
				return;
			}

			isStarted = true;
			readPlace();

			if (isPreview()) {
				await startPreview();
				return;
			}

			document.body.classList.add('cb-builder-on');

			const html = await server.fetchHtml('adminbuilder', 'getPanel', {productId: place.productId, pageId: place.pageId});
			mount.innerHTML = html;

			mount.addEventListener('click', onBarClick);
			document.addEventListener('click', onClickCaptured, true);
			document.addEventListener('mousedown', onClickCaptured, true);
			document.addEventListener('click', function(event) {
				if (event.target instanceof Element && event.target.closest('.cb-builder-toolbar')) {
					onToolbarClick(event);
				}
			});
			document.addEventListener('keydown', function(event) {
				if (event.key === 'Escape' && pointed) {
					clearPointed(false);
				}
			});

			// The visitor changed the configurator page themselves
			cbj(document).on('cbPageSwitchEnd', function(event, pageId) {
				place.pageId = parseInt(pageId, 10) || place.pageId;
				if (!isRefreshing) {
					decorate();
				}
			});

			// The administrator's own Claude app is followed here too
			cbrequire(['configbox/assistantapp'], function(assistantApp) {
				assistantApp.followInBuilder({
					getPlace: getPlace,
					onEvent: onEvent,
					refresh: function() {
						schedule({});
					},
				});
			});

			if (mount.querySelector('.cb-assistant')) {
				assistant.startPanel({
					layoutKey: 'cbBuilderPanelOpen',
					getPlace: getPlace,
					// The header's "Sees: Builder · Oak desk"
					getSeesLabel: function() {
						const builder = document.querySelector('.cb-builder-bar')?.getAttribute('aria-label') ?? '';
						const heading = document.querySelector('main h1, .configbox-product-title, h1')?.textContent.replace(/\s+/g, ' ').trim() ?? '';
						return [builder, heading].filter(Boolean).join(' · ');
					},
					navigate: goTo,
					onEvent: onEvent,
					// "Show me" in What I changed, and the page read again after Undo all
					showPlace: show,
					refresh: function() {
						schedule({});
					},
					onSend: function() {
						remember(NEW_KEY, []);
						document.querySelectorAll('.question .cb-builder-new').forEach((tag) => tag.remove());
						clearPointed(true);
					},
				});

				// Building starts with the conversation, so it is open until it is closed
				if (window.matchMedia('(min-width: 992px)').matches && !localStorage.getItem('cbBuilderPanelOpen')) {
					assistant.setOpen(true, false);
				}
			}

			decorate();
			mount.setAttribute('data-cb-builder-ready', '1');
			cbj(document).trigger('cbBuilderReady');

		},

	};

	return module;

});
