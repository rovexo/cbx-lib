/* global console, cbrequire: false */
/* jshint -W116 */
/**
 * @module configbox/configurator
 */
import cbj from 'cbj';
import server from 'configbox/server';
import store from 'configbox/store';

var configurator = {};

/**
 * Whether a selection round-trip is open.
 *
 * KEPT AS A BOOLEAN for the callers that already read it (queueRequest below, and customization
 * code in the wild). It is now derived from requestsInFlight rather than being the source of
 * truth: two overlapping requests used to leave it false as soon as the FIRST answer arrived,
 * which is what isSettled() exists to get right.
 *
 * @type {boolean}
 */
configurator.requestInProgress = false;

/**
 * Selection round-trips started but not yet answered.
 * @type {number}
 */
configurator.requestsInFlight = 0;

/**
 * Timestamp until which an observed change may still turn into a request that has not started.
 * @type {number}
 */
configurator.settleWindowUntil = 0;

/**
 * How long a change keeps the configurator "unsettled" before its request is sent. Covers the
 * text-box/textarea debounce (400 ms in configbox/questions) plus slack.
 * @type {number}
 */
configurator.settleWindowMs = 600;

/**
 * How many selection round-trips have COMPLETED since the page loaded.
 *
 * Monotonic, and the point of it: "is anything in flight?" cannot tell "no request yet" from
 * "request already finished". A caller that must know a specific round-trip happened reads this
 * before acting and waits for it to advance - which is the difference between waiting for an
 * outcome and sleeping for a guessed number of milliseconds.
 *
 * @type {number}
 */
configurator.settledCount = 0;

/**
 * True when nothing is in flight and no observed change is still waiting to be sent.
 *
 * The honest "is the configurator idle" question, in one call. Browser tests are the obvious
 * consumer - a test that polls this instead of sleeping neither flakes on a slow machine nor
 * wastes a fixed wait on a fast one - but the Magento submit guard asks exactly the same
 * question of exactly the same signals (configbox/m2), and any integration that must not act
 * mid-round-trip needs it too.
 *
 * @returns {boolean}
 */
configurator.isSettled = function() {
	return (
		configurator.requestsInFlight === 0 &&
		queuedSelectionRequests === 0 &&
		Date.now() >= configurator.settleWindowUntil &&
		configurator.hasScheduledSelectionSends() === false
	);
};

/**
 * Assigns event handlers for configurator pages and does any initialization of stuff on the configurator page.
 */
configurator.initConfiguratorPage = function() {

	// THE IN-FLIGHT BOOKKEEPING GOES FIRST. jQuery fires a document event's handlers in the
	// order they were bound and stops at the first that throws; bound after
	// processServerResponse (where it used to sit), one exception there - or in any
	// customization's handler - left requestsInFlight one too high for the rest of the page,
	// isSettled() false, the Magento submit guard waiting and the accordion deferring.
	cbj(document).on('serverRequestSent', function() {
		configurator.requestsInFlight += 1;
		configurator.settleWindowUntil = 0;
		configurator.requestInProgress = true;
	});

	cbj(document).on('serverResponseReceived', function() {
		// Never below zero: a response without a matching send (a retry, a handler bound twice)
		// would otherwise drive the count negative and isSettled() would answer true forever.
		configurator.requestsInFlight = Math.max(0, configurator.requestsInFlight - 1);
		configurator.requestInProgress = (configurator.requestsInFlight > 0);
		configurator.settledCount += 1;
	});

	// Handler for when we got the response from a configurator selection update
	cbj(document).on('serverResponseReceived', this.processServerResponse);

	// Handler for when required questions on whole product don't have a selection
	cbj(document).on('cbRequiredProductSelectionsMissing', this.onRequiredProductSelectionsMissing);

	// Handler for when all required questions whole product have a selection
	cbj(document).on('cbRequiredProductSelectionsMade', this.onRequiredProductSelectionsMade);

	// Handler for when required questions on page don't have a selection
	cbj(document).on('cbRequiredPageSelectionsMissing', this.onRequiredPageSelectionsMissing);

	// Handler for when all required questions on page have a selection
	cbj(document).on('cbRequiredPageSelectionsMade', this.onRequiredPageSelectionsMade);

	// Handler to send the form when the user changes the currency dropdown in the currency block
	cbj(document).on('change', '#currency_id', this.onChangeCurrency);

	// Handler to change the selection overview block when a selection changes
	cbj(document).on('cbSelectionChange', this.blockPricing.updateSelection);

	// Handler to change the visualization when a selection changes
	cbj(document).on('cbSelectionChange', this.blockVisualization.updateVisualization);

	// Handler to update prices in selection block when the pricing changes
	cbj(document).on('cbPricingChange', this.blockPricing.updatePricing);

	// Handler to update answer prices when pricing changes
	cbj(document).on('cbPricingChange', this.updateAnswerPrices);

	// Handler to update pricing data in configurator page data
	cbj(document).on('cbPricingChange', this.updatePricingInConfiguratorData);

	// Handler for add to cart - validates selections etc
	cbj(document).on('click', '.trigger-add-to-cart', this.onAddToCart);

	// A switched-in page shows what is stored - entries the server refused on the page before are gone.
	cbj(document).on('cbPageSwitchEnd', function() {
		Object.keys(rejectedEntries).forEach(function(key) {
			delete rejectedEntries[key];
		});
		// The same for answers that could not be saved. One of another page stays on the list: it is
		// sent again, and finishing waits for it.
		Object.keys(unsavedSelections).forEach(function(key) {
			if (configurator.getQuestionDiv(key).length !== 0) {
				delete unsavedSelections[key];
			}
		});
	});

	// The server chose another answer, or the question no longer applies: nothing is left to save
	cbj(document).on('cbSystemSelectionChange cbQuestionDeactivation', function(event, questionId) {
		if (configurator.hasUnsavedSelections(questionId)) {
			delete unsavedSelections[String(questionId)];
			configurator.clearValidationError(questionId);
		}
	});

	// A finish button stays busy while the next page loads (see onAddToCart). Coming back to this page
	// with the browser's Back button can show it from the back/forward cache, still busy: give it back.
	window.addEventListener('pageshow', function(event) {
		if (event.persisted) {
			cbj('.trigger-add-to-cart.is-busy, .trigger-add-to-quote.is-busy').each(function() {
				configurator.setBtnState(cbj(this), 'normal');
			});
		}
	});

	// Handles clicks on nav tabs and next/prev buttons
	cbj(document).on('click', '.trigger-switch-page', this.onPageNavClick);

	// Handlers for configurator page edit popover
	cbj(document).on('click', '.trigger-show-page-edit-buttons', this.showPageEditButtons);
	cbj(document).on('click', '.trigger-hide-page-edit-buttons', this.hidePageEditButtons);

	// Handlers for question/answer activation/deactivation
	cbj(document).on('cbQuestionActivation', 		this.onQuestionActivation);
	cbj(document).on('cbQuestionDeactivation', 		this.onQuestionDeactivation);
	cbj(document).on('cbAnswerActivation', 			this.onAnswerActivation);
	cbj(document).on('cbAnswerDeactivation', 		this.onAnswerDeactivation);

	// A change may still become a request that has not been sent yet - a text question commits on a
	// DEBOUNCED keyup, so there is a real window where the user has typed, nothing is in flight,
	// and the configurator is nonetheless not settled. Opening a window here is what makes
	// isSettled() answer "no" during it.
	cbj(document).on('input change', '.view-configuratorpage :input', function() {
		configurator.settleWindowUntil = Date.now() + configurator.settleWindowMs;
	});

	// Floor. When ConfigBox's own jQuery reports no activity at all, nothing but the selection
	// queue can still be busy - this is what stops a failed or aborted request from making the
	// configurator look busy forever, which for a waiting caller is indistinguishable from a hang.
	// Floored at the queue's count rather than zero: an upload goes out on a plain XHR jQuery
	// never sees, and a selection waiting its turn in the queue has not started yet - neither
	// is finished just because jQuery went idle.
	cbj(document).on('ajaxStop', function() {
		configurator.requestsInFlight = Math.min(configurator.requestsInFlight, queuedSelectionRequests);
		configurator.requestInProgress = (configurator.requestsInFlight > 0);
	});

	// History back/forward: the page the entry was made for. The entry the visitor arrived on
	// gets its page as well, or going back to it would change the URL and leave the page as it is.
	// (The page of a product that is not available has no configurator data, so the key may be missing.)
	if (configurator.getConfiguratorData().changeUrlsOnNav === true && !(window.history.state && window.history.state.cbPageId)) {
		window.history.replaceState({...window.history.state, cbPageId: configurator.getPageId()}, '');
	}
	window.addEventListener('popstate', function(event) {
		const pageId = (event.state && event.state.cbPageId) ? parseInt(event.state.cbPageId) : 0;
		if (!pageId || pageId === parseInt(configurator.getPageId())) {
			return;
		}
		const step = document.querySelector('.view-configuratorpage .cb-step[data-page-id="' + pageId + '"]');
		cbrequire(['configbox/pageloader'], function(pageloader) {
			pageloader.start(step || document.body);
		});
		configurator.queueRequest(function() {
			configurator.switchPage(pageId);
		});
	});

	this.openPageFromHash();

	this.initDeferredPageNav();
	this.initPriceBar();

};

/**
 * Where a platform's page links differ only by their hash (Magento: the product URL plus
 * #page-N), the server never sees which page was asked for and renders the first. A fresh load,
 * a reload or a shared link with such a hash then switches to the step whose link carries it.
 */
configurator.openPageFromHash = function() {
	const hash = window.location.hash;
	// A link to a configuration opens its page itself (configbox/configurationlinks)
	if (!hash || hash.length < 2 || /(^#|--)cfg-/.test(hash)) {
		return;
	}
	const step = Array.from(document.querySelectorAll('.view-configuratorpage .cb-step[data-page-id]')).find(function(link) {
		return link.hash === hash;
	});
	if (!step || step.getAttribute('aria-current') === 'step') {
		return;
	}
	const pageId = parseInt(step.getAttribute('data-page-id'));
	// The entry the visitor arrived on is this step's, so back and forward find it again
	window.history.replaceState({cbPageId: pageId}, '');
	cbrequire(['configbox/pageloader'], function(pageloader) {
		pageloader.start(step);
	});
	configurator.queueRequest(function() {
		configurator.switchPage(pageId);
	});
};

configurator.requestInProgress = false;

configurator.initConfiguratorPageEach = function() {
	this.initQuestions();
	cbrequire(['configbox/tilelayout'], function(tileLayout) {
		tileLayout.init();
	});
	this.observePriceBar();
	this.initImagePreloading();
	this.initBsPopovers();
	this.initBsModals();
	this.revealCurrentStep();
	this.initWebMcp();
};

/**
 * WebMCP (experimental): offers the page to the assistant in the visitor's browser. The script for it is asked for only
 * where the store has it switched on (the view then carries data-webmcp) and the browser knows WebMCP.
 */
configurator.initWebMcp = function() {

	const view = document.querySelector('.view-configuratorpage[data-webmcp]');

	if (!view) {
		return;
	}

	// The store's own trial tokens. First: with a valid one the browser gets WebMCP only now
	(view.dataset.webmcpTrialTokens ?? '').split(' ').filter(Boolean).forEach(function(token) {
		if (!Array.from(document.head.querySelectorAll('meta[http-equiv="origin-trial"]')).some((meta) => meta.content === token)) {
			const meta = document.createElement('meta');
			meta.httpEquiv = 'origin-trial';
			meta.content = token;
			document.head.appendChild(meta);
		}
	});

	if (typeof document.modelContext?.registerTool !== 'function' && typeof window.toolManager?.registerTool !== 'function') {
		return;
	}

	cbrequire(['configbox/webmcp'], function(webmcp) {
		webmcp.init();
	});

};

/**
 * A step row that scrolls sideways (a phone, many steps) shows the current step whole, clear of
 * the faded far edge - on arrival and after every page switch, deep links included. Only the row
 * scrolls, never the page.
 */
configurator.revealCurrentStep = function() {
	const step = document.querySelector('.view-configuratorpage .cb-steps .cb-step[aria-current="step"]');
	const row = step?.closest('.cb-steps');
	if (!row || row.scrollWidth <= row.clientWidth) {
		return;
	}
	// Centred in the row it is clear of the faded far edge (storefront.css, cb-steps-edge); the
	// browser clamps the scroll at either end, so the first and last steps sit at their edge
	const rowBox = row.getBoundingClientRect();
	const stepBox = step.getBoundingClientRect();
	row.scrollLeft += (stepBox.left + stepBox.width / 2) - (rowBox.left + rowBox.width / 2);
};

/**
 * The price bar (views/configuratorpage/tmpl/pricebar.php) shows that a price is on its way:
 * the last price stays and dims, "Updating price…" stands where the details were. Bound once
 * per page load on the document, so it also serves the bar of a page switched to.
 */
configurator.initPriceBar = function() {
	// Every way a round-trip ends: an answer, jQuery going idle after a failure or an abort, and
	// an upload (a plain XHR jQuery does not see) that got no usable answer
	cbj(document).on('serverRequestSent serverResponseReceived ajaxStop cbSelectionRequestFailed', configurator.updateBusyState);

	// A phone's "View selections": the overview is on the page, so it is scrolled to (clear of a
	// pinned host header and the bar, scrollToIfNeeded) and its heading focused, not navigated to
	cbj(document).on('click', '.cb-pricebar-summary-link', function(event) {
		const summary = document.getElementById('cb-configurator-summary');
		if (!summary) {
			return;
		}
		event.preventDefault();
		configurator.scrollToIfNeeded('#cb-configurator-summary');
		const heading = summary.querySelector('.selections-title');
		if (heading) {
			heading.setAttribute('tabindex', '-1');
			heading.focus({preventScroll: true});
		}
	});
};

/**
 * The price bar owns the bottom of the viewport: its height is published on the root element as
 * --cb-pricebar-height, so a host's own corner buttons (back to top, a chat bubble) can stand
 * above it; configurator.css lifts Joomla Cassiopeia's back-to-top button by it. Again after a
 * page switch, which brings a new bar.
 */
configurator.observePriceBar = function() {
	// A bar in the page flow (.cb-pricebar-inflow) owns nothing of the viewport
	const bar = document.querySelector('.view-configuratorpage .cb-pricebar:not(.cb-pricebar-inflow)');
	if (configurator.priceBarObserver) {
		configurator.priceBarObserver.disconnect();
	}
	if (!bar || typeof window.ResizeObserver !== 'function') {
		document.documentElement.style.removeProperty('--cb-pricebar-height');
		return;
	}
	configurator.priceBarObserver = new window.ResizeObserver(function() {
		document.documentElement.style.setProperty('--cb-pricebar-height', bar.offsetHeight + 'px');
	});
	configurator.priceBarObserver.observe(bar);
};

/**
 * Marks the price bar, and the figures a question shows, busy while a selection round-trip is open.
 */
configurator.updateBusyState = function() {
	const busy = configurator.requestsInFlight > 0;
	cbj('.cb-pricebar').toggleClass('is-busy', busy).find('.cb-pricebar-price').attr('aria-busy', String(busy));
	cbj('.cb-question-info').attr('aria-busy', String(busy));
};

/**
 * Entries the server refused (a width past the maximum, a fraction where a whole number is
 * needed), by question id. The refused entry was not stored - the configuration still holds the
 * one before it - so finishing now would order something other than what the screen shows.
 * @type {Object<string, boolean>}
 */
const rejectedEntries = {};

/**
 * Answers on the screen the server does not have for certain, by question id: the request failed, so
 * it may or may not have stored them. `rounds` counts the failed attempts; with `final` nothing is
 * sent by itself any more and the customer is asked to reload the page.
 * @type {Object<string, {selection: *, confirmed: boolean, rounds: number, final: boolean}>}
 */
const unsavedSelections = {};

/** How many rounds an answer gets before the customer is asked to reload the page. */
const UNSAVED_ROUNDS = 3;

/** How long the one immediate repeat of a failed request waits. */
const RESEND_DELAY_MS = 1000;

/**
 * Number of the newest send per question. An older request that fails is not repeated and not
 * reported: the newer answer is what the customer chose.
 * @type {Object<string, number>}
 */
const newestSend = {};

/**
 * @param {number|string=} questionId Only this question
 * @returns {boolean} Whether an answer on the screen is not (for certain) stored
 */
configurator.hasUnsavedSelections = function(questionId) {
	if (typeof(questionId) !== 'undefined') {
		return Object.prototype.hasOwnProperty.call(unsavedSelections, String(questionId));
	}
	return Object.keys(unsavedSelections).length !== 0;
};

/**
 * Sends the answers that could not be saved once more, through the selection queue. Runs after the
 * next request that works and before anything that needs the stored configuration (queueRequest).
 */
configurator.resendUnsavedSelections = function() {
	Object.keys(unsavedSelections).forEach(function(key) {
		const entry = unsavedSelections[key];
		if (!entry.final) {
			configurator.sendSelectionToServer(key, entry.selection, entry.confirmed, true);
		}
	});
};

/**
 * Brings a panel that a question opened under its field (a calendar, a colour picker: .cb-panel in
 * .cb-panel-field) into sight. Where the questions end, the bar with the price has its place and
 * covers what opens there, however far the page is scrolled: the panel gets the class cb-panel-up
 * and opens above the field. Elsewhere the page scrolls as far as it takes (the room the panel
 * keeps to the window's edges is its scroll-margin in configurator.css).
 * @param {jQuery} question
 * @param {jQuery} panel - what is placed: takes the class
 * @param {jQuery=} box - what must be in sight, when that is something inside the panel
 */
configurator.keepPanelInSight = function(question, panel, box) {

	const shown = (box && box.length) ? box[0] : panel.children()[0] || panel[0];

	if (!shown) {
		return;
	}

	const bar = question.closest('.cb-content').find('.cb-pricebar:not(.cb-pricebar-inflow)')[0];

	if (bar && bar.parentElement) {
		const lowest = bar.parentElement.getBoundingClientRect().bottom - bar.offsetHeight;
		panel.toggleClass('cb-panel-up', shown.getBoundingClientRect().bottom > lowest);
	}

	shown.scrollIntoView({block: 'nearest', behavior: 'smooth'});

};

/**
 * Says what stops the customer from finishing: on the question, brought into view, or in a dialog
 * when the question is on another page.
 */
configurator.reportUnsavedSelections = function() {

	const keys = Object.keys(unsavedSelections);
	const onPage = keys.find((key) => configurator.getQuestionDiv(key).length !== 0);

	if (onPage) {
		configurator.showUnsavedMessage(onPage);
		configurator.revealQuestion(onPage);
		return;
	}

	cbrequire(['configbox/dialog'], function(dialog) {
		dialog.open('cb-dialog-error', configurator.getUnsavedText({final: true}));
	});

};

/**
 * @param {{final: boolean}} entry
 * @returns {string} The sentence for the customer (ConfigboxViewConfiguratorpage::getViewAttributes())
 */
configurator.getUnsavedText = function(entry) {
	// By the attribute: Joomla gives the body the class .view-configuratorpage as well
	const view = document.querySelector('[data-text-not-saved]');
	return (entry?.final ? view?.dataset.textReloadNeeded : view?.dataset.textNotSaved) ?? '';
};

/**
 * @param {number|string} questionId
 * @fires cbValidationMessageShown
 */
configurator.showUnsavedMessage = function(questionId) {
	const text = configurator.getUnsavedText(unsavedSelections[String(questionId)]);
	configurator.getQuestionDiv(questionId).trigger('cbValidationMessageShown', [questionId, text]);
};

/**
 * A selection request failed for good (its repeat included): the answer stays on the screen, the
 * question says that it is not saved, and finishing waits for it.
 *
 * @param {number|string} questionId
 * @param {*} selection
 * @param {boolean} confirmed
 * @param {boolean} final Trying again cannot help (the configuration or the session is gone)
 * @fires cbSelectionRequestFailed
 */
configurator.onSelectionNotSaved = function(questionId, selection, confirmed, final) {

	const key = String(questionId);
	const rounds = (unsavedSelections[key]?.rounds ?? 0) + 1;

	unsavedSelections[key] = {
		selection: selection,
		confirmed: confirmed,
		rounds: rounds,
		final: final || rounds >= UNSAVED_ROUNDS
	};

	configurator.showUnsavedMessage(key);

};

/**
 * Whether the configuration can be finished - put into the cart or into a quote. Every finish
 * button runs this first (configurator.onAddToCart, configbox/commerce2quotedialog), so a custom
 * template only places buttons with the trigger classes (ConfigboxViewFinishbuttons) and gets all
 * of it:
 *
 *   - answers still inside their typing delay are sent, and the selection queue is waited for
 *     (queueRequest) - a quickly typed entry is never left behind;
 *   - a missing answer is reported on its question, on its page;
 *   - an entry the server refused, still on screen, stops it as well;
 *   - an answer that could not be saved is sent again, and stops it when that fails too;
 *   - either way the question is brought into view through the reveal contract
 *     (requestQuestionReveal), so a template that collapses its questions opens the right one.
 *
 * @returns {Promise<boolean>} true when nothing stands in the way
 */
configurator.prepareToFinish = function() {

	return new Promise(function(resolve) {

		configurator.queueRequest(async function() {

			try {

				// The server does not have what the screen shows: the cart would get another
				// configuration, at another price
				if (configurator.hasUnsavedSelections()) {
					configurator.reportUnsavedSelections();
					resolve(false);
					return;
				}

				const askMissing = () => server.makeRequest('configuratorpage', 'getMissingSelectionsProduct', {cartPositionId: configurator.getCartPositionId()});
				let missingSelections;
				try {
					missingSelections = await askMissing();
				}
				catch (xhr) {
					// The session does not have the page's configuration (any more): started anew with the page's
					// selections, then asked once more
					if (!configurator.isLostPositionXhr(xhr)) {
						throw xhr;
					}
					const configurationSession = await new Promise((resolve) => cbrequire(['configbox/configurationsession'], resolve));
					await configurationSession.recover();
					missingSelections = await askMissing();
				}

				if (missingSelections.length !== 0) {
					configurator.reportMissingSelections(missingSelections);
					resolve(false);
					return;
				}

				const rejectedId = configurator.getFirstRejectedQuestionId();

				if (rejectedId !== null) {
					configurator.revealQuestion(rejectedId);
					resolve(false);
					return;
				}

				resolve(true);

			}
			catch (error) {
				resolve(false);
			}

		});

	});

};

/**
 * Shows what is missing on the questions concerned - on the page of the first one, switching
 * to it if needed - and brings the first one into view.
 *
 * @param {Object[]} missingSelections As getMissingSelectionsProduct answers (id, pageId, message)
 */
configurator.reportMissingSelections = function(missingSelections) {

	const first = missingSelections[0];

	const report = function() {
		configurator.addValidationErrors(missingSelections);
		configurator.revealQuestion(first.id);
	};

	const pageId = parseInt(first.pageId);

	if (pageId && pageId !== parseInt(configurator.getPageId())) {
		configurator.noScroll = true;
		configurator.switchPage(pageId, function() {
			delete configurator.noScroll;
			report();
		});
		return;
	}

	report();

};

/**
 * The first question on the page, in page order, whose entry the server refused.
 *
 * Only questions on the page count: they are the ones the customer can see and correct (and
 * the list is emptied on a page switch anyway).
 *
 * @returns {string|null}
 */
/**
 * For a question type that refuses an entry itself, before it reaches the server (a slider's
 * number out of its limits): finishing stops on it like on one the server refused.
 * @param {number|string} questionId
 * @param {boolean} rejected
 */
configurator.setEntryRejected = function(questionId, rejected) {
	if (rejected) {
		rejectedEntries[String(questionId)] = true;
	}
	else {
		delete rejectedEntries[String(questionId)];
	}
};

configurator.getFirstRejectedQuestionId = function() {

	let firstId = null;

	cbj('.view-configuratorpage .question[id^="question-"]').each(function() {
		const id = this.id.substring('question-'.length);
		if (rejectedEntries[id]) {
			firstId = id;
			return false;
		}
	});

	return firstId;

};

/**
 * Brings a question into view: the page's own flow when it claims the reveal
 * (requestQuestionReveal), a plain scroll otherwise.
 *
 * @param {number|string} questionId
 */
configurator.revealQuestion = function(questionId) {
	if (configurator.requestQuestionReveal(questionId, {source: 'finish'}) === false) {
		configurator.scrollToIfNeeded('#question-' + questionId);
	}
};

/**
 * @param {jqXHR|*} xhr A refused request (what awaiting a makeRequest() throws)
 * @returns {boolean} Whether the server said the page's configuration is not the visitor's (404 CART_POSITION_NOT_FOUND)
 */
configurator.isLostPositionXhr = function(xhr) {
	return xhr?.status === 404 && /"CART_POSITION_NOT_FOUND"/.test(xhr?.responseText ?? '');
};

configurator.onAddToCart = async function(event) {

	// For backwards compatibility, add-to-cart buttons were regular links before
	event.preventDefault();
	event.stopPropagation();

	const btn = cbj(this);

	if (configurator.getBtnState(btn) === 'processing') {
		return;
	}

	configurator.setBtnState(btn, 'processing');

	const ready = await configurator.prepareToFinish();

	if (ready === false) {
		configurator.setBtnState(btn, 'normal');
		return;
	}

	try {

		let response = await server.makeRequest('configuratorpage', 'addConfigurationToCart', {cartPositionId: configurator.getCartPositionId()});

		// The session does not have the page's configuration (any more): started anew with the page's selections
		if (response.code === 'CART_POSITION_NOT_FOUND') {
			const configurationSession = await new Promise((resolve) => cbrequire(['configbox/configurationsession'], resolve));
			try {
				await configurationSession.recover();
				response = await server.makeRequest('configuratorpage', 'addConfigurationToCart', {cartPositionId: configurator.getCartPositionId()});
			}
			catch (e) {
				// Told below, with the first answer's message
			}
		}

		if (response.success === true) {
			// The button stays busy while the cart loads: a second click in that moment would add
			// the configuration twice.
			window.location.href = response.redirectUrl;
			return;
		}

		configurator.setBtnState(btn, 'normal');
		cbrequire(['configbox/dialog'], function(dialog) {
			dialog.open('cb-dialog-error', response.feedback);
		});

	}
	catch (error) {
		configurator.setBtnState(btn, 'normal');
	}

};

configurator.onPageNavClick = function(event) {

	event.preventDefault();
	event.stopPropagation();

	let btn = cbj(this);

	let pageId = btn.data('page-id') || configurator.getPageIdFromBtn(btn);
	let currentPageId = configurator.getPageId();

	if (pageId == currentPageId) {
		return;
	}

	if (configurator.getBtnState(btn) == 'processing') {
		return;
	}

	configurator.setBtnState(btn, 'processing');

	// Feedback at once: the pressed step shows busy, the skeleton follows if the switch takes a while
	cbrequire(['configbox/pageloader'], function(pageloader) {
		pageloader.start(btn.get(0));
	});

	configurator.queueRequest(function() {

		let pageId = btn.data('page-id') || configurator.getPageIdFromBtn(btn);
		let currentPageId = configurator.getPageId();

		let pageSequence = configurator.getConfiguratorData('pageSequence');
		let navGoesForward = pageSequence.indexOf(pageId) > pageSequence.indexOf(currentPageId);

		if (!navGoesForward || configurator.getConfiguratorData('blockNavigationOnMissing') == false) {
			configurator.switchPage(pageId);

			if (btn.attr('href') && configurator.getConfiguratorData('changeUrlsOnNav') === true) {

				let state = {
					cbPageId: pageId
				};

				window.history.pushState(state, '', btn.attr('href'));

			}

			return;

		}

		let data = {
			cartPositionId: configurator.getCartPositionId(),
			pageId: configurator.getPageId(),
		};

		const stop = function() {
			cbrequire(['configbox/pageloader'], function(pageloader) {
				pageloader.cancel();
			});
			configurator.setBtnState(btn, 'normal');
		};

		const askMissing = function(isRepeat) {
			return server.makeRequest('configuratorpage', 'getMissingSelectionsPage', {...data, cartPositionId: configurator.getCartPositionId()})
				.fail(function(xhr) {
					// The session does not have the page's configuration (any more): started anew, then asked once more
					if (isRepeat !== true && configurator.isLostPositionXhr(xhr)) {
						cbrequire(['configbox/configurationsession'], function(configurationSession) {
							configurationSession.recover().then(() => askMissing(true).done(onMissing), stop);
						});
						return;
					}
					stop();
				});
		};

		const onMissing = function(missingSelections) {

			if (missingSelections.length !== 0) {
				cbrequire(['configbox/pageloader'], function(pageloader) {
					pageloader.cancel();
				});
				configurator.addValidationErrors(missingSelections);
				configurator.setBtnState(btn, 'normal');
				configurator.scrollToIfNeeded('#question-' + missingSelections[0].id);
			}
			else {
				configurator.switchPage(pageId);
				if (btn.attr('href') && configurator.getConfiguratorData('changeUrlsOnNav') === true) {
					let state = {
						cbPageId: pageId
					};
					window.history.pushState(state, '', btn.attr('href'));
				}
			}
		};

		askMissing(false).done(onMissing);
	});

};

/**
 * Everything that might be pinned chrome, before any of it is judged.
 *
 * Shared by getPinnedBars() - which measures it - and observeObstructions() - which watches it
 * resize. Keeping one list means the thing we measure and the thing we watch cannot drift
 * apart, which is how a panel ends up accounted for on the first scroll and ignored when it
 * then changes size.
 *
 * @returns {Set<Element>}
 */
configurator.getObstructionCandidates = function() {

	const guessed = 'header, nav, [class*="sticky"], [class*="fixed"], [class*="pinned"], [class*="affix"], [class*="float"]';

	// A Set because the two selectors overlap - a declared `.sticky-rail` matches both, and
	// counting it twice would be harmless but is one less thing to reason about.
	return new Set(document.querySelectorAll(guessed + ', [data-cb-obstruction]'));

};

/**
 * Calls back whenever pinned chrome CHANGES SIZE, until the returned function is called.
 *
 * This is what makes a flexible-height panel work. A scroll-to-element can only ever aim at
 * the obstruction as it measured at the time; a panel that then grows - a line of text wraps,
 * a summary gains a row, an image finishes loading inside it - silently eats the content the
 * scroll had just carefully placed below it. Timed re-checks catch the page settling, but they
 * cannot catch a panel that changes later, and adding more of them is guessing at when.
 *
 * ResizeObserver fires on the element that actually changed, which is the real signal. Callers
 * are expected to stop observing once their scroll is finished being interesting - this is not
 * meant to be a permanent subscription.
 *
 * @param {Function} callback Called with no arguments, once per resize notification
 * @returns {Function} Call it to stop observing; safe to call more than once
 */
configurator.observeObstructions = function(callback) {

	if (typeof window.ResizeObserver !== 'function') {
		return function() {};
	}

	let observer = new window.ResizeObserver(function() {
		callback();
	});

	for (const el of configurator.getObstructionCandidates()) {
		// observe() on a detached or exotic node can throw; one bad node must not cost us
		// the rest of the chrome.
		try {
			observer.observe(el);
		}
		catch (e) {
		}
	}

	return function() {
		if (observer) {
			observer.disconnect();
			observer = null;
		}
	};

};

/**
 * The pinned bars currently covering part of the viewport - page chrome that scrolled-to
 * content can end up hidden behind.
 *
 * There are two ways in:
 *
 * 1. `data-cb-obstruction="top"` (or `"bottom"`) on the element. This is the one to use. The
 *    site states "this is chrome over my content", and we believe it: the guesswork below is
 *    skipped, and the element is measured live on every call - so a panel whose height
 *    changes, because it wraps, collapses or loads more into itself, never has to declare
 *    anything about its size. `data-cb-obstruction="none"` opts an element back OUT, for when
 *    the guesswork picks up something that is not chrome.
 *
 * 2. Guesswork, for templates that declare nothing: anything positioned `fixed`/`sticky` that
 *    looks like chrome by tag or class name. Being a guess it is conservative - see the width
 *    rule - and a tall pinned panel named something this list does not anticipate
 *    (`.product-rail`, `.summary-column`) is invisible to it. That is what the attribute is
 *    for.
 *
 * The width rule applies to GUESSED bars only: something spanning less than half the viewport
 * sits beside the content rather than over it (a chat launcher, a back-to-top button, a cookie
 * badge), and treating it as chrome would push every scroll target around. A declared bar is
 * exempt - a site that says a 40%-wide panel covers its questions knows its own layout better
 * than this function does.
 *
 * @returns {Array<{position: string, top: number, bottom: number, left: number, right: number, declared: boolean, edge: string}>}
 *          Viewport coordinates; `edge` is 'top', 'bottom', or '' when undeclared
 */
configurator.getPinnedBars = function() {

	const bars = [];

	for (const el of configurator.getObstructionCandidates()) {

		const edge = (el.getAttribute('data-cb-obstruction') || '').trim().toLowerCase();

		// An explicit opt-out wins over everything, including the element's own looks.
		if (edge === 'none') {
			continue;
		}

		const declared = edge === 'top' || edge === 'bottom';

		if (el.offsetHeight === 0) {
			continue;
		}

		const style = window.getComputedStyle(el);

		if (style.position !== 'fixed' && style.position !== 'sticky') {
			continue;
		}

		// Laid out but invisible - a panel faded out, a menu waiting to slide in. It covers
		// nothing the visitor can see, so it must not push scroll targets around either. This
		// applies to declared bars too: a site should not have to add and remove the attribute
		// as its own panel animates.
		if (style.visibility === 'hidden' || style.opacity === '0') {
			continue;
		}

		const rect = el.getBoundingClientRect();

		if (!declared && rect.width < window.innerWidth * 0.5) {
			continue;
		}

		if (rect.bottom <= 0 || rect.top >= window.innerHeight) {
			continue;
		}

		bars.push({
			position: style.position,
			top: rect.top,
			bottom: rect.bottom,
			left: rect.left,
			right: rect.right,
			declared: declared,
			edge: declared ? edge : '',
		});

	}

	return bars;

};

/**
 * How much of the viewport's TOP is covered by pinned page chrome - the offset every
 * scroll-to-element has to clear, or the target lands hidden behind it.
 *
 * This is deliberately NOT "the height of the header". Templates stack pinned bars, and the
 * one that actually hides questions is usually the second: a floating visualization or a
 * page-tab strip that becomes fixed once the visitor scrolls past it, sitting UNDER a 50px
 * site header. Measuring only what touches the viewport's top edge saw the 50px header and
 * missed the 326px block below it, so the AI assistant's "let me show you that question"
 * landed the question squarely behind the visualization.
 *
 * So the covered band is GROWN downwards: walking the bars top-first, a bar joins the band
 * when it starts inside what is covered so far, and extends it to its own bottom edge.
 *
 * `window.stickyHeaderHeight` is a template's declared FLOOR, not the final answer - what a
 * template declares is the static header it knows about at page load, while the block that
 * covers the question appears only on scroll. It may be a number, or a FUNCTION returning one
 * for a template whose header height is not a constant (it collapses on scroll, it wraps on
 * narrow viewports); a function is called on every measurement, so it can simply measure.
 *
 * Measured per call, because pinned bars appear, shrink and grow while the page scrolls.
 *
 * @returns {number} Pixels from the viewport top that scrolled-to content must stay below
 */
configurator.getTopObstructionHeight = function() {

	let declaredFloor = window.stickyHeaderHeight;

	if (typeof declaredFloor === 'function') {
		try {
			declaredFloor = declaredFloor();
		}
		catch (e) {
			// A template's broken hook must not take the scrolling with it.
			declaredFloor = 0;
		}
	}

	let height = (typeof declaredFloor === 'number' && isFinite(declaredFloor)) ? declaredFloor : 0;

	const bars = configurator.getPinnedBars();

	// Top-first: a bar that only qualifies because the one above it extended the band is
	// then always visited after that one, so a single pass settles the whole stack.
	bars.sort(function(a, b) {
		return a.top - b.top;
	});

	for (const bar of bars) {

		// Something declared as BOTTOM chrome is not part of the top band, however high up
		// the viewport it happens to reach.
		if (bar.declared && bar.edge !== 'top') {
			continue;
		}

		// A bar the site DECLARED is chrome over the content, so take it at its word: its
		// bottom edge joins the band whether or not it is flush against what is covered so
		// far. A template can pin a panel below a gap (`top: 80px` under a 50px header), and
		// the 30px of content showing through that gap is not somewhere a question can
		// usefully be scrolled to.
		if (bar.declared) {
			height = Math.max(height, bar.bottom);
			continue;
		}

		// From here on it is guesswork, so it stays cautious.
		//
		// A FIXED bar covers wherever it sits. A STICKY one counts only while pinned at the
		// very top - further down it is a heading travelling with the content, not chrome
		// over it, and growing the band into it would swallow the rest of the page. (A sticky
		// panel that pins at a non-zero `top` is therefore missed here; declare it.)
		if (bar.position === 'sticky' && bar.top > 1) {
			continue;
		}

		// A few pixels of slack: stacked bars meet on borders and sub-pixel boundaries.
		if (bar.top <= height + 4 && bar.bottom > height) {
			height = bar.bottom;
		}

	}

	// Nothing can be scrolled clear of a band that owns the screen (a phone with the advisor
	// panel expanded). Landing the question just below a clamped band still shows more of it
	// than honouring the full measurement, which would scroll to somewhere arbitrary.
	return Math.min(height, window.innerHeight * 0.6);

};

/**
 * @deprecated Use getTopObstructionHeight(). Kept because CUSTOMIZATIONS call this by name -
 * the efka accordion page flow does, twice, and a customization lives in its own repo on its
 * own release cycle, so renaming out from under it would break a client's scrolling with
 * nothing in this checkout to show for it. The alias costs one line and hands every existing
 * caller the better measurement without them changing anything.
 *
 * @returns {number}
 */
configurator.getStickyHeaderHeight = function() {
	return configurator.getTopObstructionHeight();
};

/**
 * The same for the viewport's BOTTOM edge - configurator templates pin a running total and
 * the next/back buttons there, and content under that bar is not visible either.
 *
 * Only bars actually pinned to the bottom edge count; unlike the top there is no stack to
 * grow through, because a second bottom bar would have to sit on top of the first. A bar
 * carrying `data-cb-obstruction="bottom"` counts on the site's word instead.
 *
 * @returns {number} Pixels of the viewport's bottom that scrolled-to content stays clear of
 */
configurator.getBottomObstructionHeight = function() {

	let height = 0;

	for (const bar of configurator.getPinnedBars()) {

		// Declared TOP chrome belongs to the other measurement, never this one.
		if (bar.declared && bar.edge !== 'bottom') {
			continue;
		}

		if (!bar.declared && bar.bottom < window.innerHeight - 1) {
			continue;
		}

		height = Math.max(height, window.innerHeight - bar.top);

	}

	return Math.min(height, window.innerHeight * 0.4);

};

/**
 * Asks the page to bring one question into view — through whatever presentation currently
 * owns the questions.
 *
 * THE CONTRACT (for custom page flows — accordions, tabs, wizards, anything that collapses
 * or hides questions): the cancelable event 'cbQuestionRevealRequest' fires on the question
 * element (or the document when the element is not in the DOM), bubbling, with the question
 * id and a context object. A flow that presents this question its own way CLAIMS the request
 * by calling event.preventDefault(), and then owns both revealing the question (expand the
 * step, switch the tab, …) and bringing it into view; when done it announces
 * 'cbQuestionRevealed' on the element it revealed, again with the question id, so callers
 * can decorate the right element (the chat advisor's highlight, for instance).
 *
 * An unclaimed request returns false and the caller runs its default — typically a plain
 * scroll to '#question-<id>', exactly the pre-flow behaviour. This is what lets the AI
 * assistant (and any future deep-linking) point at questions without knowing anything about
 * the template: the flow reacts to the event, or the default applies.
 *
 * @param {number|string} questionId
 * @param {object} [context] e.g. {source: 'chatadvisor'} — for listeners that care who asks
 * @returns {boolean} true when a flow claimed the request and owns the reveal
 */
configurator.requestQuestionReveal = function(questionId, context) {

	const target = cbj('#question-' + questionId);
	const event = cbj.Event('cbQuestionRevealRequest');

	(target.length ? target : cbj(document)).trigger(event, [String(questionId), context || {}]);

	return event.isDefaultPrevented();

};

/**
 * The timing of every automatic scroll on the configurator page, read once from three tokens a store
 * can set in custom.css on :root: --cb-scroll-duration-base (ms, default 450), --cb-scroll-duration-per-px
 * (ms per pixel of distance, default 0.6) and --cb-scroll-duration-max (ms, default 1400).
 *
 * @returns {{base: number, perPx: number, max: number}}
 */
configurator.getScrollTiming = function() {

	if (configurator.scrollTiming) {
		return configurator.scrollTiming;
	}

	const style = window.getComputedStyle(document.documentElement);
	const read = function(name, fallback) {
		const value = parseFloat(style.getPropertyValue(name));
		return (isNaN(value) || value < 0) ? fallback : value;
	};

	configurator.scrollTiming = {
		base: read('--cb-scroll-duration-base', 450),
		perPx: read('--cb-scroll-duration-per-px', 0.6),
		max: read('--cb-scroll-duration-max', 1400)
	};

	return configurator.scrollTiming;

};

/** The scroll configurator.smoothScrollTo() is running: its frame request and its listeners. */
configurator.runningScroll = null;

/**
 * Scrolls the window to a position, slowly enough to follow and eased at both ends (cubic ease-in-out),
 * so whoever watches sees the page travel and stays on it. All automatic scrolling of the configurator
 * page and the assistant goes through here, so it all feels the same.
 *
 * - The duration grows with the distance (configurator.getScrollTiming()).
 * - A new call takes over from where the page is now, with a fresh duration; a call for the position the
 *   running scroll is already heading to does nothing.
 * - The visitor's own wheel, touch or keys stop it at once: the page is theirs again.
 * - Asked for less motion (prefers-reduced-motion), it jumps.
 *
 * Triggers cbScrollEnd on the document when the position is reached (not when it was stopped).
 *
 * @param {number} top The scroll position to reach, in px from the top of the document
 */
configurator.smoothScrollTo = function(top) {

	const target = Math.max(0, Math.round(top));
	const running = configurator.runningScroll;

	if (running && Math.abs(running.target - target) < 1) {
		return;
	}

	configurator.stopSmoothScroll();

	const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	const from = window.scrollY;
	const distance = target - from;

	if (reduceMotion || Math.abs(distance) < 1) {
		window.scrollTo({top: target, behavior: 'instant'});
		return;
	}

	const timing = configurator.getScrollTiming();
	const duration = Math.min(timing.max, timing.base + timing.perPx * Math.abs(distance));

	// A store that set no duration gets the jump (and no division by zero on the first frame).
	if (duration <= 0) {
		window.scrollTo({top: target, behavior: 'instant'});
		return;
	}
	const ease = function(t) {
		return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
	};

	const scroll = {target: target, frame: 0, start: null};

	const stop = function() {
		configurator.stopSmoothScroll();
	};
	scroll.listen = function(on) {
		['wheel', 'touchstart', 'keydown'].forEach(function(type) {
			if (on) {
				window.addEventListener(type, stop, {passive: true});
			}
			else {
				window.removeEventListener(type, stop);
			}
		});
	};

	const step = function(now) {
		if (scroll.start === null) {
			scroll.start = now;
		}
		const progress = Math.min(1, (now - scroll.start) / duration);
		window.scrollTo({top: from + distance * ease(progress), behavior: 'instant'});

		if (progress < 1) {
			scroll.frame = window.requestAnimationFrame(step);
			return;
		}
		configurator.stopSmoothScroll();
		cbj(document).trigger('cbScrollEnd', [target]);
	};

	scroll.listen(true);
	configurator.runningScroll = scroll;
	scroll.frame = window.requestAnimationFrame(step);

};

/** Stops the scroll configurator.smoothScrollTo() is running, where the page is now. */
configurator.stopSmoothScroll = function() {

	const running = configurator.runningScroll;

	if (!running) {
		return;
	}

	window.cancelAnimationFrame(running.frame);
	running.listen(false);
	configurator.runningScroll = null;

};

configurator.scrollToIfNeeded = function(selector) {

	const element = document.querySelector(selector);

	if (!element) {
		return;
	}

	const rect = element.getBoundingClientRect();
	const headerHeight = configurator.getTopObstructionHeight();
	const padding = 20;

	// Check if element's top is visible in viewport
	const isTopVisible = rect.top >= headerHeight && rect.top <= window.innerHeight;

	if (!isTopVisible) {
		const elementTop = window.scrollY + rect.top;
		// Clamped at 0: for elements near the page top the header offset makes the target
		// negative, and a smooth scroll to a negative position rubber-bands on macOS - the
		// page briefly shows blank space above the document.
		const scrollPosition = Math.max(0, elementTop - headerHeight - padding);

		configurator.smoothScrollTo(scrollPosition);
	}

}


/**
 * Runs fn once every selection the customer made has reached the server: answers still waiting
 * for their typing delay are sent now, and fn waits for the whole selection queue (uploads
 * included). Answers that could not be saved get another try first. Runs fn immediately when
 * nothing is pending.
 *
 * It used to wait for the NEXT serverResponseReceived only - with two selections queued, add to
 * cart ran after the first; an upload never counted at all; and a text answer still inside its
 * typing delay went out after the cart was already checked (or not at all).
 *
 * @param {function} fn
 */
configurator.queueRequest = function(fn) {

	configurator.flushScheduledSelectionSends();
	configurator.resendUnsavedSelections();

	if (queuedSelectionRequests === 0) {
		fn();
		return;
	}

	const waitForQueue = async function() {
		// A response handler may queue another selection (the conflict confirmation does), so
		// wait until the queue is really empty, not just until the tail seen first is done.
		let awaited = null;
		while (queuedSelectionRequests > 0 && selectionSendChain && selectionSendChain !== awaited) {
			awaited = selectionSendChain;
			await awaited;
		}
	};

	waitForQueue().then(function() {
		fn();
	});

};

/**
 * Shows a button busy while its round-trip runs: a spinner, the busy wording where the button
 * has one (.cb-btn-label-busy, rendered by the server), and no second press (storefront.css,
 * .cb-btn.is-busy).
 *
 * @param {jQuery} btn
 * @param {string} state - 'normal', 'processing'
 */
configurator.setBtnState = function(btn, state) {
	const busy = (state === 'processing');
	btn.data('state', state).toggleClass('is-busy', busy).attr('aria-busy', String(busy));
};

/**
 * Tells the given button's current state (normal or processing)
 * @param {jQuery} btn
 * @returns {string}
 */
configurator.getBtnState = function(btn) {
	return btn.data('state') || 'normal';
};

/**
 *
 * @param {jQuery} btn
 * @returns {Number}
 */
configurator.getPageIdFromBtn = function(btn) {

	var pageId;

	var classAttr = btn.attr('class') || '';
	var classes = classAttr.split(' ');
	for (var i in classes) {
		if (classes.hasOwnProperty(i) === true) {
			if (classes[i].indexOf('page-id-') !== -1) {
				pageId = classes[i].replace('page-id-', '');
				pageId = parseInt(pageId);
			}
		}
	}

	if (!pageId) {
		console.warn('Tried legacy page ID determination, but failed.');
	}

	return pageId;

};

/**
 * Takes in missingSelections array as from ConfigboxControllerConfiguratorpage::getMissingSelections
 * and displays the messages on any questions present on the current page
 * @param {JsonResponses.configuratorUpdates.missingProductSelections} missingSelections
 */
configurator.addValidationErrors = function(missingSelections) {
	cbj.each(missingSelections, function(i, missingSelection) {
		configurator.showValidationError(missingSelection.id, missingSelection.message);
	});
};

/**
 * Re-seeds the client store from the `#configurator-data` blob of the currently rendered page.
 *
 * The store is a singleton, seeded once on first use. When switchPage injects a different page's
 * HTML (via getPageHtml) the DOM gets a fresh `#configurator-data` blob (new pageId, the new page's
 * questions, current selections/pricing), but the store keeps the previously seeded state. That
 * leaves getPageId() returning the old page's id, so makeSelection sends a stale pageId and the
 * server computes item visibility for the wrong page - newly applying questions on the page the
 * user is actually on never get un-greyed until a full reload. Replacing the store from the fresh
 * blob keeps pageId (and the page-scoped data that hangs off it) in sync with the rendered page.
 */
configurator.reseedStoreFromDom = function() {
	var attr = cbj('#configurator-data').attr('data-json');
	if (!attr) {
		return;
	}
	try {
		configurator.replaceConfiguratorData(JSON.parse(attr));
	}
	catch (e) {
		console.warn('Could not re-seed configurator store from injected page data.', e);
	}
};

/**
 * The element a page switch exchanges the content of. It takes the page's view AND the dialogs printed after it
 * (ConfigboxViewConfiguratorpage echoes the dialogs part after its template), because the injected fragment brings
 * both: left outside, every page switch would add a second set of <template id="cb-dialog-…"> and break
 * getElementById and the aria references.
 *
 * @returns {HTMLElement|null}
 */
configurator.getPageWrapper = function() {
	if (cbj('.configurator-page-wrapper').length === 0) {
		const view = cbj('.kenedo-view.view-configuratorpage').first();
		view.nextAll('template[id^="cb-dialog-"]').addBack().wrapAll('<div class="configurator-page-wrapper"></div>');
	}
	return document.querySelector('.configurator-page-wrapper');
};

/**
 * Refreshes the configurator page view, showing the page as requested by param pageId.
 *
 * @param {Number} pageId
 * @param {Function=} callback
 * @param {{quiet: boolean}=} options quiet: the page is only drawn again (the storefront builder does it after a
 *        change) - no fade, no scrolling, no announcement, and the focus stays where it is
 */
configurator.switchPage = function(pageId, callback, options) {

	configurator.getPageWrapper();

	cbj(document).trigger('cbPageSwitchStart', [pageId]);

	// On the way up while the new page loads, not only once it is there
	if (!options?.quiet && !configurator.noScroll) {
		cbrequire(['configbox/pageloader'], function(pageloader) {
			pageloader.scrollToPage();
		});
	}

	// The server titles a page "<product> - <page>" (ConfigboxViewConfiguratorpage); the host may
	// add its site name around it, so only that part is exchanged
	// WordPress prints the separator as an en dash (wptexturize), so the part is looked for with the
	// separator the tab actually shows.
	const separator = (document.title.indexOf(' \u2013 ') !== -1) ? ' \u2013 ' : ' - ';
	const pageTitlePart = function() {
		const product = configurator.getConfiguratorData('product');
		const page = configurator.getConfiguratorData('page');
		return (product && page) ? product.title + separator + page.title : '';
	};
	const oldTitlePart = pageTitlePart();

	server.injectHtml(
		'.configurator-page-wrapper',
		'configuratorpage',
		'getPageHtml',
		// The page's own configuration: the session's current one may be another tab's
		{pageId: pageId, cart_position_id: configurator.getCartPositionId() || 0},
		function() {
			// The injected HTML carries a fresh #configurator-data blob for the new page. Sync the
			// store to it before anything downstream reads pageId (page switch handlers, and every
			// subsequent makeSelection call that sends pageId to the server).
			configurator.reseedStoreFromDom();
			const newTitlePart = pageTitlePart();
			if (oldTitlePart && newTitlePart && document.title.indexOf(oldTitlePart) !== -1) {
				document.title = document.title.replace(oldTitlePart, newTitlePart);
			}
			cbj(document).trigger('cbPageSwitchEnd', [pageId]);

			// The new page fades in, is brought into view, announced and focused
			const scroll = !configurator.noScroll;
			if (!options?.quiet) {
				cbrequire(['configbox/pageloader'], function(pageloader) {
					pageloader.finish(scroll);
				});
			}

			// Waits for the new page's init calls to have RUN, not merely for main.js to have
			// picked the view up. This polled `view-processed`, which is set before the init
			// calls are even scheduled - so the callback could fire against a page whose
			// handlers did not exist yet.
			let interval = window.setInterval(function() {
				let view = cbj('.kenedo-view.view-configuratorpage');
				if (view.hasClass('view-init-done')) {
					window.clearInterval(interval);
					if (typeof(callback) == 'function') {
						callback();
					}
				}
			}, 10);

		});

};

configurator.showPageEditButtons = function() {
	cbj('.trigger-show-page-edit-buttons').hide();
	cbj('.page-edit-buttons').show();
};

configurator.hidePageEditButtons = function() {
	cbj('.trigger-show-page-edit-buttons').show();
	cbj('.page-edit-buttons').hide();
};

/**
 * @listens Event:cbPricingChange
 * @param {Event} event
 * @param {JsonResponses.configuratorUpdates.pricing} pricing
 */
configurator.updatePricingInConfiguratorData = function(event, pricing) {
	configurator.setConfiguratorDataItem('pricing', pricing);
};

/**
 * @listens Event:cbQuestionActivation
 * @param {Event}	event
 * @param {Number} 	questionId
 */
configurator.onQuestionActivation = function(event, questionId) {
	configurator.getQuestionDiv(questionId).removeClass('non-applying-question').addClass('applying-question');
};

/**
 * @listens Event:onQuestionDeactivation
 * @param {Event}	event
 * @param {Number} 	questionId
 */
configurator.onQuestionDeactivation = function(event, questionId) {
	const question = configurator.getQuestionDiv(questionId);
	question.addClass('non-applying-question').removeClass('applying-question');
	question.find('.answer').each(function() {
		configurator.describeAnswerInput(this.id.replace('answer-', ''), false);
	});
};

/**
 * @listens Event:cbAnswerActivation
 * @param {Event}	event
 * @param {Number} 	questionId
 * @param {Number} 	answerId
 */
configurator.onAnswerActivation = function(event, questionId, answerId) {
	cbj('#answer-' + answerId).removeClass('non-applying-answer').addClass('applying-answer');
	configurator.describeAnswerInput(answerId, false);
};

/**
 * @listens Event:cbAnswerDeactivation
 * @param {Event}	event
 * @param {Number} 	questionId
 * @param {Number} 	answerId
 */
configurator.onAnswerDeactivation = function(event, questionId, answerId) {
	cbj('#answer-' + answerId).addClass('non-applying-answer').removeClass('applying-answer');
	configurator.describeAnswerInput(answerId, true);
};

/**
 * Adds the sentence on why an answer cannot be chosen (views/question/tmpl/answer_note.php) to what describes
 * its input, or takes it away.
 * @param {Number} 	answerId
 * @param {Boolean} isUnavailable
 */
configurator.describeAnswerInput = function(answerId, isUnavailable) {
	const noteId = 'answer-note-' + answerId;
	const input = document.getElementById('answer-input-' + answerId);
	if (!input || !document.getElementById(noteId)) {
		return;
	}
	const ids = (input.getAttribute('aria-describedby') ?? '').split(' ').filter((id) => id !== '' && id !== noteId);
	// In a question that is switched off no tile says anything
	if (isUnavailable && input.closest('.applying-question')) {
		ids.push(noteId);
	}
	if (ids.length > 0) {
		input.setAttribute('aria-describedby', ids.join(' '));
	}
	else {
		input.removeAttribute('aria-describedby');
	}
};


/**
 * @listens Event:cbRequiredProductSelectionsMissing
 */
configurator.onRequiredProductSelectionsMissing = function() {

};

/**
 * @listens Event:cbRequiredProductSelectionsMade
 */
configurator.onRequiredProductSelectionsMade = function() {

};


/**
 * @listens Event:cbRequiredPageSelectionsMissing
 */
configurator.onRequiredPageSelectionsMissing = function() {
	if (configurator.getConfiguratorData('blockNavigationOnMissing') === true) {
		cbj('.add-to-cart-button, .cb-page-nav-next').addClass('configbox-disabled');
	}
};

/**
 * @listens Event:cbRequiredPageSelectionsMade
 */
configurator.onRequiredPageSelectionsMade = function() {
	cbj('.add-to-cart-button, .cb-page-nav-next').removeClass('configbox-disabled');
};

/**
 * Handler for dropdown changes in the currency block. Simply submits the parent form
 */
configurator.onChangeCurrency = function() {
	// The currency block sends its form itself (configbox/currencySwitcher); this is for template
	// overrides of the block made before it had a script of its own.
	if (cbj(this).closest('.block-currencies[data-init-calls-once]').length) {
		return;
	}
	const form = this.closest('form');
	if (typeof form?.requestSubmit === 'function') {
		form.requestSubmit();
	}
	else {
		cbj(form).submit();
	}
};

/**
 * This here holds all registered question types
 * @see registerQuestion
 * @type {{}}
 */
configurator.registeredQuestionTypes = {};

/**
 * @deprecated Use registerQuestionType instead
 * @param {string} type
 * @param {string} questionObject
 */
configurator.registerQuestion = function(type, questionObject) {
	configurator.registerQuestionType(type, questionObject);
};

/**
 * Registers a question type for initialization later.
 * @see initQuestions
 * @param {string} type 		Name of the question type in lower case (built-in ones are named
 * 								checkbox, radio-buttons, etc)
 * @param {object} question		Object holding its init function and event handlers (compare with built-in objects)
 */
configurator.registerQuestionType = function(type, questionObject) {

	// This method checks if the questionType got the needed functions
	// Prepare the list with functions the question objects needs to have
	var requiredMethods = [
		'init',
		'onQuestionActivation',
		'onQuestionDeactivation',
		'onAnswerActivation',
		'onAnswerDeactivation',
		'onSystemSelectionChange',
		'onValidationChange',
		'onValidationMessageShown',
		'onValidationMessageCleared'
	];

	// Prepare the array with missing functions
	var missingMethods = [];

	// Loop through them and check the provided question object for the methods
	for (var i in requiredMethods) {
		if (requiredMethods.hasOwnProperty(i)) {
			if (typeof(questionObject[requiredMethods[i]]) !== 'function') {
				missingMethods.push(requiredMethods[i]);
			}
		}
	}

	// If anything is missing, throw an error
	if (missingMethods.length) {
		throw 'Your question type "' + type + '" is missing these methods: ' + missingMethods.join(', ') + '. Add them and try again, even if you do not need those. Look up what they do in the built-in question types.';
	}

	// Otherwise, register the question
	configurator.registeredQuestionTypes[type] = questionObject;

};

/**
 * Builds AND registers a question type from just the methods it actually needs.
 *
 * registerQuestionType deliberately requires all nine handler methods (a question of an
 * unregistered or incomplete type takes the whole configurator page down in initQuestions),
 * which forces even a purely-presentational type to write nine boilerplate no-ops. This
 * helper supplies the boilerplate: every required method defaults to a no-op, and the two
 * validation-message handlers default to the standard pattern every type ends up writing
 * anyway (mark the .form-group, fill/clear the question's .validation-message-target —
 * guarded to this type's questions only). Pass any subset of methods (plus initEach or your
 * own extras) to override the defaults.
 *
 * @param {string} type Name of the question type in lower case (matches data-question-type)
 * @param {object} methods The methods this type actually needs; merged over the defaults
 * @returns {object} The complete, registered question type object
 */
configurator.defineQuestionType = function(type, methods) {

	const noop = function() {};

	const defaults = {
		init: noop,
		onQuestionActivation: noop,
		onQuestionDeactivation: noop,
		onAnswerActivation: noop,
		onAnswerDeactivation: noop,
		onSystemSelectionChange: noop,
		onValidationChange: noop,
		onValidationMessageShown: function(event, questionId, message) {
			if (cbj('#question-' + questionId).is('.type-' + type)) {
				configurator.showQuestionError(questionId, message);
			}
		},
		onValidationMessageCleared: function(event, questionId) {
			if (cbj('#question-' + questionId).is('.type-' + type)) {
				configurator.clearQuestionError(questionId);
			}
		}
	};

	const questionObject = cbj.extend({}, defaults, methods || {});

	configurator.registerQuestionType(type, questionObject);

	return questionObject;

};

/**
 * Shows a question's error: the message under it (views/question/tmpl/validation_feedback.php),
 * the question marked .has-error and its fields aria-invalid.
 * @param {number|string} questionId
 * @param {string} message
 */
configurator.showQuestionError = function(questionId, message) {
	const question = cbj('#question-' + questionId);
	question.addClass('has-error').find('.validation-message-target').html(message);
	question.find('[aria-describedby~="question-error-' + questionId + '"]').attr('aria-invalid', 'true');
};

/**
 * @param {number|string} questionId
 * @see showQuestionError
 */
configurator.clearQuestionError = function(questionId) {
	const question = cbj('#question-' + questionId);
	question.removeClass('has-error').find('.validation-message-target').empty();
	question.find('[aria-invalid]').removeAttr('aria-invalid');
};

/**
 *
 * @param {string} type
 * @returns {{}}
 */
configurator.getQuestionType = function(type) {
	return this.registeredQuestionTypes[type];
};

/**
 * Holds an array of question types, for remembering which questions have already been initialized
 * @type {Array}
 */
configurator.initializedQuestionTypes = [];

/**
 * Loads both built-in and custom question js, then loops through the current page's questions and inits the needed
 * question types.
 */
configurator.initQuestions = function() {

	cbrequire(['configbox/server'], function(server) {

		var dependencies = ['configbox/questions'];

		if (server.config.requireCustomQuestionJs === true) {
			dependencies.push('configbox/custom/custom_questions');
		}

		cbrequire(dependencies, function() {

			const boundTypes = [];

			cbj('.kenedo-view.view-configuratorpage .question').each(function() {

				var type = cbj(this).data('questionType');

				if (!type) {
					throw 'The configurator page contains a question without a data-question-type attribute. Compare with the built-in question type templates and add it. The question with the problem has the ID "' + cbj(this).attr('id') + '"';
				}

				var questionType = configurator.getQuestionType(type);

				if (!questionType) {
					throw 'The configurator page contains a question of type "' + type + '", but type object is not registered. Make sure you make and register it in custom_questions.js';
				}

				// If there is an initEach function, run it
				if (questionType.initEach) {
					questionType.initEach();
				}

				cbj(this).on('cbQuestionActivation', 		questionType.onQuestionActivation);
				cbj(this).on('cbQuestionDeactivation', 		questionType.onQuestionDeactivation);
				cbj(this).on('cbAnswerActivation', 			questionType.onAnswerActivation);
				cbj(this).on('cbAnswerDeactivation', 		questionType.onAnswerDeactivation);
				cbj(this).on('cbSystemSelectionChange', 	questionType.onSystemSelectionChange);
				cbj(this).on('cbValidationChange', 			questionType.onValidationChange);
				cbj(this).on('cbValidationMessageShown',	questionType.onValidationMessageShown);
				cbj(this).on('cbValidationMessageCleared',	questionType.onValidationMessageCleared);

				// The rest runs only once per page load
				if (configurator.initializedQuestionTypes.indexOf(type) !== -1) {
					return;
				}
				configurator.initializedQuestionTypes.push(type);

				questionType.init();
				boundTypes.push(type);

			});

			// Every question type on the page has bound its handlers - stamp the view, because
			// nothing else observable says so. The init runs asynchronously behind two module
			// loads, so a rendered DOM does NOT mean the change/click handlers exist yet: a
			// synthetic event dispatched before this point is silently lost (the input looks
			// selected, no makeSelection fires, rules never re-evaluate). Test automation and
			// customization JS wait for this class instead of guessing.
			cbj('.kenedo-view.view-configuratorpage').addClass('questions-init-done');

			configurator.replayEarlyEntries(boundTypes);

		});

	});

};

/**
 * Hands the question types what the visitor chose or typed before they had bound their handlers
 * (noted by the page itself, ConfigboxViewConfiguratorpage::getEarlyEntriesJs()): the events are
 * dispatched again on their fields, in the order the visitor left them, once per field and kind.
 * @param {string[]} types The question types just bound; the others handled their events themselves
 */
configurator.replayEarlyEntries = function(types) {

	const entries = (window.cbEarlyEntries || []).splice(0);

	const last = entries.filter(function(entry, index) {
		return !entries.slice(index + 1).some(function(later) {
			return later.field === entry.field && later.type === entry.type;
		});
	});

	last.forEach(function(entry) {
		const field = entry.field;
		const question = field.closest('.question');
		// Switched away from, withdrawn by a rule, or another radio button chosen since
		if (!field.isConnected || field.disabled || (field.type === 'radio' && !field.checked)) {
			return;
		}
		if (question && types.includes(question.dataset.questionType)) {
			field.dispatchEvent(new Event(entry.type, {bubbles: true}));
		}
	});

};

configurator.initBsModals = function() {
	let modalTriggers = cbj('*[data-toggle="modal"], *[data-bs-toggle="modal"]');
	if (modalTriggers.length > 0) {
		cbrequire(['cbj', 'bootstrap']);
	}

};

/**
 * Descriptions in popovers (views/question/tmpl/description_button.php): Bootstrap 5's, toggled
 * by a click (or tap - iOS Safari gives a button no focus on tap, so a focus trigger never
 * opens there) and closed by a click elsewhere or Escape, which gives the focus back to the
 * button. aria-expanded follows. A popover whose description has pictures is placed again once
 * they have loaded.
 */
configurator.initBsPopovers = function() {

	const buttons = document.querySelectorAll('.view-configuratorpage .cb-popover');

	if (buttons.length === 0) {
		return;
	}

	cbrequire(['bootstrap'], function(bootstrap) {

		buttons.forEach(function(button) {
			const popover = bootstrap.Popover.getOrCreateInstance(button, {
				container: button.closest('.cb-content'),
				sanitize: true,
			});
			button.addEventListener('click', function() {
				popover.toggle();
			});
			// A tile with the short note: its description starts with the whole sentence while it applies
			button.addEventListener('inserted.bs.popover', function() {
				const note = button.closest('.applying-question .answer.non-applying-answer:has(.cb-answers-note.is-short)')?.querySelector('[id^="answer-note-"]');
				const body = popover.tip.querySelector('.popover-body');
				if (note && body && !body.querySelector('.cb-answer-unavailable-note')) {
					const sentence = document.createElement('p');
					sentence.className = 'cb-hint cb-answer-unavailable-note';
					sentence.textContent = note.textContent;
					body.prepend(sentence);
				}
			});
			button.addEventListener('shown.bs.popover', function() {
				button.setAttribute('aria-expanded', 'true');
				popover.tip.querySelectorAll('img').forEach(function(img) {
					img.addEventListener('load', function() {
						popover.update();
					}, {once: true});
				});
			});
			// A quick close and reopen ends the first hide after the second show: ask the tip
			button.addEventListener('hidden.bs.popover', function() {
				button.setAttribute('aria-expanded', (popover.tip && popover.tip.classList.contains('show')) ? 'true' : 'false');
			});
		});

		// Once per page load: the handlers look the open popovers up when they fire
		if (configurator.popoverClosersBound) {
			return;
		}
		configurator.popoverClosersBound = true;

		const openPopovers = function() {
			return Array.from(document.querySelectorAll('.view-configuratorpage .cb-popover')).map(function(button) {
				return {button: button, popover: bootstrap.Popover.getInstance(button)};
			}).filter(function(item) {
				return item.popover && item.popover.tip && item.popover.tip.classList.contains('show');
			});
		};

		document.addEventListener('click', function(event) {
			openPopovers().forEach(function(item) {
				if (!item.button.contains(event.target) && !item.popover.tip.contains(event.target)) {
					item.popover.hide();
				}
			});
		});

		document.addEventListener('keydown', function(event) {
			if (event.key !== 'Escape') {
				return;
			}
			openPopovers().forEach(function(item) {
				item.popover.hide();
				item.button.focus();
			});
		});

	});

};

configurator.initDeferredPageNav = function() {

	var requestInProgress;
	var redirectUrl;

	// Clicks on links until xhrs finished
	cbj(document).on('click', '.wait-for-xhr', function(event) {
		configurator.redirectUrl = '';
		// If a XHR is in progress, prevent redirection, store the URL, on ajaxStop the redirection will happen.
		if (requestInProgress === true) {
			event.preventDefault();
			event.stopImmediatePropagation();
			redirectUrl = cbj(this).attr('href');
		}
	});

	// On Magento the configurator is within the form that adds to the cart. That form is held in one place only,
	// configbox/m2 (initSubmitGuard()): held here as well, one press was repeated twice.

	cbj(document).on('ajaxStart', function() {
		requestInProgress = true;
	});

	cbj(document).on('ajaxStop', function() {

		requestInProgress = false;

		if (redirectUrl) {
			window.location.href = redirectUrl;
		}

	});

};

configurator.initImagePreloading = function() {

	var preloadVisualizationDelay = 500;

	/**
	 * Searches for .preload-image elements and makes them use the right url as src
	 */
	var preloadVisualization = function(parent) {

		if (!parent) {
			parent = cbj('.cb-content');
		}

		parent.find('.preload-image').each(function(i, item) {
			var src = cbj(item).data('src');
			if (item.src !== src) {
				item.src = src;
			}
		});
	};

	// Start a timeout that will start making images preload
	var preloadTimeout = window.setTimeout(preloadVisualization, preloadVisualizationDelay);

	// Pause preloading when a xhr starts..
	cbj(document).on('ajaxStart', function() {
		window.clearTimeout(preloadTimeout);
	});

	// ..and resume when it stops
	cbj(document).on('ajaxStop', function() {
		preloadTimeout = window.setTimeout(preloadVisualization, preloadVisualizationDelay);
	});

	// Postpone preloading (clear any current timeout and set another) when a 'normal' image finishes loading
	cbj('img:not(.preload-image)').on('load',function(){
		window.clearTimeout(preloadTimeout);
		preloadTimeout = window.setTimeout(preloadVisualization, preloadVisualizationDelay);
	});

	cbj('.question').one('cbQuestionActivation cbAnswerActivation', function(event, questionId) {
		var question = configurator.getQuestionDiv(questionId);
		preloadVisualization(question);
	});

};

/**
 * Does the actual server-side selection change.
 *
 * @param {int} 		questionId - The ID of the question to make a selection for
 * @param {string, int} selection - The selection selection (answer ID or text entry)
 * @param {boolean=} 	confirmed - If the user confirmed resolution of inconsistencies
 *
 * @fires serverResponseReceived
 */
/**
 * In-flight chain serializing makeSelection requests. Two OVERLAPPING requests race
 * server-side: each loads the session configuration, writes its one question and
 * persists the whole set back — the request that read before the other wrote wins,
 * and the earlier change is silently dropped (reproduced with two debounced widgets
 * storing in the same tick: one selection vanished on reload). Humans rarely overlap,
 * but two debounce timers expiring together, browser autofill, and scripted or
 * headless drivers do. Queueing every send after the previous response removes the
 * race without touching the server.
 *
 * @type {?Promise}
 */
let selectionSendChain = null;

/**
 * Selection requests queued and not yet finished (waiting their turn or on the wire).
 * @type {number}
 */
let queuedSelectionRequests = 0;

/**
 * Puts one selection request into the queue every makeSelection goes through - the regular
 * answers (sendSelectionToServer) and the upload question's file XHR (configbox/questions).
 * One queue per page means two requests for the cart position never overlap.
 *
 * run(finish) is called when the request's turn comes; it must call finish() exactly once when
 * its request is done, on success AND failure (a second call is ignored). Call finish() BEFORE
 * triggering serverResponseReceived, so that anything waiting on the queue (queueRequest) sees
 * this request as done when the response handlers have run.
 *
 * @param {function(function)} run
 * @returns {Promise} resolves when this request is finished
 */
configurator.enqueueSelectionRequest = function(run) {

	queuedSelectionRequests += 1;

	const step = function() {
		return new Promise(function(resolve) {

			let finished = false;

			const finish = function() {
				if (finished) {
					return;
				}
				finished = true;
				queuedSelectionRequests = Math.max(0, queuedSelectionRequests - 1);
				resolve();
			};

			try {
				run(finish);
			}
			catch (e) {
				// A broken request must not wedge every later selection.
				if (window.console && window.console.error) {
					window.console.error('ConfigBox: a queued selection request threw', e);
				}
				finish();
			}

		});
	};

	// Chain with step in both branches so an unexpected rejection can never stall the
	// queue permanently.
	selectionSendChain = (selectionSendChain || Promise.resolve()).then(step, step);

	return selectionSendChain;

};

/**
 * Answers whose store waits for the customer to stop typing (or dragging), keyed by question id.
 * @type {Object<string, {timer: number, send: function}>}
 */
const scheduledSelectionSends = {};

/**
 * Stores a selection after delayMs unless the same key is scheduled again first (the typing
 * delay of text boxes, text areas, sliders and the colour picker). Per key on purpose: with one
 * shared timeout, answering a second text box within the delay cancelled the first one's
 * pending store and that answer was silently lost.
 *
 * Unlike a bare setTimeout, the configurator knows about the pending store: isSettled() answers
 * false while it waits, and flushScheduledSelectionSends() sends it at once - add to cart, page
 * navigation and an upload do so before they act, so a quickly typed answer is never left behind.
 *
 * @param {string|number} key - usually the question id
 * @param {function} send - does the actual store (typically calls sendSelectionToServer)
 * @param {number} delayMs
 */
configurator.scheduleSelectionSend = function(key, send, delayMs) {

	if (scheduledSelectionSends[key]) {
		window.clearTimeout(scheduledSelectionSends[key].timer);
	}

	const timer = window.setTimeout(function() {
		delete scheduledSelectionSends[key];
		send();
	}, delayMs);

	scheduledSelectionSends[key] = {timer: timer, send: send};

};

/**
 * Sends every scheduled store now instead of waiting for its delay.
 */
configurator.flushScheduledSelectionSends = function() {
	Object.keys(scheduledSelectionSends).forEach(function(key) {
		const pending = scheduledSelectionSends[key];
		window.clearTimeout(pending.timer);
		delete scheduledSelectionSends[key];
		pending.send();
	});
};

/**
 * Drops a scheduled store that is no longer wanted (the entry became invalid while typing).
 * @param {string|number} key
 */
configurator.cancelScheduledSelectionSend = function(key) {
	if (scheduledSelectionSends[key]) {
		window.clearTimeout(scheduledSelectionSends[key].timer);
		delete scheduledSelectionSends[key];
	}
};

/**
 * @returns {boolean} true while a scheduled store waits for its delay
 */
configurator.hasScheduledSelectionSends = function() {
	return Object.keys(scheduledSelectionSends).length !== 0;
};

/**
 * Stores an answer. A request that fails is repeated once by itself; when that fails too the answer
 * stays on the screen as not saved (onSelectionNotSaved).
 *
 * @param {number|string} questionId
 * @param {*} selection
 * @param {boolean=} confirmed The customer agreed to changes of other answers
 * @param {boolean=} isResend Another try for an answer that could not be saved
 */
configurator.sendSelectionToServer = function(questionId, selection, confirmed, isResend) {

	const key = String(questionId);
	const resentEntry = isResend ? unsavedSelections[key] : null;

	if (!isResend) {
		// A new answer starts anew, whatever happened to the one before
		delete unsavedSelections[key];
	}

	newestSend[key] = (newestSend[key] ?? 0) + 1;
	const sendNumber = newestSend[key];

	cbj(document).trigger('serverRequestSent');

	// Update the visualization immediately for better responsiveness
	configurator.blockVisualization.updateVisualization(null, questionId, parseInt(selection));

	configurator.enqueueSelectionRequest(function(finish) {

		/** The round-trip ends without an answer to process: it failed, or a newer answer took its place. */
		const end = function() {
			finish();
			configurator.requestsInFlight = Math.max(0, configurator.requestsInFlight - 1);
			configurator.requestInProgress = (configurator.requestsInFlight > 0);
			/**
			 * @event cbSelectionRequestFailed
			 * @property {number|string} questionId
			 * @property {*} selection
			 */
			cbj(document).trigger('cbSelectionRequestFailed', [questionId, selection]);
		};

		// Settled in the meantime (a new answer, a file uploaded, another answer by the server)
		if (isResend && unsavedSelections[key] !== resentEntry) {
			end();
			return;
		}

		cbrequire(['configbox/server'], function(server) {

			const positionId = configurator.getCartPositionId();

			const data = {
				languageTag:		server.config.languageTag,
				questionId: 		questionId,
				selection: 			selection,
				confirmed: 			(confirmed) ? '1':'0',
				cart_position_id: 	positionId,
				productId: 			configurator.getProductId(),
				pageId: 			configurator.getPageId()
			};

			const isNewest = () => newestSend[key] === sendNumber && !scheduledSelectionSends[key];

			/** Whether the configuration was started anew for this answer already (configbox/configurationsession) */
			let recovered = false;

			/**
			 * @param {boolean} canRepeat Whether the same request may work another time
			 * @param {boolean} isRepeat Whether this was the immediate repeat
			 */
			const failed = function(canRepeat, isRepeat) {

				if (canRepeat && !isRepeat && !isResend && isNewest()) {
					window.setTimeout(function() {
						// The customer may have chosen again meanwhile; that answer follows in the queue
						if (isNewest()) {
							send(true);
						}
						else {
							end();
						}
					}, RESEND_DELAY_MS);
					return;
				}

				if (isNewest()) {
					configurator.onSelectionNotSaved(questionId, selection, Boolean(confirmed), !canRepeat);
				}

				end();

			};

			/**
			 * The session does not have the page's configuration (any more): it is started anew with the page's
			 * selections, and the answer goes to the new one. Once - what fails then is reported as usual.
			 * @param {boolean} isRepeat
			 */
			const recoverAndSend = function(isRepeat) {
				recovered = true;
				cbrequire(['configbox/configurationsession'], function(configurationSession) {
					configurationSession.recover().then(function() {
						data.cart_position_id = configurator.getCartPositionId();
						send(isRepeat);
					}, function() {
						failed(false, isRepeat);
					});
				});
			};

			const send = function(isRepeat) {

				server.makeRequest('configuratorpage', 'makeSelection', data)

					.fail(function(xhr) {
						if (!recovered && xhr.status === 404 && /"CART_POSITION_NOT_FOUND"/.test(xhr.responseText ?? '')) {
							recoverAndSend(isRepeat);
							return;
						}
						// Refused (401, 403, 404...): the same request is refused again. 408 and 429 pass.
						const refused = xhr.status >= 400 && xhr.status < 500 && xhr.status !== 408 && xhr.status !== 429;
						failed(!refused, isRepeat);
					})

					.done(function(response) {

						// The configuration is gone, usually with the session: the server answers with an
						// error about no question, or for another configuration than the page's.
						if (!response?.requestedChange || (response.cart_position_id && parseInt(response.cart_position_id) !== parseInt(data.cart_position_id))) {
							if (!recovered) {
								recoverAndSend(isRepeat);
							}
							else {
								failed(false, isRepeat);
							}
							return;
						}

						// Release the queue BEFORE the handlers run: one that throws must not leave
						// it stuck for the rest of the page's life - radios checked, nothing sent.
						finish();

						/**
						 * @event serverResponseReceived
						 * @property {JsonResponses.configuratorUpdates} response
						 */
						try {
							cbj(document).trigger('serverResponseReceived', [response]);
						}
						catch (e) {
							// One handler's bug must not take the others, the in-flight
							// counter or the next selection with it.
							if (window.console && window.console.error) {
								window.console.error('ConfigBox: a serverResponseReceived handler threw', e);
							}
						}

						// The connection works again: what is still unsaved goes out now
						if (!isResend) {
							configurator.resendUnsavedSelections();
						}

					});

			};

			send(false);

		});

	});

};

/**
 * Handler for event 'serverResponseReceived'. Processes the response from a selection change.
 *
 * @param {Event} event - jQuery event object
 * @param {JsonResponses.configuratorUpdates} data
 *
 * @see JsonResponses.configuratorUpdates
 *
 * @listens Event:serverResponseReceived
 *
 * @fires cbRequiredPageSelectionsMissing When required questions on current page are not answered
 * @fires cbRequiredPageSelectionsMade When all required questions on current page are answered
 * @fires cbRequiredProductSelectionsMissing When required questions in whole product are not answered
 * @fires cbRequiredProductSelectionsMade When all required questions in whole are answered
 * @fires cbPricingChange To get the selection made by the function visible
 */
configurator.processServerResponse = function(event, data) {

	// The server has answered for this question, whatever it says (a file upload comes here as well)
	if (data.requestedChange) {
		delete unsavedSelections[String(data.requestedChange.questionId)];
	}

	if (typeof(data.error) !== 'undefined') {
		rejectedEntries[String(data.requestedChange.questionId)] = true;
		configurator.showValidationError(data.requestedChange.questionId, data.error);
		return;
	}
	else {
		delete rejectedEntries[String(data.requestedChange.questionId)];
		configurator.clearValidationError(data.requestedChange.questionId);
	}

	// The change would undo other selections: the customer decides (configbox/dialog). The dialog
	// holds a place in the selection queue until answered, so add to cart (queueRequest) and
	// isSettled() wait for the decision instead of acting on the unconfirmed state.
	if (data.confirmationText) {
		configurator.enqueueSelectionRequest(function(finish) {
			cbrequire(['configbox/dialog'], function(dialog) {
				const keepOriginal = function() {
					configurator.updateSelection(data.originalValue.questionId, data.originalValue.selection, data.originalValue.outputValue, 'system');
					finish();
				};
				dialog.open('cb-dialog-rule-change', data.confirmationText).then(function(confirmed) {
					if (!confirmed) {
						keepOriginal();
						return;
					}
					configurator.sendSelectionToServer(data.requestedChange.questionId, data.requestedChange.selection, true);
					finish();
				}, keepOriginal);
			});
		});
		return;
	}

	// Have the system do changes for the requested change
	if (data.requestedChange) {
		configurator.updateSelection(data.requestedChange.questionId, data.requestedChange.selection, data.requestedChange.outputValue, 'user');
	}

	// Fold the whole server response into the store in one atomic step: the confirmed selection,
	// the new pricing, and the missing page/product selection sets. This is what keeps the client
	// state maintained through interactions (previously these drifted out of sync). The event-firing
	// below still reads straight from `data` — it drives the DOM/visual side, the store drives state.
	store.getStore().dispatch(store.actions.mergeServerResponse(data));

	// Apply new validation values
	if (data.validationValues) {
		configurator.processValidationUpdate(data.validationValues);
	}

	// Item visibility (hide/show questions and answers)
	if(data.itemVisibility) {
		configurator.processItemVisibility(data.itemVisibility);
	}

	// Do all automatic selections
	if (data.configurationChanges) {
		configurator.processAutomaticSelections(data.configurationChanges);
	}

	// Figures the page's questions show
	if (data.displayValues) {
		configurator.processDisplayValues(data.displayValues);
	}

	// Update pricing
	if (data.pricing) {
		/**
		 * @event cbPricingChange
		 * @property {JsonResponses.configuratorUpdates.pricing}
		 */
		cbj(document).trigger('cbPricingChange', [data.pricing]);
	}

	// (missingPageSelections is already committed to the store by the mergeServerResponse above.)

	// Deal with required questions and the page blocker
	if (data.missingPageSelections.length) {
		/**
		 * @event cbRequiredPageSelectionsMissing
		 * @property {array}
		 */
		cbj(document).trigger('cbRequiredPageSelectionsMissing', [data.missingPageSelections]);
	}
	else {
		/**
		 * @event cbRequiredPageSelectionsMade
		 */
		cbj(document).trigger('cbRequiredPageSelectionsMade');
	}

	// (missingProductSelections is already committed to the store by the mergeServerResponse above.)

	if (data.missingProductSelections.length) {
		/**
		 * @event cbRequiredProductSelectionsMissing
		 * @property {array}
		 */
		cbj(document).trigger('cbRequiredProductSelectionsMissing', [data.missingProductSelections]);
	}
	else {
		/**
		 * @event cbRequiredProductSelectionsMade
		 */
		cbj(document).trigger('cbRequiredProductSelectionsMade');
	}

};


/**
 * Fills and displays the validation error div for question selections
 * @fires cbValidationMessageShown
 */
configurator.showValidationError = function(questionId, text) {
	/**
	 * @event cbValidationMessageShown
	 * @property {Number} questionId
	 * @property {String} text
	 */
	window.setTimeout(function() { // A bit of timeout to make sure the question handlers are actually attached
		configurator.getQuestionDiv(questionId).trigger('cbValidationMessageShown', [questionId, text]);
	}, 200);
};

/**
 * Hides and empties validation error div for question selections
 * @fires cbValidationMessageCleared
 */
configurator.clearValidationError = function(questionId) {
	/**
	 * @event cbValidationMessageCleared
	 * @property {Number} questionId
	 */
	configurator.getQuestionDiv(questionId).trigger('cbValidationMessageCleared', [questionId]);
};

/**
 * This method is called for automated selection changes and updates anything that deals with the regarding
 * question's selection.
 *
 * It delegates that work by firing the event.
 * Listeners for these events are supposed to reflect that selection visually (select the right radio button, update
 * the overview etc). It sends data about the selection along with the event.
 *
 * @param {number} 			questionId 	- The question ID
 * @param {null|string=} 	selection 	- The machine readable selection
 * @param {null|string=} 	outputValue - The human readable selection
 * @param {string=}			selectedBy  - Indicates if the user or the system made the selection (values are 'system' or 'user'), defaults to 'user'
 *
 * @fires cbSystemSelectionChange
 * @fires cbSelectionChange
 */
configurator.updateSelection = function(questionId, selection, outputValue, selectedBy) {

	if (typeof(selectedBy) === 'undefined') {
		selectedBy = 'user';
	}

	if (selectedBy !== 'user' && selectedBy !== 'system') {
		throw('selectedBy parameter is neither \'user\' nor \'system\'. Was \'' + selectedBy + '\'');
	}

	var question = configurator.getQuestionDiv(questionId);

	// Set the changed selection and output value in the question's wrapping div
	question.data('selection', selection);
	question.data('outputValue', outputValue);

	let triggerElement = (question.length > 0) ? question : cbj(document);

	if (selectedBy === 'system') {

		/**
		 * @event cbSystemSelectionChange - Fired when the system changes a selection
		 * @property {number} questionId - ID of question that gets a new selection
		 * @property {string} selection - The machine-readable selection
		 * @property {string} outputValue - The human-readable selection
		 */
		triggerElement.trigger('cbSystemSelectionChange', [questionId, selection, outputValue]);

	}

	/**
	 * @event cbSelectionChange - Fired whenever a selection has changed (by the system or the user)
	 * @property {int} questionId - ID of question that gets a new selection
	 * @property {string} selection - The machine-readable selection
	 * @property {string} outputValue - The human-readable selection
	 */
	triggerElement.trigger('cbSelectionChange', [questionId, selection, outputValue]);

};

/**
 * Called by processServerResponse when validation values have changed
 * @param {JsonResponses.configuratorUpdates.validationValues} validationValues - validation values
 * @fires cbValidationChange
 */
configurator.processValidationUpdate = function(validationValues) {

	cbj.each(validationValues, function (questionId, validationValue) {
		/**
		 * @event cbValidationChange
		 */
		configurator.getQuestionDiv(questionId).trigger('cbValidationChange', [questionId, validationValue]);
	});

};

/**
 * Called by processServerResponse with the figures the page's questions show (PHP:
 * ConfigboxQuestion::getDisplayValues()). Writes each into the question's elements with
 * data-display-value="<key>" and tells the question about it.
 * @param {JsonResponses.configuratorUpdates.displayValues} displayValues - question id => {key: text}
 * @fires cbDisplayValuesChange
 */
configurator.processDisplayValues = function(displayValues) {

	cbj.each(displayValues, function(questionId, values) {

		const question = configurator.getQuestionDiv(questionId);

		question.find('[data-display-value]').each(function() {
			const value = values[this.getAttribute('data-display-value')];
			if (typeof value !== 'undefined' && this.textContent !== value) {
				this.textContent = value;
			}
		});

		/**
		 * @event cbDisplayValuesChange - On the question's wrapper, after its figures were written. Bubbles.
		 * @property {int} questionId
		 * @property {Object.<string, string>} values - key => text as the customer reads it
		 */
		question.trigger('cbDisplayValuesChange', [questionId, values]);

	});

};

/**
 * Called by processServerResponse when questions or answers get activated/deactivated
 * Triggers events on the questions' wrapper HTML element, handlers do the work
 * @param {object} itemVisibility - validation values (array of arrays containing a min and max val)
 * @see JsonResponses.configuratorUpdates.itemVisibility
 * @fires cbQuestionActivation
 * @fires cbQuestionDeactivation
 * @fires cbAnswerActivation
 * @fires cbAnswerDeactivation
 */
configurator.processItemVisibility = function(itemVisibility) {

	const questions = configurator.getConfiguratorData('questions');

	// The questions this response brings back. A question type's activation handler enables
	// every input of the question (radio buttons, check boxes, drop-downs alike) - including the
	// answers a rule still rules out. Their state did not change on the server, so the loop
	// below would say nothing about them and they stayed selectable until the page was
	// reloaded. For these questions every answer's state is therefore applied again.
	const activated = {};

	cbj.each(itemVisibility.questions, function (questionId, applies){

		// A response can belong to a page the visitor has already left: a widget's own write
		// (a stabilizer or accessory recommendation, say) that finished after a page switch
		// answers with the OLD page's visibility, and those questions are not in this page's
		// data. Nothing to show or hide for them. Reading `.applies` of nothing here was a
		// TypeError, and because it was thrown inside the response handler it never released
		// the selection chain - every later click was accepted by the browser and sent by
		// nobody (see sendSelectionToServer).
		if (!questions[questionId]) {
			return;
		}

		// Check whether visibility has changed
		if (questions[questionId].applies !== applies) {

			// Update value in configurator page data
			questions[questionId].applies = applies;

			if (applies) {
				activated[questionId] = true;
				/**
				 * @event cbQuestionActivation
				 */
				configurator.getQuestionDiv(questionId).trigger('cbQuestionActivation', [questionId]);
			}
			else {
				/**
				 * @event cbQuestionDeactivation
				 */
				configurator.getQuestionDiv(questionId).trigger('cbQuestionDeactivation', [questionId]);
			}

		}

	});

	cbj.each(itemVisibility.answers, function(questionId, answerIds) {

		// Same as above: a question (or an answer of it) this page does not carry.
		if (!questions[questionId] || !questions[questionId].answers) {
			return;
		}

		cbj.each(answerIds, function(answerId, applies) {

			if (!questions[questionId].answers[answerId]) {
				return;
			}

			if (questions[questionId].answers[answerId].applies !== applies || activated[questionId] === true) {

				// Update value in configurator page data
				questions[questionId].answers[answerId].applies = applies;

				if (applies) {
					/**
					 * @event cbAnswerActivation
					 */

					configurator.getQuestionDiv(questionId).trigger('cbAnswerActivation', [questionId, answerId]);

				}
				else {
					/**
					 * @event cbAnswerDeactivation
					 */
					configurator.getQuestionDiv(questionId).trigger('cbAnswerDeactivation', [questionId, answerId]);
				}


			}

		});

	});

};

/**
 * Called by processServerResponse when automatic selection changes occured on the server. It calls
 * updateSelection which delegates the job of changing all controls, overviews etc.
 *
 * @param {object} changes - Instructions on what to add/change/remove
 * @see JsonResponses.configuratorUpdates.configurationChanges
 */
configurator.processAutomaticSelections = function(changes) {

	if (changes.remove) {
		cbj.each(changes.remove, function(questionId) {
			configurator.updateSelection(questionId, null, null, 'system');
		});
	}

	if (changes.add) {
		cbj.each(changes.add, function(questionId, item) {
			configurator.updateSelection(questionId, item.selection, item.outputValue, 'system');
		});
	}

};

/**
 * Handler to update question and answer prices in the configurator.
 *
 * @param {object} event - jQuery event object
 * @param {object} pricing - All prices, taxes
 * @see JsonResponses.configuratorUpdates.pricing
 *
 * @listens Event:cbPricingChange
 */
configurator.updateAnswerPrices = function(event, pricing) {

	cbj.each(pricing.answers, function(answerId, answer) {

		// Answer prices as surcharges (ConfigboxAnswerSurchargeHelper): every text of the question
		// changes with the choice, so all are rewritten together. Not announced: the total is.
		if (typeof answer.priceSurchargeText === 'string') {
			cbj('.answer-price-' + answerId).text(answer.priceSurchargeText)
				.closest('.answer-price-wrapper').prop('hidden', answer.priceSurchargeText === '');
			cbj('.answer-surcharge-spoken-' + answerId).text(answer.priceSurchargeSpoken ?? '');
			if (typeof answer.priceRecurringSurchargeText === 'string') {
				cbj('.answer-price-recurring-' + answerId).text(answer.priceRecurringSurchargeText)
					.closest('.answer-price-recurring-wrapper').prop('hidden', answer.priceRecurringSurchargeText === '');
				cbj('.answer-surcharge-spoken-recurring-' + answerId).text(answer.priceRecurringSurchargeSpoken ?? '');
			}
			return;
		}

		cbj('.answer-price-' + answerId).html(answer.priceFormatted)
			.closest('.answer-price-wrapper').prop('hidden', answer.price === 0);

		cbj('.answer-price-recurring-' + answerId).html(answer.priceRecurringFormatted)
			.closest('.answer-price-recurring-wrapper').prop('hidden', answer.priceRecurring === 0);

	});

	// The room a compact answer keeps for its surcharge: the question's longest text
	cbj.each(pricing.questions ?? {}, function(questionId, question) {
		if (typeof question.priceSurchargeLongest === 'string') {
			configurator.getQuestionDiv(questionId).find('.answer-surcharge-sizer').text(question.priceSurchargeLongest);
		}
	});

};

/**
 * Gets you the current selection for a question
 * @param {int} questionId - ID of the question
 * @returns {null|string}
 */
configurator.getCurrentSelection = function(questionId) {
	return configurator.getQuestionDiv(questionId).data('selection');
};

/**
 * Gets you the cart position ID used on the configurator page
 * @returns {int} Cart position ID
 */
configurator.getCartPositionId = function() {
	return parseInt(configurator.getConfiguratorData('cartPositionId'));
};

/**
 * The line quantity of the position being configured, as of page load — 1 on a fresh
 * configuration, the cart line's value when editing from the cart. A question type that
 * DRIVES the cart quantity reads this at init to seed its widget while the question is
 * still unanswered; once its selection exists, the selection carries the quantity and
 * the server keeps the line in step (ConfigboxQuestion::providesCartQuantity).
 * @returns {number} Line quantity, minimum 1
 */
configurator.getCartQuantity = function() {
	const quantity = parseInt(configurator.getConfiguratorData('cartQuantity'));
	return (isNaN(quantity) || quantity < 1) ? 1 : quantity;
};

/**
 * Gets you the ID of the product used on the configurator page
 * @returns {Number} CB product ID
 */
configurator.getProductId = function() {
	return parseInt(configurator.getConfiguratorData('productId'));
};

/**
 * Gets you the ID of the configurator page
 * @returns {Number} CB page ID
 */
configurator.getPageId = function() {
	return parseInt(configurator.getConfiguratorData('pageId'));
};

/**
 * Gets you the wrapper div of the given question
 * @param {Number} questionId CB Question ID
 * @returns {jQuery} jQuery collection with question wrapper
 */
configurator.getQuestionDiv = function(questionId) {
	return cbj('.question[data-question-id=' + questionId + ']');
};

/**
 * Returns the whole configurator client state (or one top-level key of it).
 *
 * This is a thin backward-compatible shim over the configbox/store singleton — the store is the
 * single source of truth for configurator state now. The legacy contract is preserved: with no key
 * you get the whole (flat) snapshot; with a key you get that value, and an unknown key throws.
 * @see module:configbox/store
 * @param key
 * @returns {*}
 */
configurator.getConfiguratorData = function(key) {
	var data = store.toLegacySnapshot(store.getStore().getState());
	if (key) {
		if (typeof(data[key]) === 'undefined') {
			throw 'Could not find key "' + key + '" in configurator data.';
		}
		return data[key];
	}
	else {
		return data;
	}
};

/**
 * Replaces the entire configurator state from the object provided (legacy full-blob replace).
 * Dispatches through the store so the change is committed and mirrored back to the DOM.
 * @param {Object} data
 */
configurator.replaceConfiguratorData = function(data) {
	store.getStore().dispatch(store.actions.replace(data));
};

/**
 * Sets one top-level item of the configurator state (legacy single-key set). Structural keys
 * (pricing / missing selections / questions) are routed to their proper reducers by the store.
 * @param key
 * @param data
 */
configurator.setConfiguratorDataItem = function(key, data) {
	store.getStore().dispatch(store.actions.setItem(key, data));
};

/**
 * Tells if questions have the given propName
 * @param {number} questionId
 * @param {string} propName
 * @returns {Boolean}
 */
configurator.questionHasProperty = function (questionId, propName) {
	var s = store.getStore().getState();
	return store.selectors.questionHasProp(s, questionId, propName);
};

/**
 * Gets you the value of the requested questions property
 * @param {number} questionId
 * @param {string} propName
 * @returns {*} The value requested
 */
configurator.getQuestionPropValue = function (questionId, propName) {
	var s = store.getStore().getState();
	return store.selectors.questionProp(s, questionId, propName);
};

/**
 * Returns the configurator's Redux-style store (creating and seeding it on first use). Prefer this
 * over the legacy get/set accessors in new code: dispatch actions, read via getState()/selectors,
 * and subscribe() to react to changes.
 * @returns {Object} the store API (getState/select/subscribe/dispatch)
 */
configurator.getStore = function() {
	return store.getStore();
};

configurator.blockPricing = {

	/**
	 * Puts new prices into the selections overview and the price bar, by the classes on their
	 * cells (views/blockpricing/tmpl/default.php, views/configuratorpage/tmpl/pricebar.php).
	 * @listens Event:cbPricingChange
	 * @param {object} event - jQuery event object
	 * @param {object} pricing
	 * @see JsonResponses.configuratorUpdates.pricing
	 */
	updatePricing: function (event, pricing) {

		const total = pricing.total;
		configurator.blockPricing.shownTotal = document.querySelector('.cb-pricebar-price .cb-pricebar-amount')?.textContent.trim() ?? null;

		// A question that is the quantity ordered changes the quantity while the customer
		// configures: the totals switch between "Net price" and "Net price for 10 items", and the
		// per-item rows show.
		const several = (parseInt(pricing.quantity, 10) || 1) !== 1;
		cbj('.pricing .item-quantity').text(pricing.quantity);
		cbj('.pricing .pricing-label-one').prop('hidden', several);
		cbj('.pricing .pricing-label-many').prop('hidden', !several);
		cbj('.pricing .total-per-item').prop('hidden', !several);

		cbj.each(pricing.pages, function(pageId, page) {
			cbj('.pricing-regular .pricing-configurator-page-' + pageId).html(page.price !== 0 ? page.priceFormatted : '');
			cbj('.pricing-recurring .pricing-configurator-page-' + pageId).html(page.priceRecurring !== 0 ? page.priceRecurringFormatted : '');
		});

		cbj.each(pricing.questions, function(questionId, question) {
			cbj('.pricing-regular .pricing-question-' + questionId).html(question.price !== 0 ? question.priceFormatted : '');
			cbj('.pricing-recurring .pricing-question-' + questionId).html(question.priceRecurring !== 0 ? question.priceRecurringFormatted : '');
		});

		cbj('.pricing-regular .pricing-per-item-net').html(total.pricePerItemNetFormatted);
		cbj('.pricing-regular .pricing-per-item-gross').html(total.pricePerItemGrossFormatted);
		cbj('.pricing-recurring .pricing-per-item-net').html(total.pricePerItemRecurringNetFormatted);
		cbj('.pricing-recurring .pricing-per-item-gross').html(total.pricePerItemRecurringGrossFormatted);

		cbj('.pricing-regular .pricing-total-net').html(total.priceNetFormatted);
		cbj('.pricing-regular .pricing-total-tax').html(total.priceTaxFormatted);
		cbj('.pricing-regular .pricing-total-gross').html(total.priceGrossFormatted);
		cbj('.pricing-recurring .pricing-total-net').html(total.priceRecurringNetFormatted);
		cbj('.pricing-recurring .pricing-total-tax').html(total.priceRecurringTaxFormatted);
		cbj('.pricing-recurring .pricing-total-gross').html(total.priceRecurringGrossFormatted);

		cbj('.pricing-total-plus-extras-gross').html(pricing.totalPlusExtras.priceGrossFormatted);

		if (pricing.taxesFormatted) {
			cbj.each(pricing.taxesFormatted, function(taxRate, taxAmount) {
				cbj('.pricing-regular .pricing-taxrate-' + String(taxRate).replace('.', '-')).html(taxAmount);
			});
		}

		['delivery', 'payment'].forEach(function(extra) {
			const option = pricing[extra];
			if (!option) {
				return;
			}
			cbj('.best-' + extra + '-title').text(option.title);
			cbj('.pricing-total-' + extra + '-net').html(option.priceNetFormatted);
			cbj('.pricing-total-' + extra + '-gross').html(option.priceGrossFormatted);
			cbj('.' + extra + '-cost').prop('hidden', option.priceGross === 0);
		});

		configurator.blockPricing.announceTotal();

	},

	/** The total the page showed before the latest prices */
	shownTotal: null,

	/**
	 * Tells a screen reader the new total, once and only when it changed: the figures stand in the price bar and in
	 * the overview, and neither is a live region (WCAG 4.1.3). The sentence is the price bar's data-total-announcement.
	 */
	announceTotal: function() {

		const bar = document.querySelector('.cb-pricebar-price[data-total-announcement]');
		const total = bar?.querySelector('.cb-pricebar-amount')?.textContent.trim() ?? '';

		if (!total || total === configurator.blockPricing.shownTotal) {
			return;
		}
		configurator.blockPricing.shownTotal = total;

		cbrequire(['configbox/pageloader'], function(pageloader) {
			pageloader.announce(bar.dataset.totalAnnouncement.replace('%s', () => total));
		});
	},

	/**
	 * Shows a question's new answer in the overview, or hides its row when it has none.
	 * @listens Event:cbSelectionChange
	 */
	updateSelection: function (event, questionId, selection, outputValue) {
		// Plain text: a text answer is what the visitor typed
		cbj('.question-item-outputvalue-' + questionId).text(selection ? outputValue : '');
		cbj('.question-item-' + questionId).toggleClass('hidden-item', !selection);
	}

};

configurator.blockVisualization = {

	/**
	 * Changes the visualization content when a question has changed in the configuration.
	 * @listens Event:cbSelectionChange
	 */
	updateVisualization: function(event, questionId, selection) {

		if (!selection) {
			configurator.blockVisualization.removeImage(questionId);
		}
		else {
			configurator.blockVisualization.changeImage(questionId, selection);
		}

	},

	removeImage: function(questionId) {
		cbj('.image-question-id-' + questionId).fadeOut(200);
	},

	changeImage: function(questionId, selection) {
		selection = parseInt(selection);
		cbj('.image-answer-id-' + selection).show();
		cbj('.image-question-id-' + questionId + ':not(.image-answer-id-'+ selection +')').hide();
	}

};

export default configurator;
