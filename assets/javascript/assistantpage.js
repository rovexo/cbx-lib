/* global define: false, cbrequire: false */
/**
 * The pages under "AI Assistant" (views/adminassistantpage): checking again, copying, opening the panel, and showing an
 * app as soon as it is connected.
 *
 * @module configbox/assistantpage
 */
define(['cbj', 'kenedo', 'configbox/assistantapp', 'configbox/assistantapppanel'], function(cbj, kenedo, following, apps) {
	'use strict';

	const reload = function() {
		const top = window.scrollY;
		kenedo.loadSubview(window.location.href, null, () => window.scrollTo({top: top}), true);
	};

	/** Waits for an app of the page on the screen; one page at a time @type {function(CustomEvent)|null} */
	let onSteps = null;

	const stopWaiting = function() {
		if (onSteps) {
			document.removeEventListener('cbx:assistant-app-steps', onSteps);
			onSteps = null;
			following.expectApp(false);
		}
	};

	return {

		/**
		 * @param {jQuery} view
		 */
		initEach: function(view) {

			const page = view.find('.cb-assistant-page');
			const element = page.get(0);

			if (!element) {
				return;
			}

			apps.bindGuide(page, page.attr('data-label-copied'));
			apps.initListEach(view);

			page.on('click', '.cb-assistant-page-check-again', function() {
				cbj(this).prop('disabled', true).attr('aria-busy', 'true');
				reload();
			});

			page.on('click', '.cb-assistant-page-show-connect', function() {
				const connect = page.find('.cb-assistant-page-connect').get(0);
				const isStill = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
				connect?.scrollIntoView({behavior: isStill ? 'auto' : 'smooth', block: 'start'});
				connect?.focus({preventScroll: true});
			});

			page.on('click', '.cb-assistant-page-open-panel', function() {
				cbrequire(['configbox/adminassistant'], (assistant) => assistant.setOpen(true, true));
			});

			stopWaiting();

			if (!page.find('.cb-assistant-page-connect').length) {
				return;
			}

			const count = Number(page.attr('data-app-count'));

			onSteps = function(event) {
				if (!document.contains(element)) {
					stopWaiting();
				}
				else if (event.detail.apps.length > count) {
					stopWaiting();
					reload();
				}
			};

			document.addEventListener('cbx:assistant-app-steps', onSteps);
			following.expectApp(true);
		},

	};

});
