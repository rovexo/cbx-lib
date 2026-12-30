/**
 * A colour picker: a field of saturation and brightness to point into, and a bar of hues under it.
 * Mouse, finger, pen and keyboard. The colour question uses it; it is there for a store's modules too.
 *
 *     cbrequire(['configbox/colorpicker'], function(colorpicker) {
 *
 *         const picker = colorpicker.make(document.querySelector('.my-place'), {
 *             color: '#0e5a5e',                    // the colour to start from
 *             labelArea: 'Saturation and brightness',  // what a screen reader says for the field ...
 *             labelHue: 'Hue',                     // ... and for the bar
 *             onMove: function(hex) {},            // while the visitor drags or holds a key
 *             onChange: function(hex) {}           // on release
 *         });
 *
 *         picker.setColor('#ff8800');              // no event: the caller knows
 *         picker.getColor();                       // '#ff8800'
 *         colorpicker.get(element);                // the picker of an element that has one
 *
 *     });
 *
 * Events, on the element, bubbling: 'cbx:color-move' and 'cbx:color-change', both with detail.color
 * (#rrggbb, lower case).
 *
 * Keys, in the field: the arrows change saturation (left, right) and brightness (up, down) by 1 %, with
 * Shift by 10 %; Home and End go to the ends of the saturation, Page Up and Page Down change the
 * brightness by 10 %. In the bar: the arrows turn the hue by 1 degree, with Shift by 10; Page Up and
 * Page Down by 30; Home and End go to its ends.
 *
 * Classes: 'cb-colorpicker' on the picker, 'cb-colorpicker-area' and 'cb-colorpicker-hue' on its two
 * parts, 'cb-colorpicker-handle' on their handles, 'cb-colorpicker-active' on the part that is dragged.
 * The picker's position is in custom properties on the picker: --cb-colorpicker-hue (degrees),
 * --cb-colorpicker-x, --cb-colorpicker-y, --cb-colorpicker-hue-x (per cent) and --cb-colorpicker-color.
 * Styles: assets/css/configurator.css.
 *
 * @module configbox/colorpicker
 */
/** A colour as the picker takes it: #RRGGBB or #RGB */
const HEX = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i;

/** @type {WeakMap<Element, Object>} */
const pickers = new WeakMap();

/**
 * @param {number} value
 * @param {number} min
 * @param {number} max
 * @returns {number}
 */
function clamp(value, min, max) {
	return Math.min(max, Math.max(min, value));
}

const module = {

	/**
	 * Draws a picker into an element. An element that has one keeps it and takes the colour.
	 * @param {Element} element
	 * @param {{color: (string|undefined), labelArea: (string|undefined), labelHue: (string|undefined), onMove: (function(string)|undefined), onChange: (function(string)|undefined)}=} options
	 * @returns {{element: Element, setColor: function(string), getColor: function(): string, destroy: function()}}
	 */
	make: function(element, options) {

		const settings = options || {};
		const existing = pickers.get(element);

		if (existing) {
			if (settings.color) {
				existing.setColor(settings.color);
			}
			return existing;
		}

		// Hue 0-360, saturation and brightness 0-1. Kept apart from the colour: black has no hue and
		// grey no saturation to read back, and the handles must not jump when the visitor passes them
		const state = {hue: 0, saturation: 0, value: 1, changedByKey: false};

		const root = document.createElement('div');
		root.className = 'cb-colorpicker';

		const area = document.createElement('div');
		area.className = 'cb-colorpicker-area';
		area.tabIndex = 0;
		area.setAttribute('role', 'slider');
		if (settings.labelArea) {
			area.setAttribute('aria-label', settings.labelArea);
		}

		const hue = document.createElement('div');
		hue.className = 'cb-colorpicker-hue';
		hue.tabIndex = 0;
		hue.setAttribute('role', 'slider');
		hue.setAttribute('aria-orientation', 'horizontal');
		hue.setAttribute('aria-valuemin', '0');
		hue.setAttribute('aria-valuemax', '360');
		if (settings.labelHue) {
			hue.setAttribute('aria-label', settings.labelHue);
		}

		[area, hue].forEach(function(part) {
			const handle = document.createElement('span');
			handle.className = 'cb-colorpicker-handle';
			part.appendChild(handle);
			root.appendChild(part);
		});

		const picker = {

			element: element,

			/**
			 * Shows a colour. Says nothing to the listeners.
			 * @param {string} hex
			 */
			setColor: function(hex) {
				const hsv = module.hexToHsv(hex);
				if (!hsv) {
					return;
				}
				// The same colour as shown: the handles stay (a grey keeps the hue it was reached with)
				if (module.hsvToHex(state.hue, state.saturation, state.value) === module.hsvToHex(hsv.hue, hsv.saturation, hsv.value)) {
					return;
				}
				if (hsv.saturation > 0 && hsv.value > 0) {
					state.hue = hsv.hue;
				}
				if (hsv.value > 0) {
					state.saturation = hsv.saturation;
				}
				state.value = hsv.value;
				draw();
			},

			/**
			 * @returns {string} #rrggbb
			 */
			getColor: function() {
				return module.hsvToHex(state.hue, state.saturation, state.value);
			},

			/**
			 * Takes the picker out of the element.
			 */
			destroy: function() {
				root.remove();
				pickers.delete(element);
			},

		};

		/**
		 * Puts the handles and the colours where the state says.
		 */
		function draw() {
			const color = picker.getColor();
			root.style.setProperty('--cb-colorpicker-hue', String(Math.round(state.hue)));
			root.style.setProperty('--cb-colorpicker-x', (state.saturation * 100).toFixed(2) + '%');
			root.style.setProperty('--cb-colorpicker-y', ((1 - state.value) * 100).toFixed(2) + '%');
			root.style.setProperty('--cb-colorpicker-hue-x', (state.hue / 3.6).toFixed(2) + '%');
			root.style.setProperty('--cb-colorpicker-color', color);
			area.setAttribute('aria-valuetext', color);
			hue.setAttribute('aria-valuenow', String(Math.round(state.hue)));
		}

		/**
		 * Tells the listeners.
		 * @param {string} kind - move or change
		 */
		function tell(kind) {
			const color = picker.getColor();
			const callback = (kind === 'move') ? settings.onMove : settings.onChange;
			if (callback) {
				callback(color);
			}
			element.dispatchEvent(new CustomEvent('cbx:color-' + kind, {bubbles: true, detail: {color: color}}));
		}

		/**
		 * Lets a part be pointed into and dragged over.
		 * @param {Element} part
		 * @param {function(number, number)} take - gets where the pointer is in the part, 0-1 from the left and from the top
		 */
		function follow(part, take) {

			part.addEventListener('pointerdown', function(event) {

				if (event.pointerType === 'mouse' && event.button !== 0) {
					return;
				}

				event.preventDefault();
				part.focus({preventScroll: true});
				part.setPointerCapture(event.pointerId);
				part.classList.add('cb-colorpicker-active');

				const point = function(pointerEvent) {
					const box = part.getBoundingClientRect();
					take(clamp((pointerEvent.clientX - box.left) / box.width, 0, 1), clamp((pointerEvent.clientY - box.top) / box.height, 0, 1));
					draw();
					tell('move');
				};

				const done = function() {
					part.removeEventListener('pointermove', point);
					part.removeEventListener('pointerup', done);
					part.removeEventListener('pointercancel', done);
					part.classList.remove('cb-colorpicker-active');
					tell('change');
				};

				part.addEventListener('pointermove', point);
				part.addEventListener('pointerup', done);
				part.addEventListener('pointercancel', done);

				point(event);

			});

			// A key that was held says 'change' once, when it is let go
			part.addEventListener('keyup', function() {
				if (state.changedByKey) {
					state.changedByKey = false;
					tell('change');
				}
			});

		}

		follow(area, function(x, y) {
			state.saturation = x;
			state.value = 1 - y;
		});

		follow(hue, function(x) {
			state.hue = x * 360;
		});

		area.addEventListener('keydown', function(event) {

			const step = event.shiftKey ? 0.1 : 0.01;
			const before = [state.saturation, state.value];

			switch (event.key) {
				case 'ArrowLeft': state.saturation = clamp(state.saturation - step, 0, 1); break;
				case 'ArrowRight': state.saturation = clamp(state.saturation + step, 0, 1); break;
				case 'ArrowUp': state.value = clamp(state.value + step, 0, 1); break;
				case 'ArrowDown': state.value = clamp(state.value - step, 0, 1); break;
				case 'PageUp': state.value = clamp(state.value + 0.1, 0, 1); break;
				case 'PageDown': state.value = clamp(state.value - 0.1, 0, 1); break;
				case 'Home': state.saturation = 0; break;
				case 'End': state.saturation = 1; break;
				default: return;
			}

			event.preventDefault();

			if (before[0] !== state.saturation || before[1] !== state.value) {
				state.changedByKey = true;
				draw();
				tell('move');
			}

		});

		hue.addEventListener('keydown', function(event) {

			const step = event.shiftKey ? 10 : 1;
			const before = state.hue;

			switch (event.key) {
				case 'ArrowLeft':
				case 'ArrowDown': state.hue = clamp(state.hue - step, 0, 360); break;
				case 'ArrowRight':
				case 'ArrowUp': state.hue = clamp(state.hue + step, 0, 360); break;
				case 'PageDown': state.hue = clamp(state.hue - 30, 0, 360); break;
				case 'PageUp': state.hue = clamp(state.hue + 30, 0, 360); break;
				case 'Home': state.hue = 0; break;
				case 'End': state.hue = 360; break;
				default: return;
			}

			event.preventDefault();

			if (before !== state.hue) {
				state.changedByKey = true;
				draw();
				tell('move');
			}

		});

		const start = module.hexToHsv(settings.color || '');
		if (start) {
			state.hue = start.hue;
			state.saturation = start.saturation;
			state.value = start.value;
		}

		draw();
		element.appendChild(root);
		pickers.set(element, picker);

		return picker;

	},

	/**
	 * @param {Element} element
	 * @returns {?Object} The picker of an element, null when it has none
	 */
	get: function(element) {
		return pickers.get(element) || null;
	},

	/**
	 * @param {string} hex - #RRGGBB or #RGB, with or without the #
	 * @returns {?{hue: number, saturation: number, value: number}} Hue 0-360, the others 0-1; null for no colour
	 */
	hexToHsv: function(hex) {

		const match = HEX.exec(String(hex || '').trim());

		if (!match) {
			return null;
		}

		const digits = (match[1].length === 3) ? match[1].replace(/./g, '$&$&') : match[1];
		const red = parseInt(digits.slice(0, 2), 16) / 255;
		const green = parseInt(digits.slice(2, 4), 16) / 255;
		const blue = parseInt(digits.slice(4, 6), 16) / 255;

		const max = Math.max(red, green, blue);
		const spread = max - Math.min(red, green, blue);
		let hue = 0;

		if (spread > 0) {
			if (max === red) {
				hue = ((green - blue) / spread) % 6;
			}
			else if (max === green) {
				hue = (blue - red) / spread + 2;
			}
			else {
				hue = (red - green) / spread + 4;
			}
			hue = (hue * 60 + 360) % 360;
		}

		return {hue: hue, saturation: (max === 0) ? 0 : spread / max, value: max};

	},

	/**
	 * @param {number} hue - 0-360
	 * @param {number} saturation - 0-1
	 * @param {number} value - 0-1
	 * @returns {string} #rrggbb
	 */
	hsvToHex: function(hue, saturation, value) {

		const chroma = value * saturation;
		const sector = (hue % 360) / 60;
		const second = chroma * (1 - Math.abs(sector % 2 - 1));
		const base = value - chroma;

		const parts = [
			[chroma, second, 0], [second, chroma, 0], [0, chroma, second],
			[0, second, chroma], [second, 0, chroma], [chroma, 0, second],
		][Math.floor(sector) % 6];

		return '#' + parts.map(function(part) {
			return Math.round((part + base) * 255).toString(16).padStart(2, '0');
		}).join('');

	},

};

export default module;
