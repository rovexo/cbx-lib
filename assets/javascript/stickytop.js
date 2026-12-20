/* global define: false */
/**
 * @module configbox/stickytop
 *
 * How much of the viewport's top the HOST pins - a sticky or fixed site header - published on the root
 * element as --cb-host-header-height. The configurator page and the product page stop their sticky
 * columns (and anything scrolled to: scroll-margin-top) that far down, plus a gap:
 *
 *     --cb-sticky-at: var(--cb-sticky-top, calc(var(--cb-host-header-height, 0px) + var(--cb-gap-lg)))
 *
 * so a template that sets --cb-sticky-top itself (anywhere up the tree) wins, and one that sets
 * nothing gets its header measured. Without this, Joomla Cassiopeia's sticky header (235 px on the
 * demo store) covered the top of the picture column.
 *
 * What counts: a header, nav or a bar whose class says sticky/fixed, outside the component's own markup
 * (.cb-content) and the AI assistant's panel, that is position fixed or sticky, pinned at the top (its
 * computed `top` is a length, so not a bar pinned at the bottom), at least half the viewport wide and at
 * most half its height (not a drawer or a side panel). Its pinned bottom edge is `top` plus its height.
 * `data-cb-obstruction="top"` declares a bar regardless of its size, `"none"` or `"bottom"` excludes
 * one; window.stickyHeaderHeight (a number, or a function returning one) is a floor - the same
 * conventions as configurator.getTopObstructionHeight(), which measures what covers the viewport at the
 * moment of a scroll.
 *
 * Measured once the page is there, again when a counted bar changes size and when the window does. A
 * header that only becomes pinned on scroll (a class switched by the template's script) is not seen
 * before it is: such a template sets --cb-sticky-top.
 */
define([], function() {

	"use strict";

	const PROPERTY = '--cb-host-header-height';
	const CANDIDATES = 'header, nav, [class*="sticky"], [class*="fixed"], [data-cb-obstruction]';

	let started = false;
	let observer = null;
	let observed = [];

	/**
	 * The template's declared floor, if any.
	 * @returns {number}
	 */
	const getDeclaredFloor = function() {
		let floor = window.stickyHeaderHeight;
		if (typeof floor === 'function') {
			try {
				floor = floor();
			}
			catch (e) {
				floor = 0;
			}
		}
		return (typeof floor === 'number' && isFinite(floor)) ? floor : 0;
	};

	/**
	 * The host's bars pinned at the viewport's top.
	 * @returns {HTMLElement[]}
	 */
	const getPinnedHostBars = function() {
		return Array.from(document.querySelectorAll(CANDIDATES)).filter(function(el) {

			if (el.closest('.cb-content, .chatadvisor-panel')) {
				return false;
			}

			const edge = (el.getAttribute('data-cb-obstruction') || '').trim().toLowerCase();
			if (edge === 'none' || edge === 'bottom' || el.offsetHeight === 0) {
				return false;
			}

			const style = window.getComputedStyle(el);
			if ((style.position !== 'fixed' && style.position !== 'sticky') || style.visibility === 'hidden') {
				return false;
			}

			// Pinned at the top: `top` is a length, not auto
			if (isNaN(parseFloat(style.top))) {
				return false;
			}

			if (edge === 'top') {
				return true;
			}

			return el.offsetWidth >= window.innerWidth * 0.5 && el.offsetHeight <= window.innerHeight * 0.5;

		});
	};

	const measure = function() {

		const bars = getPinnedHostBars();
		let height = getDeclaredFloor();

		bars.forEach(function(bar) {
			height = Math.max(height, parseFloat(window.getComputedStyle(bar).top) + bar.offsetHeight);
		});

		document.documentElement.style.setProperty(PROPERTY, Math.round(height) + 'px');

		// Follow the bars counted now: a header that wraps or collapses changes the offset
		if (observer && (bars.length !== observed.length || bars.some((bar, i) => bar !== observed[i]))) {
			observer.disconnect();
			bars.forEach((bar) => observer.observe(bar, {box: 'border-box'}));
			observed = bars;
		}

	};

	return {

		/**
		 * Measures now and keeps the measurement current. Once per page load.
		 */
		init: function() {

			if (started) {
				return;
			}
			started = true;

			if (typeof window.ResizeObserver === 'function') {
				observer = new window.ResizeObserver(measure);
			}

			measure();
			window.addEventListener('resize', measure);

		},

	};

});
