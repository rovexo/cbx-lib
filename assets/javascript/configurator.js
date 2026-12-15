/* global alert, confirm, alert, console, define, cbrequire: false */
/* jshint -W116 */
/**
 * @module configbox/configurator
 */
define(['cbj', 'configbox/server', 'configbox/store', 'cbj.bootstrap'], function(cbj, server, store) {

	"use strict";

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

		// Handler to toggle page selection display when the user clicks on a page title in the selections block
		cbj(document).on('click', '.configurator-page-title', this.blockPricing.toggleSelectionsVisibility);
		// The titles are role="button" (views/blockpricing): Enter and Space open them as a click does.
		cbj(document).on('keydown', '.configurator-page-title[role="button"]', function(event) {
			if (event.key === 'Enter' || event.key === ' ') {
				event.preventDefault();
				configurator.blockPricing.toggleSelectionsVisibility.call(this);
			}
		});

		// Handler for add to cart - validates selections etc
		cbj(document).on('click', '.trigger-add-to-cart', this.onAddToCart);

		// Handles clicks on nav tabs and next/prev buttons
		cbj(document).on('click', '.trigger-switch-page', this.onPageNavClick);

		// An answer's info icon can sit inside its label (image answers put it at the end of the
		// title). The label would turn a click on it into a selection: cancel that default. The
		// popover opens on focus and the modal on Bootstrap's own click handler, so both still work.
		cbj(document).on('click', '.view-configuratorpage label .answer-info-icon', function(event) {
			event.preventDefault();
		});
		// The modal variant is an anchor without href: Enter and Space open it as a click does.
		cbj(document).on('keydown', '.view-configuratorpage .answer-info-icon[data-bs-toggle="modal"]', function(event) {
			if (event.key === 'Enter' || event.key === ' ') {
				event.preventDefault();
				this.click();
			}
		});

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

		// Deals with History back/forward and setting the right page
		window.addEventListener('popstate', function(event) {
			if (event && event.state && event.state.cbPageId) {
				configurator.switchPage(event.state.cbPageId);
			}
		});

		this.initDeferredPageNav();
		this.initSelectionImageSwitcher();

	};

	configurator.requestInProgress = false;

	configurator.initConfiguratorPageEach = function() {
		this.initQuestions();
		this.initImagePreloading();
		this.initStickyBlock();
		this.initBsPopovers();
		this.initBsModals();
		this.initTabBarScroll();
	};

	/**
	 * On a narrow screen the page tabs scroll sideways (configurator.css). Scrolls the bar so the
	 * current page's tab is in view - on page 4 of 4 it would otherwise sit off-screen. Moves the
	 * bar only (scrollLeft), never the window.
	 */
	configurator.initTabBarScroll = function() {
		document.querySelectorAll('.view-configuratorpage .block-navigation.tab-style .nav-tabs').forEach(function(bar) {
			// Shows a chevron at the edge that has more tabs behind it (configurator.css), so the bar
			// reads as scrollable - a tap on it scrolls the bar a step.
			const wrapper = bar.parentElement;
			const markEdges = function() {
				const max = bar.scrollWidth - bar.clientWidth;
				wrapper.classList.toggle('cb-tabs-more-start', max > 1 && bar.scrollLeft > 1);
				wrapper.classList.toggle('cb-tabs-more-end', max > 1 && bar.scrollLeft < max - 1);
			};
			if (!bar.dataset.cbTabsScroll) {
				bar.dataset.cbTabsScroll = '1';
				bar.addEventListener('scroll', markEdges, {passive: true});
				['start', 'end'].forEach(function(side) {
					const button = document.createElement('button');
					button.type = 'button';
					button.className = 'cb-tabs-scroll cb-tabs-scroll-' + side;
					button.tabIndex = -1;
					button.setAttribute('aria-hidden', 'true');
					button.addEventListener('click', function() {
						const step = Math.max(bar.clientWidth * 0.7, 80);
						bar.scrollBy({left: (side === 'start') ? -step : step, behavior: 'smooth'});
					});
					wrapper.appendChild(button);
				});
				// The web font can widen the tabs after this ran
				document.fonts?.ready.then(markEdges);
			}

			const active = bar.querySelector('.nav-link.active');
			if (active && bar.scrollWidth > bar.clientWidth) {
				const barBox = bar.getBoundingClientRect();
				const tabBox = active.getBoundingClientRect();
				if (tabBox.left < barBox.left || tabBox.right > barBox.right) {
					bar.scrollLeft += (tabBox.left - barBox.left) - (barBox.width - tabBox.width) / 2;
				}
			}
			markEdges();
		});

		// Once per page load: a resize (phone turned) can start or end the overflow.
		if (!configurator.tabBarResizeBound) {
			configurator.tabBarResizeBound = true;
			window.addEventListener('resize', function() {
				document.querySelectorAll('.view-configuratorpage .block-navigation.tab-style .nav-tabs').forEach(function(bar) {
					bar.dispatchEvent(new Event('scroll'));
				});
			});
		}
	};

	configurator.onAddToCart = function(event) {

		// For backwards compatibility, add-to-cart buttons were regular links before
		event.preventDefault();
		event.stopPropagation();

		let btn = cbj(this);

		if (configurator.getBtnState(btn) === 'processing') {
			return;
		}

		configurator.setBtnState(btn, 'processing');

		configurator.queueRequest(function() {

			var data = {
				cartPositionId: configurator.getCartPositionId()
			};

			server.makeRequest('configuratorpage', 'getMissingSelectionsProduct', data)

				.done(function(missingSelections) {

					if (missingSelections.length !== 0) {

						configurator.noScroll = true;

						configurator.switchPage(missingSelections[0].pageId, function() {
							delete configurator.noScroll;
							configurator.addValidationErrors(missingSelections);
							configurator.setBtnState(btn, 'normal');
							configurator.scrollToIfNeeded('#question-' + missingSelections[0].id);
						});

						configurator.setBtnState(btn, 'normal');
						return;

					}

					server.makeRequest('configuratorpage', 'addConfigurationToCart', data)

						.always(function() {
							configurator.setBtnState(btn, 'normal');
						})

						.done(function(response) {

							if (response.success === true) {
								window.location.href = response.redirectUrl;
							}
							else {
								configurator.setBtnState(btn, 'normal');
								alert(response.feedback);
							}

						});

				});

		});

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

			server.makeRequest('configuratorpage', 'getMissingSelectionsPage', data)

				.done(function(missingSelections) {

					if (missingSelections.length !== 0) {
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
				});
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
	 * @returns {Array<{position: string, top: number, bottom: number, declared: boolean, edge: string}>}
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

			window.scrollTo({
				top: scrollPosition,
				behavior: 'smooth'
			});
		}

	}


	/**
	 * Runs fn once every selection the customer made has reached the server: answers still waiting
	 * for their typing delay are sent now, and fn waits for the whole selection queue (uploads
	 * included). Runs fn immediately when nothing is pending.
	 *
	 * It used to wait for the NEXT serverResponseReceived only - with two selections queued, add to
	 * cart ran after the first; an upload never counted at all; and a text answer still inside its
	 * typing delay went out after the cart was already checked (or not at all).
	 *
	 * @param {function} fn
	 */
	configurator.queueRequest = function(fn) {

		configurator.flushScheduledSelectionSends();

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
	 *
	 * @param {jQuery} btn
	 * @param {string} state - 'normal', 'processing'
	 */
	configurator.setBtnState = function(btn, state) {

		btn.data('state', state);

		switch (state) {
			case 'normal':

				if (btn.data('btn-text-state-normal') !== undefined) {
					btn.html(btn.data('btn-text-state-normal'));
				}
				btn.removeClass('processing');
				btn.width('auto');
				break;

			case 'processing':
				btn.width(btn.width());
				btn.data('btn-text-state-normal', btn.html());
				btn.addClass('processing');
				btn.html( btn.data('btn-text-state-processing') || '<i class="fas fa-spin fa-spinner"></i>');
				break;

		}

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
	 * Refreshes the configurator page view, showing the page as requested by param pageId.
	 *
	 * @param {Number} pageId
	 * @param {Function=} callback
	 */
	configurator.switchPage = function(pageId, callback) {

		if (cbj('.configurator-page-wrapper').length === 0) {
			cbj('.kenedo-view.view-configuratorpage').wrap('<div class="configurator-page-wrapper"></div>');
		}

		cbj(document).trigger('cbPageSwitchStart', [pageId]);

		server.injectHtml(
			'.configurator-page-wrapper',
			'configuratorpage',
			'getPageHtml',
			{pageId: pageId},
			function() {
				// The injected HTML carries a fresh #configurator-data blob for the new page. Sync the
				// store to it before anything downstream reads pageId (page switch handlers, and every
				// subsequent makeSelection call that sends pageId to the server).
				configurator.reseedStoreFromDom();
				cbj(document).trigger('cbPageSwitchEnd', [pageId]);
				if (!configurator.noScroll) {
					configurator.scrollToIfNeeded('.kenedo-view.view-configuratorpage');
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
		configurator.getQuestionDiv(questionId).addClass('non-applying-question').removeClass('applying-question');
	};

	/**
	 * @listens Event:cbAnswerActivation
	 * @param {Event}	event
	 * @param {Number} 	questionId
	 * @param {Number} 	answerId
	 */
	configurator.onAnswerActivation = function(event, questionId, answerId) {
		cbj('#answer-' + answerId).removeClass('non-applying-answer').addClass('applying-answer');
	};

	/**
	 * @listens Event:cbAnswerDeactivation
	 * @param {Event}	event
	 * @param {Number} 	questionId
	 * @param {Number} 	answerId
	 */
	configurator.onAnswerDeactivation = function(event, questionId, answerId) {
		cbj('#answer-' + answerId).addClass('non-applying-answer').removeClass('applying-answer');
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
		cbj(this).closest('form').submit();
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
				const question = cbj('#question-' + questionId);
				if (question.length === 0 || question.is('.type-' + type) === false) {
					return;
				}
				question.find('.form-group').addClass('has-error');
				question.find('.validation-message-target').html(message).show();
			},
			onValidationMessageCleared: function(event, questionId) {
				const question = cbj('#question-' + questionId);
				if (question.length === 0 || question.is('.type-' + type) === false) {
					return;
				}
				question.find('.form-group').removeClass('has-error');
				question.find('.validation-message-target').html('').hide();
			}
		};

		const questionObject = cbj.extend({}, defaults, methods || {});

		configurator.registerQuestionType(type, questionObject);

		return questionObject;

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

				});

				// Every question type on the page has bound its handlers - stamp the view, because
				// nothing else observable says so. The init runs asynchronously behind two module
				// loads, so a rendered DOM does NOT mean the change/click handlers exist yet: a
				// synthetic event dispatched before this point is silently lost (the input looks
				// selected, no makeSelection fires, rules never re-evaluate). Test automation and
				// customization JS wait for this class instead of guessing.
				cbj('.kenedo-view.view-configuratorpage').addClass('questions-init-done');

			});

		});

	};

	configurator.initBsModals = function() {
		let modalTriggers = cbj('*[data-toggle="modal"], *[data-bs-toggle="modal"]');
		if (modalTriggers.length > 0) {
			cbrequire(['cbj', 'bootstrap']);
		}

	};

	/**
	 * This inits Bootstrap pop-overs.
	 */
	configurator.initBsPopovers = function() {
		if (cbj('.cb-popover').length === 0) {
			return;
		}

		cbj(document).on('hidden.bs.modal', function () {
			cbj('.modal-backdrop').blur().remove();
		});

		cbrequire(['cbj', 'cbj.bootstrap'], function(cbj) {

			cbj('.cb-popover').each(function () {

				const customPopover = cbj(this);

				let customClass = cbj(this).data('customClass');
				if (typeof(customClass) !== 'undefined') {
					customClass += ' cb-popover-actual';
					cbj(this).data('customClass', customClass);
				}
				else {
					cbj(this).data('customClass', 'cb-popover-actual');
				}

				if (customPopover.data('trigger') === 'hover') {

					customPopover.popover({
						html: true,
						trigger: 'manual',
						sanitize: true,
						container: 'body',
						boundary: 'window',
						animation: false,
						delay: {show: 100, hide: 100}
					}).on('mouseenter', function () {
						const self = this;
						cbj(self).popover('show');
						cbj('.popover').off('.hoverfix')
							.on('mouseenter.hoverfix', () => clearTimeout(cbj(self).data('hideTimer')))
							.on('mouseleave.hoverfix', () => cbj(self).popover('hide'));
					}).on('mouseleave', function () {
						const self = this;
						const t = setTimeout(() => {
							if (!cbj('.popover:hover').length) cbj(self).popover('hide');
						}, 120);
						cbj(self).data('hideTimer', t);
					})

				}
				else {
					customPopover.popover({
						html: true,
						sanitize: true,
						container: 'body',
						boundary: 'window',
						animation: false,
						delay: {show: 100, hide: 100}
					});
				}

				customPopover.get(0).addEventListener('shown.bs.popover', function() {
					const $t = cbj(this);
					let content = $t.data('content');
					let isHtml = false;
					try {
						const tpl = document.createElement("template");
						tpl.innerHTML = content.trim();
						isHtml = (tpl.content.children.length > 0);
					}
					catch {

					}
					if (!isHtml) {
						cbj('.cb-popover-actual').css('visibility', 'visible');
						return;
					}

					const $pop = cbj($t.data('content'));

					if ($pop.find('img').length === 0) {
						cbj('.cb-popover-actual').css('visibility', 'visible');
						return;
					}

					$pop.find('img').one('load', function () {
						const inst = $t.data('bs.popover');
						if (inst && inst._popper && inst._popper.forceUpdate) {
							inst._popper.forceUpdate();
							cbj('.cb-popover-actual').css('visibility', 'visible');
						}
					}).each(function () {
						if (this.complete) cbj(this).trigger('load');
					});
				});

				customPopover.on('shown.bs.popover', function () {
					const $t = cbj(this);
					const $pop = cbj($t.data('content'));

					if ($pop.find('img').length === 0) {
						cbj('.cb-popover-actual').css('visibility', 'visible');
						return;
					}

					$pop.find('img').one('load', function () {
						const inst = $t.data('bs.popover');
						if (inst && inst._popper && inst._popper.scheduleUpdate) {
							inst._popper.scheduleUpdate();
							cbj('.cb-popover-actual').css('visibility', 'visible');
						}
					}).each(function () {
						if (this.complete) cbj(this).trigger('load');
					});
				});

			});
		});
	};

	configurator.initSelectionImageSwitcher = function() {
		cbj(document).on('click', '.trigger-show-visualization', function() {
			cbj('.overviews').addClass('show-visualization').removeClass('show-selections');
		});

		cbj(document).on('click', '.trigger-show-selections', function() {
			cbj('.overviews').addClass('show-selections').removeClass('show-visualization');
		});
	};

	configurator.initStickyBlock = function() {

		// No sticky block, no initialization.. :)
		if (cbj('.sticky-block').length === 0) {
			return;
		}

		configurator.floater = cbj('.sticky-block');

		let floaterOffset	= configurator.floater.offset();
		let floaterHeight 	= configurator.floater.height();
		let highestCol		= 0;
		let topPadding		= 20;
		let colsHaveCollapsed = false;

		if (configurator.stickyBlockHandlersAttached === true) {
			return;
		}

		configurator.stickyBlockHandlersAttached = true;

		// This checks regularly if the columns have collapsed and which is the higher one
		window.setInterval(function(){

			floaterHeight = configurator.floater.height();
			floaterOffset = configurator.floater.offset();

			let lastTopOffset = null;

			configurator.floater.closest('.row').children().each(function(){

				if (lastTopOffset !== null && lastTopOffset !== cbj(this).offset().top) {
					colsHaveCollapsed = true;
				}

				lastTopOffset = cbj(this).offset().top;

				if (cbj(this).innerHeight() > highestCol) {
					if (cbj(this).find('.overviews').length) {
						return;
					}
					highestCol = cbj(this).innerHeight();
				}
			});

		}, 200);

		// This applies padding to the sticky block so it stays in sight
		cbj(window).scroll(function() {

			if (configurator.floater.length === 0) {
				return;
			}

			if (colsHaveCollapsed === true) {
				configurator.floater.css('padding-top', 0);
				return;
			}

			let windowTop = cbj(window).scrollTop();

			if (windowTop + topPadding  > floaterOffset.top) {
				let delta = windowTop - floaterOffset.top + topPadding;
				if (delta + floaterHeight < highestCol - topPadding) {
					configurator.floater.css('padding-top', delta);
				}

			} else {
				configurator.floater.css('padding-top', 0);
			}

		});

	};

	configurator.initDeferredPageNav = function() {

		var requestInProgress;
		var redirectUrl;
		var submittingForm;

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

		// In M2, the configurator is within M2's 'add to cart' form. This delays submission to after xhr calls are done
		cbj('.view-configuratorpage').closest('form').on('submit', function(event) {

			if (requestInProgress === true) {
				event.preventDefault();
				event.stopImmediatePropagation();
				submittingForm = cbj(this);
			}

		});

		cbj(document).on('ajaxStart', function() {
			requestInProgress = true;
		});

		cbj(document).on('ajaxStop', function() {

			requestInProgress = false;

			if (redirectUrl) {
				window.location.href = redirectUrl;
				return;
			}

			if (submittingForm) {
				if (submittingForm.find('button[type=submit]').length !== 0) {
					submittingForm.find('button[type=submit]').trigger('click');
				}
				else {
					submittingForm.trigger('submit');
				}

				submittingForm = null;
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
	 * @returns {boolean} true while a scheduled store waits for its delay
	 */
	configurator.hasScheduledSelectionSends = function() {
		return Object.keys(scheduledSelectionSends).length !== 0;
	};

	configurator.sendSelectionToServer = function(questionId, selection, confirmed) {

		cbj(document).trigger('serverRequestSent');

		// Update the visualization immediately for better responsiveness
		configurator.blockVisualization.updateVisualization(null, questionId, parseInt(selection));

		configurator.enqueueSelectionRequest(function(finish) {

			cbrequire(['configbox/server'], function(server) {

				const data = {
					languageTag:		server.config.languageTag,
					questionId: 		questionId,
					selection: 			selection,
					confirmed: 			(confirmed) ? '1':'0',
					cart_position_id: 	configurator.getCartPositionId(),
					productId: 			configurator.getProductId(),
					pageId: 			configurator.getPageId()
				};

				server.makeRequest('configuratorpage', 'makeSelection', data)

					// Release the queue on success AND failure - a failed request must not
					// wedge every later selection. Registered BEFORE the handler below on
					// purpose: jQuery runs a deferred's callbacks in the order they were added
					// and stops at the first one that throws, so with the order reversed a
					// handler exception left the queue stuck for the rest of the page's life -
					// radios checked, nothing sent.
					.always(function() {
						finish();
					})

					.done(function(response) {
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
					});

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

		if (typeof(data.error) !== 'undefined') {
			configurator.showValidationError(data.requestedChange.questionId, data.error);
			return;
		}
		else {
			configurator.clearValidationError(data.requestedChange.questionId);
		}

		// In case the server asks for confirmation for conflict resolution, ask the user
		if (data.confirmationText) {

			// Get confirmation from the user
			var confirmed = window.confirm(data.confirmationText);

			// Either do another run with 'confirmed' on or restore to the original selection
			if (confirmed) {
				configurator.sendSelectionToServer(data.requestedChange.questionId, data.requestedChange.selection, true);
			}
			else {
				configurator.updateSelection(data.originalValue.questionId, data.originalValue.selection, data.originalValue.outputValue, 'system');
			}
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

		cbj.each(pricing.questions, function(questionId, question){

			cbj('.question-price-' + questionId).html(question.priceFormatted);

			if (question.price === 0) {
				cbj('.question-price-' + questionId).closest('.question-price-wrapper').hide();
			}
			else {
				cbj('.question-price-' + questionId).closest('.question-price-wrapper').show();
			}


			cbj('.question-price-recurring-' + questionId).html(question.priceRecurringFormatted);

			if (question.priceRecurring === 0) {
				cbj('.question-price-recurring-' + questionId).closest('.question-price-recurring-wrapper').hide();
			}
			else {
				cbj('.question-price-recurring-' + questionId).closest('.question-price-recurring-wrapper').show();
			}

		});

		cbj.each(pricing.answers, function(answerId, answer) {

			cbj('.answer-price-' + answerId).html(answer.priceFormatted);

			if (answer.price === 0) {
				cbj('.answer-price-' + answerId).closest('.answer-price-wrapper').hide();
			}
			else {
				cbj('.answer-price-' + answerId).closest('.answer-price-wrapper').show();
			}

			cbj('.answer-price-recurring-' + answerId).html(answer.priceRecurringFormatted);

			if (answer.priceRecurring === 0) {
				cbj('.answer-price-recurring-' + answerId).closest('.answer-price-recurring-wrapper-recurring').hide();
			}
			else {
				cbj('.answer-price-recurring-' + answerId).closest('.answer-price-recurring-wrapper').show();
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
		 * Toggles visibility of the list of selections.
		 * @listens click on configurator pages
		 */
		toggleSelectionsVisibility : function() {

			// If page is empty don't proceed
			if (cbj(this).closest('.no-questions').length) {
				return;
			}

			// Toggle the page pricing
			cbj(this).find('.pricing-configurator-page').slideToggle(100);

			// Toggle the question list
			const title = this;
			cbj(this).closest('.configurator-page').find('.question-list').slideToggle(100,function(){
				const expanded = cbj(this).closest('.configurator-page').toggleClass('configurator-page-expanded').hasClass('configurator-page-expanded');
				title.setAttribute('aria-expanded', expanded ? 'true' : 'false');
			});
		},

		/**
		 * Handler to update prices in the overview block.
		 * @listens Event:cbPricingChange
		 * @param {object} event - jQuery event object
		 * @param {object} pricing
		 * @see JsonResponses.configuratorUpdates.pricing
		 */
		updatePricing: function (event, pricing) {

			cbj('.pricing-regular .item-quantity').html(pricing.quantity);
			cbj('.pricing-recurring .item-quantity').html(pricing.quantity);

			// A question that is the quantity ordered changes the quantity while the customer configures:
			// the totals switch between "Net price" and "Net price for 10 items" (the per-item rows
			// follow further down).
			const several = (parseInt(pricing.quantity, 10) || 1) !== 1;
			cbj('.pricing-regular .pricing-label-one, .pricing-recurring .pricing-label-one').toggle(!several);
			cbj('.pricing-regular .pricing-label-many, .pricing-recurring .pricing-label-many').toggle(several);

			cbj('.pricing-regular .pricing-per-item-total').html(pricing.total.pricePerItemFormatted);
			cbj('.pricing-recurring .pricing-per-item-total').html(pricing.total.pricePerItemRecurringFormatted);

			cbj('.pricing-regular .pricing-total').html(pricing.total.priceFormatted);
			cbj('.pricing-recurring .pricing-total').html(pricing.total.priceRecurringFormatted);

			// Deal with pricing updates in pages
			cbj.each(pricing.pages, function(pageId, page) {
				var pagePrice = (page.price !== 0) ? page.priceFormatted : '';
				cbj('.pricing-regular .pricing-configurator-page-' + pageId).html(pagePrice);
				var pagePriceRecurring = (page.priceRecurring) ? page.priceRecurringFormatted : '';
				cbj('.pricing-recurring .pricing-configurator-page-' + pageId).html(pagePriceRecurring);
			});

			// Deal with pricing updates in questions
			cbj.each(pricing.questions, function(questionId, question) {
				var questionPrice = (question.price !== 0) ? question.priceFormatted : '';
				cbj('.pricing-regular .pricing-question-' + questionId).html(questionPrice);
				var questionPriceRecurring = (question.priceRecurring !== 0) ? question.priceRecurringFormatted : '';
				cbj('.pricing-recurring .pricing-question-' + questionId).html(questionPriceRecurring);
			});

			// Update price per item regular
			cbj('.pricing-regular .pricing-per-item-net').html(pricing.total.pricePerItemNetFormatted);
			cbj('.pricing-regular .pricing-per-item-tax').html(pricing.total.pricePerItemTaxFormatted);
			cbj('.pricing-regular .pricing-per-item-gross').html(pricing.total.pricePerItemGrossFormatted);

			// Update price per item recurring
			cbj('.pricing-recurring .pricing-per-item-net').html(pricing.total.pricePerItemRecurringNetFormatted);
			cbj('.pricing-recurring .pricing-per-item-tax').html(pricing.total.pricePerItemRecurringTaxFormatted);
			cbj('.pricing-recurring .pricing-per-item-gross').html(pricing.total.pricePerItemRecurringGrossFormatted);

			// Update regular product totals
			cbj('.pricing-regular .pricing-total-net').html(pricing.total.priceNetFormatted);
			cbj('.pricing-regular .pricing-total-tax').html(pricing.total.priceTaxFormatted);
			cbj('.pricing-regular .pricing-total-gross').html(pricing.total.priceGrossFormatted);

			// Update recurring product totals
			cbj('.pricing-recurring .pricing-total-net').html(pricing.total.priceRecurringNetFormatted);
			cbj('.pricing-recurring .pricing-total-tax').html(pricing.total.priceRecurringTaxFormatted);
			cbj('.pricing-recurring .pricing-total-gross').html(pricing.total.priceRecurringGrossFormatted);

			// Update total plus shipping and delivery
			cbj('.pricing-total-plus-extras-net').html(pricing.totalPlusExtras.priceTaxFormatted);
			cbj('.pricing-total-plus-extras-tax').html(pricing.totalPlusExtras.priceNetFormatted);
			cbj('.pricing-total-plus-extras-gross').html(pricing.totalPlusExtras.priceGrossFormatted);

			// Update taxes
			if (pricing.taxesFormatted) {
				cbj.each(pricing.taxesFormatted,function(taxRate,taxAmount){
					var strTaxRate = String(taxRate);
					cbj('.pricing-regular .pricing-taxrate-' + strTaxRate.replace('.','-')).html(taxAmount);
				});
			}

			// Update delivery data
			if (pricing.delivery) {
				cbj('.best-delivery-title').text(pricing.delivery.title);
				cbj('.pricing-total-delivery-net').html(pricing.delivery.priceNetFormatted);
				cbj('.pricing-total-delivery-tax').html(pricing.delivery.priceTaxFormatted);
				cbj('.pricing-total-delivery-gross').html(pricing.delivery.priceGrossFormatted);
				cbj('.delivery-cost').each(function(){
					if (pricing.delivery.priceGross === 0) {
						cbj(this).slideUp();
					}
					else {
						cbj(this).slideDown();
					}
				});
			}

			// Update payment option data
			if (pricing.payment) {
				cbj('.best-payment-title').text(pricing.payment.title);
				cbj('.pricing-total-payment-net').html(pricing.payment.priceNetFormatted);
				cbj('.pricing-total-payment-tax').html(pricing.payment.priceTaxFormatted);
				cbj('.pricing-total-payment-gross').html(pricing.payment.priceGrossFormatted);
				cbj('.payment-cost').each(function(){
					if (pricing.payment.priceGross === 0) {
						cbj(this).slideUp();
					}
					else {
						cbj(this).slideDown();
					}
				});
			}

			cbj('.pricing-quantity').text(pricing.quantity);

			// Show/hide the total per item lines
			if (pricing.quantity > 1) {

				cbj('.total-per-item').each(function(){
					if (cbj(this).css('display') === 'none') {
						cbj(this).slideDown(100);
					}
				});

				cbj('.quantity-display').each(function(){
					if (cbj(this).css('display') === 'none') {
						cbj(this).slideDown(100);
					}
				});

			}
			else {

				cbj('.total-per-item').each(function(){
					if (cbj(this).css('display') !== 'none') {
						cbj(this).slideUp(100);
					}
				});

				cbj('.quantity-display').each(function(){
					if (cbj(this).css('display') !== 'none') {
						cbj(this).slideUp(100);
					}
				});

			}

		},

		/**
		 * Handler for the event below. Changes the price module content when the system changed a question.
		 * @listens Event:cbSelectionChange
		 */
		updateSelection: function (event, questionId, selection, outputValue) {

			// Removal
			if (!selection) {
				// Hide the item
				cbj('.question-item-' + questionId ).slideUp(100, function(){
					cbj(this).addClass('hidden-item');
				});
			}
			// Change
			else {
				// Change the output value. It is plain text (a text answer is what the visitor typed), so
				// it goes in as text, never as markup.
				cbj('.question-item-outputvalue-' + questionId ).text(outputValue);
				// Show in case item is hidden
				cbj('.hidden-item.question-item-' + questionId ).slideDown(100, function(){
					cbj(this).removeClass('hidden-item');
				});
			}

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

	return configurator;

});
