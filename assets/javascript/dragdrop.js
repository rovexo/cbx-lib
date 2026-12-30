/**
 * Dragging a thing onto a place: a copy of the thing follows the pointer, places light up under it, and
 * a drop tells the place. What missed every place glides back. The rule editor and the formula editor
 * build their chips with it.
 *
 *     cbrequire(['configbox/dragdrop'], function(dragdrop) {
 *
 *         dragdrop.makeDraggable(chips, {
 *             opacity: 0.8,
 *             start: function(event, ui) {},      // `this` is the chip; make the places here
 *             stop: function(event, ui) {}        // after the drop, or after the glide back
 *         });
 *
 *         dragdrop.makeDropZone(places, {
 *             hoverClass: 'drag-over',
 *             drop: function(event, ui) {}        // `this` is the place
 *         });
 *
 *     });
 *
 * `ui.helper` is the copy that follows the pointer and `ui.draggable` the thing itself, both as jQuery
 * objects - the shape jQuery UI gave, so code written for it reads the same.
 *
 * Events, bubbling: 'cbx:drag-start' and 'cbx:drag-stop' on the thing (detail.helper, and
 * detail.dropped on stop), 'cbx:drop' on the place (detail.draggable, detail.helper).
 *
 * Classes: 'cb-draggable' on a thing that can be dragged, 'cb-dragging' on the copy, 'cb-drop-zone' on a
 * place, 'cb-dragging-active' on <html> meanwhile. 'ui-draggable-handle' and 'ui-draggable-dragging'
 * are set beside them: selectors written for jQuery UI keep matching. Styles: assets/css/admin.css.
 *
 * @module configbox/dragdrop
 */
import cbj from 'cbj';

/** How far the pointer has to move before a press becomes a drag (px) */
const DRAG_THRESHOLD = 3;

/** A press on one of these starts no drag: they are used by clicking and typing */
const NO_DRAG = 'input, textarea, button, select, option, [contenteditable="true"]';

const draggables = new WeakMap();
const zones = new WeakMap();

/** The drag that is going on (or the press that may become one), null when none */
let drag = null;

const module = {

	/**
	 * @param {Element|jQuery|NodeList|Element[]} elements
	 * @param {{opacity?: number, revertDuration?: number, start?: function(Event, Object): void, stop?: function(Event, Object): void}} [options]
	 */
	makeDraggable: function(elements, options = {}) {

		privateMethods.toArray(elements).forEach((element) => {

			if (draggables.has(element)) {
				Object.assign(draggables.get(element), options);
				return;
			}

			draggables.set(element, Object.assign({opacity: 1, revertDuration: 100}, options));
			element.classList.add('cb-draggable', 'ui-draggable-handle');
			element.addEventListener('pointerdown', privateMethods.onPointerDown);

		});

	},

	/**
	 * @param {Element|jQuery|NodeList|Element[]} elements
	 * @param {{hoverClass?: string, drop?: function(Event, Object): void}} [options]
	 */
	makeDropZone: function(elements, options = {}) {

		privateMethods.toArray(elements).forEach((element) => {
			zones.set(element, Object.assign({hoverClass: ''}, options));
			element.classList.add('cb-drop-zone');
		});

	},

	/**
	 * @returns {boolean} Whether something is being dragged right now
	 */
	isDragging: function() {
		return drag !== null && drag.started;
	}

};

const privateMethods = {

	toArray: function(elements) {
		if (!elements) {
			return [];
		}
		if (elements.jquery) {
			return elements.toArray();
		}
		return (elements instanceof Element) ? [elements] : Array.from(elements);
	},

	onPointerDown: function(event) {

		// The innermost thing under the pointer is asked first and takes the press (a chip in a bracket)
		if (drag || (event.pointerType === 'mouse' && event.button !== 0) || event.target.closest(NO_DRAG)) {
			return;
		}

		const element = event.currentTarget;

		if (!draggables.has(element)) {
			return;
		}

		drag = {
			element: element,
			options: draggables.get(element),
			pointerId: event.pointerId,
			startX: event.clientX,
			startY: event.clientY,
			started: false,
			helper: null,
			ui: null,
			zone: null,
			origin: null,
			grabX: 0,
			grabY: 0
		};

		document.addEventListener('pointermove', privateMethods.onPointerMove);
		document.addEventListener('pointerup', privateMethods.onPointerUp);
		document.addEventListener('pointercancel', privateMethods.onCancel);
		document.addEventListener('keydown', privateMethods.onKeyDown, true);
		document.addEventListener('dragstart', privateMethods.onNativeDrag, true);

	},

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
			if (Math.abs(event.clientX - drag.startX) < DRAG_THRESHOLD && Math.abs(event.clientY - drag.startY) < DRAG_THRESHOLD) {
				return;
			}
			privateMethods.start(event);
		}

		event.preventDefault();
		privateMethods.follow(event);

	},

	start: function(event) {

		const element = drag.element;
		const rect = element.getBoundingClientRect();

		// Where it was grabbed, and where it glides back to: taken before start() may hide it
		drag.origin = {left: rect.left, top: rect.top};
		drag.grabX = drag.startX - rect.left;
		drag.grabY = drag.startY - rect.top;

		const helper = cbj(element).clone().removeAttr('id');

		// What was picked in a dropdown is not in the markup a copy is made of
		const selects = cbj(element).find('select');
		helper.find('select').each(function(index) {
			cbj(this).val(selects.eq(index).val());
		});

		helper.addClass('cb-dragging ui-draggable-dragging').removeClass('cb-draggable ui-draggable-handle');
		helper.css({
			position: 'fixed',
			left: rect.left + 'px',
			top: rect.top + 'px',
			margin: 0,
			opacity: drag.options.opacity
		});

		// In the thing's own parent, at its end: styles that go by where a chip is keep applying to
		// the copy (and it is where jQuery UI put it, which the editors' selectors count on)
		helper.appendTo(element.parentNode);

		drag.helper = helper;
		drag.ui = {helper: helper, draggable: cbj(element)};
		drag.started = true;

		document.documentElement.classList.add('cb-dragging-active');
		window.getSelection()?.removeAllRanges();

		if (drag.options.start) {
			drag.options.start.call(element, event, drag.ui);
		}

		element.dispatchEvent(new CustomEvent('cbx:drag-start', {bubbles: true, detail: {helper: helper[0]}}));

	},

	follow: function(event) {

		drag.helper.css({
			left: (event.clientX - drag.grabX) + 'px',
			top: (event.clientY - drag.grabY) + 'px'
		});

		const zone = privateMethods.getZoneAt(event.clientX, event.clientY);

		if (zone !== drag.zone) {
			privateMethods.setHover(drag.zone, false);
			privateMethods.setHover(zone, true);
			drag.zone = zone;
		}

	},

	/**
	 * @returns {Element|null} The place under a point of the window: the innermost one
	 */
	getZoneAt: function(x, y) {

		// The copy under the pointer lets the pointer through (pointer-events: none)
		let node = document.elementFromPoint(x, y);

		while (node) {
			if (zones.has(node)) {
				return node;
			}
			node = node.parentElement;
		}

		return null;

	},

	setHover: function(zone, on) {
		const hoverClass = zone ? zones.get(zone)?.hoverClass : '';
		if (hoverClass) {
			zone.classList.toggle(hoverClass, on);
		}
	},

	onPointerUp: function(event) {

		if (!drag || event.pointerId !== drag.pointerId) {
			return;
		}

		if (drag.started) {
			// Where the pointer is now, not where it last moved
			privateMethods.follow(event);
		}

		privateMethods.finish(event, true);

	},

	onCancel: function(event) {
		if (drag && event.pointerId === drag.pointerId) {
			privateMethods.finish(event, false);
		}
	},

	onKeyDown: function(event) {
		if (drag && drag.started && event.key === 'Escape') {
			event.preventDefault();
			event.stopPropagation();
			privateMethods.finish(event, false);
		}
	},

	/**
	 * @param {Event} event
	 * @param {boolean} allowDrop False when the drag was given up
	 */
	finish: function(event, allowDrop) {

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

		document.documentElement.classList.remove('cb-dragging-active');
		privateMethods.setHover(ended.zone, false);

		// The click that ends a drag is none
		const swallow = function(clickEvent) {
			clickEvent.stopPropagation();
			clickEvent.preventDefault();
		};
		document.addEventListener('click', swallow, {capture: true, once: true});
		window.setTimeout(function() {
			document.removeEventListener('click', swallow, {capture: true});
		}, 0);

		const zone = (allowDrop && ended.zone && ended.zone.isConnected) ? ended.zone : null;

		const stop = function(dropped) {
			ended.helper.remove();
			if (ended.options.stop) {
				ended.options.stop.call(ended.element, event, ended.ui);
			}
			ended.element.dispatchEvent(new CustomEvent('cbx:drag-stop', {bubbles: true, detail: {helper: ended.helper[0], dropped: dropped}}));
		};

		if (zone) {

			const zoneOptions = zones.get(zone);

			if (zoneOptions.drop) {
				zoneOptions.drop.call(zone, event, ended.ui);
			}

			zone.dispatchEvent(new CustomEvent('cbx:drop', {bubbles: true, detail: {draggable: ended.element, helper: ended.helper[0]}}));
			stop(true);
			return;

		}

		// Missed: glide back to where it came from, then it is over
		const duration = ended.options.revertDuration;

		if (!duration) {
			stop(false);
			return;
		}

		ended.helper.css({
			transition: 'left ' + duration + 'ms ease-out, top ' + duration + 'ms ease-out',
			left: ended.origin.left + 'px',
			top: ended.origin.top + 'px'
		});

		window.setTimeout(function() {
			stop(false);
		}, duration);

	}

};

export default module;
