/* global define: false */
/**
 * jQuery UI for a store's own scripts. The component's scripts do not use it any more (sorting, dragging
 * and the calendar are configbox/sortable, configbox/dragdrop and configbox/calendar), so no page loads
 * it by itself: a script that needs a widget of it asks for 'cbj.ui' and gets the library and, the first
 * time on a page, its stylesheet.
 *
 * @module cbj.ui
 */
define(['require', 'cbj', 'cbj.ui.library'], function(require, cbj, library) {

	'use strict';

	// A page that has jQuery UI's styles already (a store's template, the classic checkout) keeps them
	if (!document.querySelector('link[rel="stylesheet"][href*="jquery-ui"]')) {

		const link = document.createElement('link');
		link.rel = 'stylesheet';
		// Beside the library, wherever its path leads (to the .min file too): jquery-ui-prefixed.css
		// holds the styles under .cb-content
		link.href = require.toUrl('cbj.ui.library.css').replace(/jquery-ui(\.min)?\.css/, 'jquery-ui-prefixed$1.css');

		// Before every other stylesheet, where it was when the pages brought it: what the component and
		// the store wrote for a widget keeps the last word
		document.head.insertBefore(link, document.head.querySelector('link[rel="stylesheet"], style'));

	}

	return library;

});
