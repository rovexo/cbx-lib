/* global define: false */
/**
 * @module configbox/properties/pageLayout
 *
 * The Kenedo "pagelayout" property (external/kenedo/properties/pagelayout.php): the configurator page
 * layout of a product, or the store's default in Settings.
 *
 * The template renders every control in its current state; this keeps three things in step with them:
 *   - the hidden input the form posts (the layout as JSON, '' for "Store default"),
 *   - the little picture of each screen size,
 *   - the preset: picking one sets every control, and changing a control by hand makes it Custom.
 *
 * Delegated from the document - the admin swaps forms in and out without a page load. Texts come from
 * the template (data-texts) and are written with textContent.
 */
define([], function() {

	"use strict";

	const BREAKPOINTS = ['desktop', 'tablet', 'phone'];
	const PLACES = ['top', 'left', 'right'];

	let bound = false;

	/**
	 * @param {HTMLElement} root
	 * @returns {Object<string, Object>}
	 */
	const getPresets = (root) => JSON.parse(root.dataset.presets || '{}');

	/**
	 * @param {HTMLElement} root
	 * @returns {{widths: string, short: Object<string, string>}}
	 */
	const getTexts = (root) => JSON.parse(root.dataset.texts || '{}');

	/**
	 * The column widths in percent, while the layout stores twelfths - as ConfigboxPageLayout::getWidthsText()
	 * @param {string} pattern with two %s: the left share, then the right one
	 * @param {number} left The left column, 3 to 9 of 12
	 * @returns {string} e.g. "Left 58 % · right 42 %"
	 */
	const widthsText = (pattern, left) => {
		const leftPercent = Math.round(left * 100 / 12);
		return pattern.replace('%s', String(leftPercent)).replace('%s', String(100 - leftPercent));
	};

	/**
	 * Writes the widths text under a slider, and the same for a screen reader's reading of the slider.
	 * @param {HTMLElement} size
	 * @param {Object} texts
	 * @param {number} left
	 */
	const showWidths = (size, texts, left) => {
		const text = widthsText(texts.widths, left);
		size.querySelector('.cb-page-layout-widths-value').textContent = text;
		size.querySelector('.cb-page-layout-left').setAttribute('aria-valuetext', text);
	};

	/**
	 * The arrangement the controls of one screen size show.
	 * @param {HTMLElement} size
	 * @returns {{left?: number, blocks: Array<{block: string, place?: string, visible: boolean}>}}
	 */
	const readSize = (size) => {
		const columns = size.dataset.breakpoint !== 'phone';
		const blocks = Array.from(size.querySelectorAll('.cb-page-layout-block')).map((row) => {
			const entry = {block: row.dataset.block};
			if (columns) {
				entry.place = row.querySelector('.cb-page-layout-place').value;
			}
			entry.visible = row.querySelector('.cb-page-layout-visible').checked;
			return entry;
		});
		if (!columns) {
			return {blocks};
		}
		return {left: parseInt(size.querySelector('.cb-page-layout-left').value, 10), blocks};
	};

	/**
	 * Sets one screen size's controls to an arrangement.
	 * @param {HTMLElement} size
	 * @param {{left?: number, blocks: Array<{block: string, place?: string, visible: boolean}>}} settings
	 * @param {Object} texts
	 */
	const writeSize = (size, settings, texts) => {
		const list = size.querySelector('.cb-page-layout-blocks');
		settings.blocks.forEach((entry) => {
			const row = list.querySelector(`.cb-page-layout-block[data-block="${entry.block}"]`);
			if (!row) {
				return;
			}
			list.appendChild(row);
			const visible = row.querySelector('.cb-page-layout-visible');
			if (!visible.disabled) {
				visible.checked = entry.visible;
			}
			const place = row.querySelector('.cb-page-layout-place');
			if (place && entry.place) {
				place.value = entry.place;
			}
		});
		const range = size.querySelector('.cb-page-layout-left');
		if (range && settings.left) {
			range.value = String(settings.left);
			showWidths(size, texts, settings.left);
		}
	};

	/**
	 * Draws the little picture of one screen size: the full-width blocks on top, then one or two
	 * columns in their widths - the same rules the storefront follows (ConfigboxPageLayout).
	 * @param {HTMLElement} size
	 * @param {Object} texts
	 */
	const drawPreview = (size, texts) => {

		const preview = size.querySelector('.cb-page-layout-preview');
		const settings = readSize(size);
		const visible = settings.blocks.filter((entry) => entry.visible);

		const tile = (block) => {
			const node = document.createElement('span');
			node.className = `cb-page-layout-tile cb-page-layout-tile-${block}`;
			node.textContent = texts.short[block] || block;
			return node;
		};

		const column = (blocks, className) => {
			const node = document.createElement('span');
			node.className = `cb-page-layout-preview-column ${className}`;
			blocks.forEach((entry) => node.appendChild(tile(entry.block)));
			return node;
		};

		preview.textContent = '';

		if (size.dataset.breakpoint === 'phone') {
			preview.appendChild(column(visible, 'cb-page-layout-preview-single'));
			return;
		}

		const byPlace = {};
		PLACES.forEach((place) => {
			byPlace[place] = visible.filter((entry) => entry.place === place);
		});

		const split = byPlace.left.length > 0 && byPlace.right.length > 0;

		if (!split) {
			preview.appendChild(column(byPlace.top.concat(byPlace.left, byPlace.right), 'cb-page-layout-preview-single'));
			return;
		}

		if (byPlace.top.length) {
			preview.appendChild(column(byPlace.top, 'cb-page-layout-preview-top'));
		}

		const row = document.createElement('span');
		row.className = 'cb-page-layout-preview-row';
		row.style.setProperty('--cb-page-layout-left', String(settings.left));
		row.appendChild(column(byPlace.left, 'cb-page-layout-preview-left'));
		row.appendChild(column(byPlace.right, 'cb-page-layout-preview-right'));
		preview.appendChild(row);

	};

	/**
	 * Up and down buttons at the ends of the list can't move further: disabled.
	 * @param {HTMLElement} size
	 */
	const updateMoveButtons = (size) => {
		const rows = Array.from(size.querySelectorAll('.cb-page-layout-block'));
		rows.forEach((row, index) => {
			row.querySelector('.cb-page-layout-up').disabled = (index === 0);
			row.querySelector('.cb-page-layout-down').disabled = (index === rows.length - 1);
		});
	};

	/**
	 * The tablet's hint: an empty space can show where its columns hold other blocks than the desktop's and
	 * one of them holds two - the rule of ConfigboxPageLayout::canLeaveTabletGap().
	 * @param {HTMLElement} root
	 */
	const updateGapHint = (root) => {

		const [desktop, tablet] = ['desktop', 'tablet'].map((breakpoint) => readSize(root.querySelector(`.cb-page-layout-size[data-breakpoint="${breakpoint}"]`)).blocks);
		const shown = tablet.filter((entry) => entry.visible);
		const namesAt = (blocks, place) => blocks.filter((entry) => entry.place === place).map((entry) => entry.block);
		const asOnDesktop = desktop.filter((entry) => shown.some((other) => other.block === entry.block));

		const sameColumns = PLACES.every((place) => namesAt(asOnDesktop, place).join() === namesAt(shown, place).join());
		const left = namesAt(shown, 'left').length;
		const right = namesAt(shown, 'right').length;

		root.querySelector('.cb-page-layout-gap').classList.toggle('is-shown', !sameColumns && left > 0 && right > 0 && left + right > 2);

	};

	/**
	 * Writes the hidden input from the preset and the controls, and redraws the pictures.
	 * @param {HTMLElement} root
	 */
	const sync = (root) => {

		const texts = getTexts(root);
		const preset = root.querySelector('.cb-page-layout-preset').value;
		const input = root.querySelector('.cb-page-layout-value');

		if (preset === 'default') {
			input.value = '';
		}
		else if (preset !== 'custom') {
			input.value = JSON.stringify({preset});
		}
		else {
			const layout = {preset: 'custom'};
			root.querySelectorAll('.cb-page-layout-size').forEach((size) => {
				layout[size.dataset.breakpoint] = readSize(size);
			});
			input.value = JSON.stringify(layout);
		}

		root.querySelectorAll('.cb-page-layout-size').forEach((size) => {
			drawPreview(size, texts);
			updateMoveButtons(size);
		});
		updateGapHint(root);

		input.dispatchEvent(new Event('change', {bubbles: true}));

	};

	/**
	 * A control was changed by hand: the arrangement is now Custom.
	 * @param {HTMLElement} root
	 */
	const becameCustom = (root) => {
		root.querySelector('.cb-page-layout-preset').value = 'custom';
		sync(root);
	};

	const onPresetChange = (event) => {
		const root = event.target.closest('.cb-page-layout');
		const preset = getPresets(root)[event.target.value];
		const texts = getTexts(root);
		if (preset) {
			BREAKPOINTS.forEach((breakpoint) => {
				const size = root.querySelector(`.cb-page-layout-size[data-breakpoint="${breakpoint}"]`);
				if (size && preset[breakpoint]) {
					writeSize(size, preset[breakpoint], texts);
				}
			});
		}
		sync(root);
	};

	const onControlChange = (event) => {
		const root = event.target.closest('.cb-page-layout');
		if (event.target.classList.contains('cb-page-layout-left')) {
			showWidths(event.target.closest('.cb-page-layout-size'), getTexts(root), parseInt(event.target.value, 10));
		}
		becameCustom(root);
	};

	const onMove = (event) => {
		const button = event.target.closest('.cb-page-layout-up, .cb-page-layout-down');
		const row = button.closest('.cb-page-layout-block');
		const root = row.closest('.cb-page-layout');
		if (button.classList.contains('cb-page-layout-up') && row.previousElementSibling) {
			row.parentNode.insertBefore(row, row.previousElementSibling);
		}
		else if (button.classList.contains('cb-page-layout-down') && row.nextElementSibling) {
			row.parentNode.insertBefore(row.nextElementSibling, row);
		}
		becameCustom(root);
		// Keep the focus on a button that still can move, or the visitor's keyboard place is lost
		if (button.disabled) {
			const other = row.querySelector(button.classList.contains('cb-page-layout-up') ? '.cb-page-layout-down' : '.cb-page-layout-up');
			other.focus();
		}
		else {
			button.focus();
		}
	};

	return {

		/**
		 * Each time a view comes in: draw the pictures of the fields it brought (not in the template).
		 */
		initEach: function() {
			document.querySelectorAll('.cb-page-layout:not(.is-drawn)').forEach((root) => {
				const texts = getTexts(root);
				root.querySelectorAll('.cb-page-layout-size').forEach((size) => {
					drawPreview(size, texts);
					updateMoveButtons(size);
				});
				root.classList.add('is-drawn');
			});
		},

		initOnce: function() {

			if (bound) {
				return;
			}
			bound = true;

			document.addEventListener('change', (event) => {
				if (!(event.target instanceof Element) || !event.target.closest('.cb-page-layout')) {
					return;
				}
				if (event.target.classList.contains('cb-page-layout-preset')) {
					onPresetChange(event);
				}
				else if (event.target.matches('.cb-page-layout-visible, .cb-page-layout-place')) {
					onControlChange(event);
				}
			});

			// The slider: the number and the picture follow while it is dragged
			document.addEventListener('input', (event) => {
				if (event.target instanceof Element && event.target.matches('.cb-page-layout .cb-page-layout-left')) {
					onControlChange(event);
				}
			});

			document.addEventListener('click', (event) => {
				if (event.target instanceof Element && event.target.closest('.cb-page-layout .cb-page-layout-up, .cb-page-layout .cb-page-layout-down')) {
					onMove(event);
				}
			});

		},

	};

});
