/* global define: false */
/**
 * @module configbox/tilelayout
 *
 * Layout decisions about answer tiles that CSS cannot make, because they depend on how long the
 * titles are at the width the tiles get. Each is made per question - never per tile - so the
 * tiles of a question stay alike, and each depends on the titles and the width only, never on what
 * is chosen: choosing an answer never changes them (configurator-no-layout-shift.spec.ts).
 *
 *   - Text tiles (.is-stacked): when one title does not fit on one line beside its price, or a word
 *     not beside the price or the check mark, every tile of the question puts the price under its
 *     title. The check mark keeps its column at the right either way, chosen or not.
 *   - Picture tiles (.has-long-titles): four in a row only while every title fits two lines and every
 *     word its tile; otherwise the grid takes wider tiles (three in a row in the configurator's column).
 *   - Both (.has-long-words): when a word is wider than its tile still, or a name's first word does not fit
 *     beside the (i), the question has one tile in a row, and whether it stacks is decided for that width. A word is never divided to keep more
 *     tiles in a row: it moves to the next line whole.
 *   - Both (.is-hyphenated): when a word does not fit that one tile either, names are hyphenated.
 *   - "Not available with your selection" (.is-short on the .cb-answers-note): where the sentence does
 *     not fit its tile on one line, the question's tiles have the short form.
 *   - Another layout than the grid (the question's "How the answers are laid out", a class
 *     cb-answer-layout-* on the question) is left to configurator.css: only .is-hyphenated is decided.
 *   - The (i) of a text tile stands beside the first line of the name (--cb-info-line-top on the .answer,
 *     measured with the name where it stands while the answer can be chosen; configurator.css adds the
 *     shift while the line why it cannot be is shown).
 *
 * Each decision is measured in the reference layout (the classes off), so it cannot flip back and
 * forth. It is made again when the tiles' width changes (window, a sidebar) and after a page switch
 * (configurator.initConfiguratorPageEach), and only once the web fonts are in: Inter is loaded with
 * font-display: swap, and titles measured in the fallback font are of another length.
 */
define([], function() {

	"use strict";

	let observer = null;

	/**
	 * Measures with .is-measured on: nothing breaks, what does not fit runs over.
	 * @param {HTMLElement} answers .cb-answers
	 * @param {function(HTMLElement, HTMLElement): boolean} question Gets each tile's .cb-tile-text and .answer-title
	 * @returns {boolean} Whether it is true for one of the tiles
	 */
	const measure = function(answers, question) {
		answers.classList.add('is-measured');
		const result = anyTile(answers, question);
		answers.classList.remove('is-measured');
		return result;
	};

	/**
	 * @param {HTMLElement} answers .cb-answers
	 * @param {function(HTMLElement, HTMLElement): boolean} question
	 * @returns {boolean}
	 */
	const anyTile = function(answers, question) {
		return Array.from(answers.querySelectorAll('.cb-tile-text')).some(function(text) {
			const title = text.querySelector('.answer-title');
			return title !== null && question(text, title);
		});
	};

	/**
	 * Whether a word of the title, or the price, is wider than the space it has, or the first word went under the (i). The title's own width is
	 * read from its text: scrollWidth rounds, and a word half a pixel too wide would be divided.
	 * @param {HTMLElement} text .cb-tile-text
	 * @param {HTMLElement} title .answer-title
	 * @returns {boolean}
	 */
	const runsOver = function(text, title) {
		const range = document.createRange();
		range.selectNodeContents(title);
		const style = window.getComputedStyle(text);
		const inside = text.getBoundingClientRect().width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
		const space = Math.min(title.getBoundingClientRect().width, inside);
		return range.getBoundingClientRect().width > space + 0.02 || text.scrollWidth > text.clientWidth + 1 || startsLower(title);
	};

	/**
	 * Whether the title's first word does not fit beside the (i) and went under it, leaving the first line empty.
	 * @param {HTMLElement} title .answer-title
	 * @returns {boolean}
	 */
	const startsLower = function(title) {
		const first = title.firstChild;
		if (!first || first.nodeType !== 3 || first.data.trim() === '') {
			return false;
		}
		const range = document.createRange();
		const at = first.data.search(/\S/);
		range.setStart(first, at);
		range.setEnd(first, at + 1);
		const lineHeight = parseFloat(window.getComputedStyle(title).lineHeight);
		return range.getBoundingClientRect().top - title.getBoundingClientRect().top > lineHeight / 2;
	};

	/**
	 * @param {HTMLElement} title .answer-title
	 * @returns {number} How many lines it takes
	 */
	const countLines = function(title) {
		return Math.round(title.getBoundingClientRect().height / parseFloat(window.getComputedStyle(title).lineHeight));
	};

	/**
	 * Whether the text tiles need their titles on a line of their own: a title does not fit on one
	 * line beside its price, or one of its words does not fit beside what stands there (the price, the
	 * check mark, the (i)). A price that is not shown counts too, with no width: a rule can set it later,
	 * and it goes where the others are.
	 * @param {HTMLElement} answers .cb-answers
	 * @returns {boolean}
	 */
	const needsStacking = function(answers) {
		answers.classList.remove('is-stacked');
		return measure(answers, function(text, title) {
			return runsOver(text, title) || (text.querySelector('.cb-tile-aside') !== null && countLines(title) > 1);
		});
	};

	/**
	 * Whether the picture tiles are too narrow for their titles at four in a row.
	 * @param {HTMLElement} answers .cb-answers-pictures
	 * @returns {boolean}
	 */
	const hasLongTitles = function(answers) {
		answers.classList.remove('has-long-titles');
		return measure(answers, function(text, title) {
			return runsOver(text, title) || countLines(title) > 2;
		});
	};

	/**
	 * Decides how the tiles share a row, for the number in a row the grid has now.
	 * @param {HTMLElement} answers
	 */
	const arrange = function(answers) {
		if (answers.classList.contains('cb-answers-pictures')) {
			answers.classList.toggle('has-long-titles', hasLongTitles(answers));
		}
		else {
			answers.classList.toggle('is-stacked', needsStacking(answers));
		}
	};

	/**
	 * Picks the sentence or its short form for the tiles that can say why their answer cannot be chosen.
	 * @param {HTMLElement} answers .cb-answers, or the only .answer of a question
	 */
	const layoutNotes = function(answers) {
		const notes = Array.from(answers.querySelectorAll('.cb-answers-note')).filter(function(note) {
			return note.querySelector('.cb-answers-note-full') !== null;
		});
		notes.forEach(function(note) {
			note.classList.remove('is-short');
		});
		const needsShort = notes.some(function(note) {
			return note.scrollWidth > note.clientWidth;
		});
		notes.forEach(function(note) {
			note.classList.toggle('is-short', needsShort);
		});
	};

	/**
	 * @param {HTMLElement} answers .cb-answers, or the only .answer of a question
	 */
	const layout = function(answers) {
		if (answers.offsetWidth === 0) {
			return;
		}
		layoutTiles(answers);
		layoutNotes(answers);
		placeInfoButtons(answers);
	};

	/**
	 * Where the first line of each text tile's name stands, for its (i).
	 * @param {HTMLElement} answers .cb-answers, or the only .answer of a question
	 */
	const placeInfoButtons = function(answers) {
		const list = answers.classList.contains('answer') ? [answers] : Array.from(answers.querySelectorAll(':scope > .answer'));
		list.forEach(function(answer) {
			const title = answer.querySelector(':scope > .cb-tile:not(.cb-tile-stacked) .answer-title');
			if (!title || !answer.querySelector(':scope > .cb-answer-info')) {
				return;
			}
			const text = title.closest('.cb-tile-text');
			const shift = parseFloat(window.getComputedStyle(text).top) || 0;
			const firstLine = title.getClientRects()[0] || title.getBoundingClientRect();
			const lineHeight = parseFloat(window.getComputedStyle(title).lineHeight) || firstLine.height;
			const top = firstLine.top - answer.getBoundingClientRect().top - shift + lineHeight / 2;
			answer.style.setProperty('--cb-info-line-middle', top.toFixed(1) + 'px');
		});
	};

	/**
	 * @param {HTMLElement} answers
	 */
	const layoutTiles = function(answers) {
		if (!answers.classList.contains('cb-answers')) {
			return;
		}
		answers.classList.remove('has-long-words', 'is-hyphenated');
		// Another layout than the grid (the question's answer_layout, configurator.css) lays itself out;
		// only a word wider than its tile is still hyphenated.
		if (hasOwnLayout(answers)) {
			answers.classList.remove('is-stacked', 'has-long-titles');
			answers.classList.toggle('is-hyphenated', measure(answers, runsOver));
			return;
		}
		arrange(answers);
		if (measure(answers, runsOver)) {
			answers.classList.add('has-long-words');
			arrange(answers);
			answers.classList.toggle('is-hyphenated', measure(answers, runsOver));
		}
	};

	/**
	 * Whether the question lays its answers out in another layout than the grid (cb-answer-layout-row,
	 * -compact, -pictures or a store's own).
	 * @param {HTMLElement} answers .cb-answers
	 * @returns {boolean}
	 */
	const hasOwnLayout = function(answers) {
		const question = answers.closest('.question');
		if (!question) {
			return false;
		}
		return Array.from(question.classList).some(function(name) {
			return name.indexOf('cb-answer-layout-') === 0 && name !== 'cb-answer-layout-grid';
		});
	};

	const widths = new WeakMap();

	return {

		/**
		 * Lays out the tiles of the configurator page now and whenever their width changes.
		 */
		init: function() {

			if (observer) {
				observer.disconnect();
			}

			const containers = document.querySelectorAll('.view-configuratorpage .cb-answers, .view-configuratorpage .question > .answer');

			if (containers.length === 0 || typeof window.ResizeObserver !== 'function') {
				return;
			}

			observer = new window.ResizeObserver(function(entries) {
				entries.forEach(function(entry) {
					const width = Math.round(entry.contentRect.width);
					if (widths.get(entry.target) !== width) {
						widths.set(entry.target, width);
						layout(entry.target);
					}
				});
			});

			document.fonts.ready.then(function() {
				containers.forEach(function(answers) {
					widths.delete(answers);
					observer.observe(answers);
				});
			});

		},

	};

});
