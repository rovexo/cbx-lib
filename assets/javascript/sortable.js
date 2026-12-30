/**
 * Reordering by dragging: list items, table rows, anything that sits one below the other in one parent -
 * and the columns of a table.
 *
 * What is dragged stays where it is in the page and is shifted with the pointer; when its leading edge
 * passes the middle of a neighbour the two change places. Nothing is cloned and nothing leaves its
 * parent, so a table row keeps its column widths and a form field keeps its value.
 *
 *     cbrequire(['configbox/sortable'], function(sortable) {
 *
 *         sortable.make(list, {
 *             items: 'li:not(.cb-tree-add)',      // which children can be moved (and are neighbours)
 *             handle: '.cb-sort-handle',          // where to grab; the whole item when left out
 *             onStart: function(item) {},         // return false to refuse the drag
 *             onUpdate: function(item) {}         // the order changed
 *         });
 *
 *         sortable.makeColumns(table, {
 *             columns: 'th.cb-matrix-column',     // the cells of the first row whose columns can be moved
 *             handle: '.cb-matrix-column-sort',
 *             onUpdate: function(headerCell) {}
 *         });
 *
 *     });
 *
 * Both give an object with disable(), enable(), toArray() (the ids of the items in order) and destroy().
 * Calling them again for the same element gives the same object with the new options.
 *
 * Events, on the element, bubbling: 'cbx:sort-start' (can be cancelled), 'cbx:sort-update',
 * 'cbx:sort-end'. Each has detail.item (for columns: the cell of the first row).
 *
 * Classes: 'cb-sortable' on the element, 'cb-sortable-handle' on what is grabbed, 'cb-sorting' on what
 * is dragged (for a column: each of its cells), 'cb-sorting-active' on <html> meanwhile.
 * Styles: assets/css/admin.css.
 *
 * @module configbox/sortable
 */
/** How far the pointer has to move before a press becomes a drag (px) */
const DRAG_THRESHOLD = 5;

/** How close to the window's edge the page starts to scroll (px), and by how much per frame */
const SCROLL_EDGE = 48;
const SCROLL_STEP = 14;

/** The two directions: which edges of a rectangle lead and which shift moves along them */
const AXES = {
	y: {start: 'top', end: 'bottom', size: 'height', translate: 'translateY'},
	x: {start: 'left', end: 'right', size: 'width', translate: 'translateX'}
};

const instances = new WeakMap();

/** The drag that is going on, null when none: one pointer drags one item */
let drag = null;

const module = {

	/**
	 * Makes the children of an element sortable by dragging, one below the other.
	 *
	 * @param {Element|jQuery} element The parent of the items
	 * @param {{items?: string, handle?: string, onStart?: function(Element): (boolean|void), onUpdate?: function(Element): void}} [options]
	 * @returns {{disable: function(): void, enable: function(): void, toArray: function(): string[], destroy: function(): void}|null}
	 */
	make: function(element, options = {}) {

		return privateMethods.register(element, Object.assign({items: '', handle: ''}, options), function(instance) {

			const container = instance.container;

			instance.axis = AXES.y;

			instance.getItems = function() {
				const children = Array.from(container.children);
				return instance.options.items ? children.filter((child) => child.matches(instance.options.items)) : children;
			};

			instance.isItem = function(node) {
				return node.parentElement === container && (!instance.options.items || node.matches(instance.options.items));
			};

			// What moves on screen with an item: the item
			instance.getParts = function(item) {
				return [item];
			};

			instance.place = function(item, reference, after) {
				container.insertBefore(item, after ? reference.nextSibling : reference);
			};

		});

	},

	/**
	 * Makes the columns of a table sortable by dragging the cells of its first row sideways.
	 *
	 * @param {Element|jQuery} element The table
	 * @param {{columns?: string, handle?: string, onStart?: function(Element): (boolean|void), onUpdate?: function(Element): void}} [options]
	 * @returns {{disable: function(): void, enable: function(): void, toArray: function(): string[], destroy: function(): void}|null}
	 */
	makeColumns: function(element, options = {}) {

		return privateMethods.register(element, Object.assign({columns: 'th', handle: ''}, options), function(instance) {

			const table = instance.container;

			instance.axis = AXES.x;

			instance.getItems = function() {
				const firstRow = table.rows[0];
				return firstRow ? Array.from(firstRow.cells).filter((cell) => cell.matches(instance.options.columns)) : [];
			};

			instance.isItem = function(node) {
				return node.parentElement === table.rows[0] && node.matches(instance.options.columns);
			};

			// What moves on screen with a cell of the first row: the cell of its column in every row
			instance.getParts = function(item) {
				const index = item.cellIndex;
				return Array.from(table.rows).map((row) => row.cells[index]).filter((cell) => cell);
			};

			instance.place = function(item, reference, after) {
				const from = item.cellIndex;
				const to = reference.cellIndex;
				Array.from(table.rows).forEach((row) => {
					const cell = row.cells[from];
					const target = row.cells[to];
					if (cell && target) {
						row.insertBefore(cell, after ? target.nextSibling : target);
					}
				});
			};

		});

	},

	/**
	 * @param {Element|jQuery} element
	 * @returns {Object|null} What make() or makeColumns() gave for the element, null when it is not sortable
	 */
	get: function(element) {
		const container = (element && element.jquery) ? element[0] : element;
		return instances.get(container)?.api ?? null;
	}

};

const privateMethods = {

	/**
	 * @param {Element|jQuery} element
	 * @param {Object} options
	 * @param {function(Object): void} equip Gives the instance its way of finding, shifting and placing items
	 * @returns {Object|null} The instance's public side
	 */
	register: function(element, options, equip) {

		const container = (element && element.jquery) ? element[0] : element;

		if (!container) {
			return null;
		}

		let instance = instances.get(container);

		if (instance) {
			Object.assign(instance.options, options);
			privateMethods.markHandles(instance);
			return instance.api;
		}

		instance = {
			container: container,
			options: options,
			enabled: true,
			onPointerDown: function(event) {
				privateMethods.onPointerDown(instance, event);
			}
		};

		equip(instance);

		instance.api = {
			disable: function() {
				instance.enabled = false;
				container.classList.add('cb-sortable-disabled');
			},
			enable: function() {
				instance.enabled = true;
				container.classList.remove('cb-sortable-disabled');
			},
			toArray: function() {
				return instance.getItems().map((item) => item.id);
			},
			destroy: function() {
				container.removeEventListener('pointerdown', instance.onPointerDown);
				container.classList.remove('cb-sortable', 'cb-sortable-disabled');
				instances.delete(container);
			}
		};

		container.classList.add('cb-sortable');
		container.addEventListener('pointerdown', instance.onPointerDown);
		privateMethods.markHandles(instance);
		instances.set(container, instance);

		return instance.api;

	},

	/**
	 * The handles of items that are there now get their class (cursor, no scrolling by touch). Items
	 * that come later get it on their first press.
	 */
	markHandles: function(instance) {
		// Without a handle the items stay as they are: the class would stop a touch from scrolling
		// the page over a long list
		if (!instance.options.handle) {
			return;
		}
		instance.getItems().forEach((item) => {
			privateMethods.getGrips(instance, item).forEach((grip) => grip.classList.add('cb-sortable-handle'));
		});
	},

	getGrips: function(instance, item) {
		// Not the handles of a sortable inside the item (a tree)
		return Array.from(item.querySelectorAll(instance.options.handle)).filter((grip) => privateMethods.getItemOf(instance, grip) === item);
	},

	/**
	 * @returns {Element|null} The item of this instance that holds the element, null when it is in none
	 */
	getItemOf: function(instance, element) {
		let node = element;
		while (node && node !== instance.container) {
			if (instance.isItem(node)) {
				return node;
			}
			node = node.parentElement;
		}
		return null;
	},

	onPointerDown: function(instance, event) {

		if (drag || !instance.enabled || (event.pointerType === 'mouse' && event.button !== 0)) {
			return;
		}

		const target = event.target;
		const item = privateMethods.getItemOf(instance, target);

		if (!item) {
			return;
		}

		// A sortable inside this one handles its own items: the innermost wins (a tree of lists)
		const innermost = target.closest('.cb-sortable');
		if (innermost !== instance.container && instance.container.contains(innermost) && instances.get(innermost)?.enabled
			&& privateMethods.getItemOf(instances.get(innermost), target)) {
			return;
		}

		if (instance.options.handle) {
			const grip = target.closest(instance.options.handle);
			if (!grip || privateMethods.getItemOf(instance, grip) !== item) {
				return;
			}
			grip.classList.add('cb-sortable-handle');
		}
		else if (target.closest('input, select, option, textarea, button, [contenteditable="true"]')) {
			// Without a handle the whole item is one: form fields keep working. A link can be
			// dragged by (a tree of links is sorted that way); the click after a drag is swallowed.
			return;
		}

		drag = {
			instance: instance,
			item: item,
			pointerId: event.pointerId,
			startX: event.clientX,
			startY: event.clientY,
			lastX: event.clientX,
			lastY: event.clientY,
			grabOffset: 0,
			shift: 0,
			started: false,
			parts: [],
			nextAtStart: null,
			previousAtStart: null,
			scrollFrame: 0
		};

		document.addEventListener('pointermove', privateMethods.onPointerMove);
		document.addEventListener('pointerup', privateMethods.onPointerUp);
		document.addEventListener('pointercancel', privateMethods.onCancel);
		document.addEventListener('keydown', privateMethods.onKeyDown, true);
		document.addEventListener('dragstart', privateMethods.onNativeDrag, true);

	},

	/**
	 * A link or a picture in the item would start the browser's own drag, which ends ours
	 */
	onNativeDrag: function(event) {
		if (drag) {
			event.preventDefault();
		}
	},

	onPointerMove: function(event) {

		if (!drag || event.pointerId !== drag.pointerId) {
			return;
		}

		if (!drag.started) {

			if (Math.abs(event.clientY - drag.startY) < DRAG_THRESHOLD && Math.abs(event.clientX - drag.startX) < DRAG_THRESHOLD) {
				return;
			}

			if (!privateMethods.start()) {
				privateMethods.finish(false);
				return;
			}

		}

		event.preventDefault();
		drag.lastX = event.clientX;
		drag.lastY = event.clientY;
		privateMethods.follow();

	},

	/**
	 * @returns {boolean} False when the drag was refused
	 */
	start: function() {

		const instance = drag.instance;
		const item = drag.item;

		if (instance.options.onStart && instance.options.onStart(item) === false) {
			return false;
		}

		const startEvent = new CustomEvent('cbx:sort-start', {bubbles: true, cancelable: true, detail: {item: item}});
		if (!instance.container.dispatchEvent(startEvent)) {
			return false;
		}

		const axis = instance.axis;
		const items = instance.getItems();
		const index = items.indexOf(item);

		drag.started = true;
		drag.nextAtStart = items[index + 1] ?? null;
		drag.previousAtStart = items[index - 1] ?? null;
		drag.grabOffset = ((axis === AXES.x) ? drag.startX : drag.startY) - item.getBoundingClientRect()[axis.start];
		drag.parts = instance.getParts(item);

		drag.parts.forEach((part) => part.classList.add('cb-sorting'));
		document.documentElement.classList.add('cb-sorting-active');

		// A selection that the press began would be dragged along
		window.getSelection()?.removeAllRanges();

		privateMethods.scroll();

		return true;

	},

	/**
	 * Puts the item under the pointer and swaps it with the neighbours whose middle it passed
	 */
	follow: function() {

		const instance = drag.instance;
		const item = drag.item;
		const axis = instance.axis;
		const pointer = (axis === AXES.x) ? drag.lastX : drag.lastY;
		const items = instance.getItems();
		const first = items[0];
		const last = items[items.length - 1];

		// Where the item should show: under the pointer, but not past the first and the last item.
		// (The item's own rectangle includes its shift; the others are where the page has them.)
		let rect = item.getBoundingClientRect();
		const position = Math.min(
			Math.max(pointer - drag.grabOffset, first.getBoundingClientRect()[axis.start] - ((first === item) ? drag.shift : 0)),
			last.getBoundingClientRect()[axis.end] - ((last === item) ? drag.shift : 0) - rect[axis.size]
		);

		privateMethods.shiftTo(position);

		for (let guard = items.length; guard > 0; guard--) {

			// The edge that leads decides: the near one going back, the far one going on. (The
			// item's middle would never pass the first item's middle, where it is held back.)
			rect = item.getBoundingClientRect();
			const neighbours = instance.getItems();
			const index = neighbours.indexOf(item);
			const previous = neighbours[index - 1];
			const next = neighbours[index + 1];

			if (previous && rect[axis.start] < privateMethods.getMiddle(previous, axis)) {
				instance.place(item, previous, false);
			}
			else if (next && rect[axis.end] > privateMethods.getMiddle(next, axis)) {
				instance.place(item, next, true);
			}
			else {
				break;
			}

			// Its place in the page changed, where it shows must not
			privateMethods.shiftTo(position);

		}

	},

	getMiddle: function(element, axis) {
		const rect = element.getBoundingClientRect();
		return rect[axis.start] + rect[axis.size] / 2;
	},

	/**
	 * @param {number} position Where the item's leading edge should show, in the window
	 */
	shiftTo: function(position) {
		const axis = drag.instance.axis;
		const unshifted = drag.item.getBoundingClientRect()[axis.start] - drag.shift;
		drag.shift = Math.round(position - unshifted);
		const transform = axis.translate + '(' + drag.shift + 'px)';
		drag.parts.forEach((part) => {
			part.style.transform = transform;
		});
	},

	/**
	 * Scrolls the page while the pointer is held near the window's upper or lower edge
	 */
	scroll: function() {

		if (!drag || !drag.started) {
			return;
		}

		let step = 0;

		if (drag.lastY < SCROLL_EDGE) {
			step = -SCROLL_STEP;
		}
		else if (drag.lastY > window.innerHeight - SCROLL_EDGE) {
			step = SCROLL_STEP;
		}

		if (step !== 0) {
			const before = window.scrollY;
			window.scrollBy(0, step);
			if (window.scrollY !== before) {
				privateMethods.follow();
			}
		}

		drag.scrollFrame = window.requestAnimationFrame(privateMethods.scroll);

	},

	onPointerUp: function(event) {
		if (drag && event.pointerId === drag.pointerId) {
			privateMethods.finish(true);
		}
	},

	onCancel: function(event) {
		if (drag && event.pointerId === drag.pointerId) {
			privateMethods.finish(false);
		}
	},

	onKeyDown: function(event) {
		if (drag && drag.started && event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			privateMethods.finish(false);
		}
	},

	/**
	 * @param {boolean} keep False puts the item back where it was
	 */
	finish: function(keep) {

		const ended = drag;
		drag = null;

		document.removeEventListener('pointermove', privateMethods.onPointerMove);
		document.removeEventListener('pointerup', privateMethods.onPointerUp);
		document.removeEventListener('pointercancel', privateMethods.onCancel);
		document.removeEventListener('keydown', privateMethods.onKeyDown, true);
		document.removeEventListener('dragstart', privateMethods.onNativeDrag, true);

		if (!ended.started) {
			return;
		}

		window.cancelAnimationFrame(ended.scrollFrame);

		const instance = ended.instance;
		const item = ended.item;

		ended.parts.forEach((part) => {
			part.style.transform = '';
			part.classList.remove('cb-sorting');
		});
		document.documentElement.classList.remove('cb-sorting-active');

		// The click that ends a drag is none (a link or a toggle in the handle's item)
		const swallow = function(event) {
			event.stopPropagation();
			event.preventDefault();
		};
		document.addEventListener('click', swallow, {capture: true, once: true});
		window.setTimeout(function() {
			document.removeEventListener('click', swallow, {capture: true});
		}, 0);

		const getNext = function() {
			const items = instance.getItems();
			return items[items.indexOf(item) + 1] ?? null;
		};

		if (!keep && getNext() !== ended.nextAtStart) {
			if (ended.nextAtStart) {
				instance.place(item, ended.nextAtStart, false);
			}
			else if (ended.previousAtStart) {
				instance.place(item, ended.previousAtStart, true);
			}
		}

		const moved = getNext() !== ended.nextAtStart;

		if (moved) {
			if (instance.options.onUpdate) {
				instance.options.onUpdate(item);
			}
			instance.container.dispatchEvent(new CustomEvent('cbx:sort-update', {bubbles: true, detail: {item: item}}));
		}

		instance.container.dispatchEvent(new CustomEvent('cbx:sort-end', {bubbles: true, detail: {item: item, moved: moved}}));

	}

};

export default module;
