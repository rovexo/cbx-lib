/* global define, window, document, navigator, ClipboardItem, Blob */

/**
 * @module configbox/configurationlinks
 *
 * Links that open the configurator with a configuration in it (ConfigboxConfigurationLinks):
 *   - opens the configuration of the link the visitor came with (#cfg-...)
 *   - keeps the address bar current while selections change, if the store wants that
 *   - the buttons "Copy link" and "Create short link" (views/configuratorpage/tmpl/configurationlinks.php)
 *
 * The server makes the code of the full link; it comes with the page and with every answer to a selection
 * (configurationLinkCode). A page fragment of the platform's own (Magento's #page-2) stands before ours: #page-2--cfg-1...
 *
 * An address this script wrote is not opened again on a reload: the history entry says for which cart position it was
 * written (cbLinkPosition), and the server still has that one.
 *
 * Event on document: cbConfigurationLinkOpened (jQuery), with the server's answer {status, cartPositionId, leftOut,
 * leftOutCount, leftOutQuestions, message, html}, once the page shows the link's configuration.
 */
define(['cbj', 'configbox/server', 'configbox/configurator', 'configbox/pageloader'], function(cbj, server, configurator, pageloader) {

	'use strict';

	const MARK = 'cfg-';
	const SEPARATOR = '--';

	/** After this long without the new page, the finish buttons and selections are let go again. */
	const PAGE_LIMIT_MS = 15000;

	/** @returns {{page: string, code: string}} The platform's page fragment and our code, each '' if there is none */
	const readHash = function() {
		const match = /^#(?:(.*?)--)?cfg-([A-Za-z0-9_-]+)$/.exec(window.location.hash);
		return match ? {page: match[1] ?? '', code: match[2]} : {page: window.location.hash.slice(1), code: ''};
	};

	const getData = (key) => configurator.getConfiguratorData()[key];

	/**
	 * @param {string} code '' for none
	 * @returns {string} The current address with this code
	 */
	const getAddress = function(code) {
		const url = new URL(window.location.href);
		url.hash = [readHash().page, code ? MARK + code : ''].filter(Boolean).join(SEPARATOR);
		return url.href;
	};

	/** Writes the current configuration into the address bar - or takes a link's code out where the store wants none. */
	const updateAddress = function() {
		const code = getData('configurationLinkInUrl') ? (getData('configurationLinkCode') || '') : '';
		if (!code && !readHash().code) {
			return;
		}
		try {
			window.history.replaceState({...window.history.state, cbLinkPosition: configurator.getCartPositionId()}, '', getAddress(code));
		}
		catch (e) {
			// Safari allows 100 changes in 30 seconds; the next selection writes it again
		}
	};

	/** @returns {number} The page the platform's fragment names, else the one shown */
	const getWantedPageId = function() {
		const page = readHash().page;
		const step = page ? Array.from(document.querySelectorAll('.view-configuratorpage .cb-step[data-page-id]')).find((link) => link.hash === '#' + page) : null;
		return parseInt(step?.dataset.pageId ?? configurator.getPageId());
	};

	/**
	 * The note above the questions about the link the visitor opened. Gone with the next page switch.
	 * @param {string} html The server's (configurationlinknotice.php)
	 * @param {string=} text Plain text in its place, for an error
	 */
	const showNotice = function(html, text) {
		document.querySelectorAll('.cb-configuration-link-notice').forEach((notice) => notice.remove());
		// Joomla's body has the class view-configuratorpage as well
		const view = document.querySelector('.kenedo-view.view-configuratorpage');
		if (!(html || text) || !view) {
			return;
		}
		const notice = document.createElement('div');
		notice.className = 'cb-notice cb-configuration-link-notice';
		notice.setAttribute('role', 'status');
		view.prepend(notice);
		// After it is in the page, or a screen reader does not read it
		window.setTimeout(() => {
			if (html) {
				notice.innerHTML = html;
			}
			else {
				notice.textContent = text;
			}
		}, 50);
	};

	/**
	 * Scrolls as far as needed to show the element between the shop's header and the price bar.
	 * @param {Element|null} element
	 */
	const bringIntoView = function(element) {
		const rect = element?.getBoundingClientRect();
		if (!rect?.height) {
			return;
		}
		const padding = 20;
		const above = rect.top - configurator.getTopObstructionHeight() - padding;
		const below = rect.bottom - window.innerHeight + configurator.getBottomObstructionHeight() + padding;
		if (above < 0 || below > 0) {
			// Taller than the room there is: its beginning
			configurator.smoothScrollTo(Math.max(0, window.scrollY + (above < 0 ? above : Math.min(above, below))));
		}
	};

	/** Brings the visitor to a question the note names, on another page if need be. The note stays. */
	const onShowQuestion = function() {

		const questionId = parseInt(this.dataset.questionId);
		const pageId = parseInt(this.dataset.pageId);

		const show = function() {
			// A page flow of the store's own may show it its way
			if (configurator.requestQuestionReveal(questionId, {source: 'configurationlink'})) {
				return;
			}
			const question = document.querySelector('#question-' + questionId);
			bringIntoView(question);
			question?.querySelector('input:not([type="hidden"]):not(:disabled), select, textarea, button')?.focus({preventScroll: true});
		};

		if (!pageId || pageId === parseInt(configurator.getPageId())) {
			show();
			return;
		}

		const html = this.closest('.cb-configuration-link-notice')?.innerHTML ?? '';
		configurator.queueRequest(() => configurator.switchPage(pageId, () => {
			showNotice(html);
			show();
		}, {quiet: true}));

	};

	/**
	 * Opens the configuration of a link. It holds a place in the selection queue until the page shows it, so that a finish
	 * button pressed meanwhile waits.
	 * @param {string} code
	 */
	const open = function(code) {

		configurator.enqueueSelectionRequest(async function(finish) {

			pageloader.start(document.body);

			let response = null;
			try {
				response = await server.request('configuratorpage', 'openConfigurationLink', {
					prod_id: configurator.getProductId(),
					code: code,
					languageTag: server.config.languageTag,
				});
			}
			catch (e) {
				// No answer: told below
			}

			const answer = response?.ok ? response.data : null;
			const error = answer ? '' : (response?.errors?.[0] ?? document.querySelector('[data-cb-configuration-links]')?.dataset.textFailed ?? '');
			const pageId = getWantedPageId();

			let isDone = false;
			const done = function() {
				if (isDone) {
					return;
				}
				isDone = true;
				pageloader.cancel();
				if (answer) {
					updateAddress();
				}
				showNotice(answer?.html ?? '', error);
				finish();
				if (answer) {
					/**
					 * @event cbConfigurationLinkOpened
					 */
					cbj(document).trigger('cbConfigurationLinkOpened', [answer]);
				}
			};

			if (answer?.status === 'opened' || pageId !== parseInt(configurator.getPageId())) {
				window.setTimeout(done, PAGE_LIMIT_MS);
				configurator.switchPage(pageId, done, {quiet: true});
			}
			else {
				done();
			}

		});

	};

	// ---- The two buttons ------------------------------------------------------------------------------

	/**
	 * @param {Element} box
	 * @param {string} text The line under the buttons
	 * @param {boolean=} isError
	 */
	const showStatus = function(box, text, isError) {
		const status = box.querySelector('[data-cb-link-status]');
		if (status) {
			status.textContent = text;
			status.classList.toggle('is-error', Boolean(isError));
		}
	};

	/**
	 * The clipboard holds one thing, so one button at a time says that its link is in there.
	 * @param {Element|null} button
	 */
	const markCopied = function(button) {
		document.querySelectorAll('[data-cb-configuration-links]').forEach((box) => {
			box.querySelectorAll('.is-copied').forEach((other) => other.classList.remove('is-copied'));
			const announcement = box.querySelector('[data-cb-link-announcement]');
			if (announcement) {
				announcement.textContent = (button && box.contains(button)) ? box.dataset.textCopied : '';
			}
		});
		button?.classList.add('is-copied');
	};

	/** The selections changed: what was copied opens the earlier ones */
	const onConfigurationChanged = function() {
		markCopied(null);
		document.querySelectorAll('[data-cb-configuration-links]').forEach((box) => {
			showStatus(box, box.dataset.hasShortLink ? (box.dataset.textOutdated ?? '') : '');
		});
	};

	/**
	 * @param {Promise<string>} text Safari only copies what was asked for during the click, so it gets the promise
	 * @returns {Promise<boolean>} Whether it is in the clipboard
	 */
	const copy = async function(text) {
		try {
			if (typeof ClipboardItem === 'function' && navigator.clipboard?.write) {
				await navigator.clipboard.write([new ClipboardItem({'text/plain': text.then((value) => new Blob([value], {type: 'text/plain'}))})]);
			}
			else {
				await navigator.clipboard.writeText(await text);
			}
			return true;
		}
		catch (e) {
			return false;
		}
	};

	/** @returns {Promise<void>} once no selection is on its way any more */
	const whenSettled = () => new Promise((resolve) => configurator.queueRequest(resolve));

	const getFullLink = async function() {
		await whenSettled();
		const url = new URL(getAddress(getData('configurationLinkCode') || ''));
		// The visitor's own cart line, of no use to anybody else
		url.searchParams.delete('cart_position_id');
		return url.href;
	};

	const onCopyLink = async function() {
		const box = this.closest('[data-cb-configuration-links]');
		markCopied(null);
		const isCopied = await copy(getFullLink());
		if (isCopied) {
			markCopied(this);
		}
		showStatus(box, isCopied ? '' : box.dataset.textNotCopied, !isCopied);
	};

	const onShortLink = async function() {

		const button = cbj(this);
		const box = this.closest('[data-cb-configuration-links]');

		if (configurator.getBtnState(button) === 'processing') {
			return;
		}
		configurator.setBtnState(button, 'processing');
		markCopied(null);
		showStatus(box, '');

		const request = whenSettled().then(() => server.request('configuratorpage', 'createConfigurationLink', {
			cartPositionId: configurator.getCartPositionId(),
			languageTag: server.config.languageTag,
		}));

		const link = request.then((response) => {
			if (!response.ok || !response.data.shortUrl) {
				throw new Error(response.errors?.[0] || box.dataset.textFailed);
			}
			return response.data.shortUrl;
		});

		const isCopied = await copy(link);

		try {
			await link;
			if (isCopied) {
				box.dataset.hasShortLink = '1';
				markCopied(this);
			}
			showStatus(box, isCopied ? (await request).data.message : box.dataset.textNotCopied, !isCopied);
			bringIntoView(box.querySelector('[data-cb-link-status]'));
		}
		catch (e) {
			showStatus(box, e?.message || box.dataset.textFailed, true);
		}

		configurator.setBtnState(button, 'normal');

	};

	/**
	 * @exports configbox/configurationlinks
	 */
	const module = {

		init: function() {

			cbj(document).on('click', '.trigger-copy-configuration-link', onCopyLink);
			cbj(document).on('click', '.trigger-short-configuration-link', onShortLink);
			cbj(document).on('click', '.trigger-show-link-question', onShowQuestion);
			cbj(document).on('click', '.trigger-close-configuration-link-notice', function() {
				this.closest('.cb-configuration-link-notice').remove();
			});

			cbj(document).on('serverResponseReceived', function(event, data) {
				if (typeof data?.configurationLinkCode === 'string') {
					const isChanged = data.configurationLinkCode !== getData('configurationLinkCode');
					configurator.setConfiguratorDataItem('configurationLinkCode', data.configurationLinkCode);
					updateAddress();
					if (isChanged) {
						onConfigurationChanged();
					}
				}
			});

			cbj(document).on('cbPageSwitchEnd', updateAddress);

			// Another link of this product pasted into the address bar, or Back to one: the page does not load anew
			window.addEventListener('popstate', function(event) {
				const code = readHash().code;
				const pageId = event.state?.cbPageId;
				if (code && code !== getData('configurationLinkCode')
					&& (!pageId || parseInt(pageId) === parseInt(configurator.getPageId()))
					&& event.state?.cbLinkPosition !== configurator.getCartPositionId()) {
					open(code);
				}
			});

			const code = readHash().code;

			if (code && window.history.state?.cbLinkPosition !== configurator.getCartPositionId()) {
				open(code);
			}
			else if (code) {
				const pageId = getWantedPageId();
				if (pageId !== parseInt(configurator.getPageId())) {
					configurator.queueRequest(() => configurator.switchPage(pageId, undefined, {quiet: true}));
				}
				else {
					updateAddress();
				}
			}

		},

		/** Opens a link's configuration, for a store's own script: the code is what stands after #cfg- */
		open: open,

		/** @returns {Promise<string>} The full link to the configuration on the page */
		getFullLink: getFullLink,

	};

	return module;

});
