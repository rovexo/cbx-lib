/**
 * @module configbox/disclosure
 *
 * Anything that opens and closes says so before it is clicked. The toggle is a
 * <button class="cb-disclosure" aria-expanded="false" aria-controls="ID">: general.css draws a chevron
 * at its start that turns with aria-expanded (the same chevron and place as the settings groups'), a
 * pointer, a hover fill and a focus ring; an optional .cb-disclosure-hint at its end says what is
 * inside ("Show settings" / "Hide settings", a count). The panel is the element named by
 * aria-controls, closed with the [hidden] attribute.
 *
 * A closed panel opens by itself when a form field inside it is invalid (the 'invalid' event, or
 * 'cbx:form-errors', which kenedo dispatches on a form whose save was refused).
 *
 * One document-delegated handler serves every view, so a view injected later needs no set-up of its
 * own: admin.js binds it for the back office, a storefront view lists 'configbox/disclosure::initOnce'
 * among its JS init calls.
 */
define(['cbj'], function(cbj) {

	"use strict";

	let bound = false;

	// noinspection JSUnusedGlobalSymbols
	/**
	 * @exports configbox/disclosure
	 */
	const disclosure = {

		/** Binds the click handler once per page, whoever calls first. */
		initOnce: function() {
			if (bound) {
				return;
			}
			bound = true;
			cbj(document).on('click', '.cb-disclosure', function(event) {
				// A link or a form control inside the header keeps its own click.
				if (event.target !== this && cbj(event.target).closest('a, input, select, textarea', this).length) {
					return;
				}
				disclosure.toggle(this);
			});
			// A closed panel with a form in it opens by itself when a field is invalid (the browser's check) or
			// a save was refused (kenedo's 'cbx:form-errors'), so a folded form never hides what has to be corrected.
			document.addEventListener('invalid', function(event) {
				disclosure.openAround(event.target);
			}, true);
			document.addEventListener('cbx:form-errors', function(event) {
				disclosure.openAround(event.target);
				// A form's own folded fields (KenedoView::$fieldsFoldLabel): its closed panels that hold a field
				if (event.target instanceof Element) {
					event.target.querySelectorAll('[hidden][id]').forEach(function(panel) {
						if (panel.querySelector('input:not([type="hidden"]), select, textarea')) {
							disclosure.openAround(panel.firstElementChild || panel);
						}
					});
				}
			});
		},

		/**
		 * Opens every closed disclosure panel an element sits in.
		 * @param {Element} element
		 */
		openAround: function(element) {
			let panel = (element instanceof Element) ? element.closest('[hidden]') : null;
			while (panel) {
				const button = panel.id ? document.querySelector('.cb-disclosure[aria-controls="' + CSS.escape(panel.id) + '"]') : null;
				if (!button) {
					return;
				}
				disclosure.toggle(button, true);
				panel = panel.parentElement ? panel.parentElement.closest('[hidden]') : null;
			}
		},

		/**
		 * Opens or closes a toggle's panel. Dispatches 'cbx:disclosure' (bubbling, detail.open) on the
		 * button afterwards, for views that remember or load what is inside.
		 * @param {Element} button
		 * @param {boolean=} open Leave out to flip.
		 */
		toggle: function(button, open) {
			const opening = (open === undefined) ? (button.getAttribute('aria-expanded') !== 'true') : open;
			button.setAttribute('aria-expanded', opening ? 'true' : 'false');
			const panelId = button.getAttribute('aria-controls');
			const panel = panelId ? document.getElementById(panelId) : null;
			if (panel) {
				panel.hidden = !opening;
			}
			button.dispatchEvent(new CustomEvent('cbx:disclosure', { bubbles: true, detail: { open: opening } }));
		},

	};

	return disclosure;

});
