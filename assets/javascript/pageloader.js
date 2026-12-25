/* global define: false */
/**
 * @module configbox/pageloader
 *
 * What the visitor sees while the configurator switches pages (configurator.onPageNavClick and
 * switchPage call it):
 *
 *   - at once: the step or button that was pressed shows busy;
 *   - after 150 ms (a quicker switch shows nothing): the questions column swaps to the skeleton the
 *     page renders (.cb-page-skeleton, views/configuratorpage/tmpl/default.php), aria-busy on;
 *   - after 4 s: the skeleton's "Still loading…" line;
 *   - as soon as the switch is certain: the questions column (on a phone the step header) is scrolled
 *     into view. Until that is over the page keeps its height, because the skeleton or a shorter page
 *     would make the browser jump;
 *   - when the new page is in: it fades in (configurator.css, .cb-page-enter), the page is announced
 *     in a polite live region and the focus moves to its heading.
 *
 * The visualization and the overview are left alone throughout. Nothing here animates: the classes
 * do, and prefers-reduced-motion turns their motion off.
 */
define(['cbj', 'configbox/configurator'], function(cbj, configurator) {

	"use strict";

	const SKELETON_AFTER_MS = 150;
	const STILL_LOADING_AFTER_MS = 4000;

	let timers = [];
	let liveRegion = null;

	/** The scroll of this switch: '' none, 'running', 'reached' */
	let scrollState = '';

	const clearTimers = function() {
		timers.forEach(function(timer) {
			window.clearTimeout(timer);
		});
		timers = [];
	};

	const main = function() {
		return document.querySelector('.view-configuratorpage .cb-configurator-main');
	};

	/** The document must not get shorter while the page is exchanged */
	const holdHeight = function() {
		const wrapper = configurator.getPageWrapper();
		if (wrapper && !wrapper.style.minHeight) {
			wrapper.style.minHeight = wrapper.offsetHeight + 'px';
		}
	};

	const releaseHeight = function() {
		configurator.getPageWrapper()?.style.removeProperty('min-height');
	};

	const scrollToTop = function() {
		const phone = window.matchMedia('(max-width: 767.98px)').matches;
		configurator.scrollToIfNeeded(phone ? '.view-configuratorpage .cb-configurator-head' : '.view-configuratorpage .cb-configurator-main');
	};

	/** The scroll of this switch goes on undisturbed; after it, the height is free and the place is checked once more */
	const settleAfterScroll = function(scroll) {
		if (configurator.runningScroll) {
			window.requestAnimationFrame(function() {
				settleAfterScroll(scroll);
			});
			return;
		}
		const isStopped = (scrollState === 'running');
		scrollState = '';
		releaseHeight();
		if (scroll && !isStopped) {
			scrollToTop();
		}
	};

	cbj(document).on('cbScrollEnd', function() {
		if (scrollState === 'running') {
			scrollState = 'reached';
		}
	});

	const pageloader = {

		/**
		 * The visitor asked for another page.
		 * @param {Element} trigger The step link or button that was pressed
		 */
		start: function(trigger) {

			clearTimers();
			holdHeight();

			if (trigger.classList.contains('cb-step')) {
				trigger.classList.add('is-busy');
				trigger.setAttribute('aria-busy', 'true');
			}

			const column = main();
			if (!column) {
				return;
			}

			timers.push(window.setTimeout(function() {
				column.classList.add('is-loading');
				column.setAttribute('aria-busy', 'true');
			}, SKELETON_AFTER_MS));

			timers.push(window.setTimeout(function() {
				column.classList.add('is-loading-long');
			}, STILL_LOADING_AFTER_MS));

		},

		/**
		 * The switch did not happen (answers missing on the page): back to how it was.
		 */
		cancel: function() {
			clearTimers();
			releaseHeight();
			document.querySelectorAll('.view-configuratorpage .cb-step.is-busy').forEach(function(step) {
				step.classList.remove('is-busy');
				step.removeAttribute('aria-busy');
			});
			const column = main();
			if (column) {
				column.classList.remove('is-loading', 'is-loading-long');
				column.removeAttribute('aria-busy');
			}
		},

		/** Brings the place of the page into view while the new one is loading. */
		scrollToPage: function() {
			holdHeight();
			scrollToTop();
			scrollState = configurator.runningScroll ? 'running' : '';
		},

		/**
		 * The new page's HTML is in place (it replaced the old view, busy states and all).
		 * @param {boolean} scroll Bring it into view (false when the caller scrolls itself)
		 */
		finish: function(scroll) {

			clearTimers();

			const column = main();
			if (!column) {
				releaseHeight();
				return;
			}

			column.classList.add('cb-page-enter');
			column.addEventListener('animationend', function() {
				column.classList.remove('cb-page-enter');
			}, {once: true});

			// Stopped on the way by the visitor's own wheel, touch or key: the page is theirs
			settleAfterScroll(scroll);

			pageloader.announce(column.getAttribute('data-page-announcement') || '');

			const heading = column.querySelector('.cb-configurator-title');
			if (heading) {
				heading.setAttribute('tabindex', '-1');
				heading.focus({preventScroll: true});
			}

			// The new page is in place and announced; whoever wants the focus elsewhere takes it now (configbox/chatadvisor)
			cbj(document).trigger('cbPageShown');

		},

		/**
		 * Says the text in a polite live region of its own (outside the view, which is replaced).
		 * @param {string} text
		 */
		announce: function(text) {
			if (!text) {
				return;
			}
			if (!liveRegion) {
				liveRegion = document.createElement('div');
				liveRegion.className = 'cb-live-region';
				liveRegion.setAttribute('aria-live', 'polite');
				document.body.appendChild(liveRegion);
			}
			liveRegion.textContent = '';
			window.setTimeout(function() {
				liveRegion.textContent = text;
			}, 50);
		},

	};

	return pageloader;

});
