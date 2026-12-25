/* global require, cbrequire, requirejs, define, console: false */

(function (window, document, require) {

	'use strict';

	// ConfigboxViewHelper::addAmdLoader() about more details on how we deal with requireJS.

	// Prepare the app config object (see info below)
	let appConfig = {};

	// On the requireJS script tag we made a data attribute with settings from the server
	// This serves as the 'gateway' for passing server data without using a separate xhr call
	if (document.getElementById('cb-require-tag')) {
		appConfig = JSON.parse(document.getElementById('cb-require-tag').dataset.appConfig);
	}
	// In case other software already loaded requirejs, CB does not load requireJS again. In this case
	// a <script> tag gets added for the main.js file and the same JSON data. The following fetches the appConfig data.
	else {
		if(document.getElementById('cb-main-file-tag')) {
			appConfig = JSON.parse(document.getElementById('cb-main-file-tag').dataset.appConfig);
		}
	}

	// Prepare the configuration object for requireJS
	let configuration = {

		// Context will minimize interoperability problems with other software using requireJS
		context: 'CB',

		waitSeconds: 30,

		// This comes from KenedoPlatform::getUrlAssets
		baseUrl: appConfig.urlSystemAssets,

		// For cache busting
		urlArgs: (appConfig.useAssetsCacheBuster === true) ? 'version=' + appConfig.cacheVar : null,

		// We spell out all paths
		paths: {
			// Mind this is a directory
			'configbox':					'javascript',
			'configbox/custom': 			appConfig.urlCustomAssets + '/javascript',
			'kenedo':						'kenedo/kenedo',
			'configbox/properties/rule':				'javascript/properties/rule',
			'configbox/properties/groupPrice':			'javascript/properties/groupPrice',
			'configbox/properties/calculation':			'javascript/properties/calculation',
			'configbox/properties/calculationOverride':	'javascript/properties/calculationOverride',
			'configbox/properties/translatable':		'javascript/properties/translatable',
			'configbox/properties/dropdown':			'javascript/properties/dropdown',
			'configbox/properties/file':				'javascript/properties/file',
			'configbox/properties/image':				'javascript/properties/image',
			'configbox/properties/multiselect':			'javascript/properties/multiselect',
			'configbox/tomselect':			'javascript/tomselect',
			'configbox/timezone':			'javascript/timezone',
			'configbox/customerform':		'javascript/customerform',
			'configbox/currencySwitcher':	'javascript/currencySwitcher',
			'configbox/server':				'javascript/server',
			'configbox/consent':			'javascript/consent',
			'configbox/consentbridges':	'javascript/consentbridges',
			'configbox/tracking':		'javascript/tracking',
			'configbox/configurator': 		'javascript/configurator',
			'configbox/productlist': 		'javascript/productlist',
			'configbox/user': 				'javascript/user',
			'configbox/questions': 			'javascript/questions',
			'configbox/dialog': 			'javascript/dialog',
			'configbox/pageloader': 		'javascript/pageloader',
			'configbox/tilelayout': 		'javascript/tilelayout',
			'configbox/admin': 				'javascript/admin',
			'configbox/ruleEditor': 		'javascript/rule-editor',
			'configbox/calcEditor': 		'javascript/calc-editor',
			'configbox/productTree': 		'javascript/productTree',
			// Watch out with jQuery - we changed the JS file a bit. We changed the define call to make it register unnamed
			// Also, we made it not write itself in the global scope (see comments with 'rovexo')
			'cbj': 							'kenedo/external/jquery-3.7.1/jquery',
			// All the plugins got wrapped in a define requiring cbj, jqueryUI's define call was changed to require cbj
			'cbj.ui': 						'kenedo/external/jquery.ui-1.12.1/jquery-ui',
			'bootstrap': 					'kenedo/external/bootstrap-5.3.8/js/bootstrap.bundle',
			'cbj.bootstrap':				'javascript/cbj.bootstrap',
			'cbj.chosen': 					'kenedo/external/jquery.chosen-1.8.7/chosen.jquery',
			// <model-viewer>, loaded with the first 3D model (configbox/visualization)
			'modelviewer':					'kenedo/external/model-viewer-4.4.0/model-viewer-umd.min',
			'tomselect': 					'kenedo/external/tom-select-2.6.2/js/tom-select.complete',
			'cbj.dragtable':				'kenedo/external/jquery.dragtable-3.0.0/jquery.dragtable',
            'cbj.spectrum':				    'kenedo/external/jquery.spectrum-2.0.10/spectrum',
			'cbj.touchpunch':			    'kenedo/external/jquery.ui.touch-punch-0.2.3/jquery.ui.touch-punch',
			'tinyMCE':						'kenedo/external/tinymce-6.8.6/tinymce'
		},

		// As per CM's documentation, we use packages (makes editor mode JS files load properly without surprises)
		packages: [{
			name: 'codemirror',
			location: 'kenedo/external/codemirror-5.30.0',
			main: "lib/codemirror"
		}],

		// TinyMCE needs a bit of love from shim
		shim: {
			'tinyMCE': {
				exports: 'tinyMCE'
			}
		}

	};

	// With a customization function one can add shims (see ConfigboxViewHelper::getAmdLoaderJs)
	if (appConfig.customShims) {
		for (let shim in appConfig.customShims) {
			if (appConfig.customShims.hasOwnProperty(shim)) {
				configuration.shim[shim] = appConfig.customShims[shim];
			}
		}
	}

	// With a customization function one can add custom paths (see ConfigboxViewHelper::getAmdLoaderJs)
	if (appConfig.customPaths) {
		for (let path in appConfig.customPaths) {
			if (appConfig.customPaths.hasOwnProperty(path)) {
				configuration.paths[path] = appConfig.customPaths[path];
			}
		}
	}

	// Change path config to use min files if settings say so
	if (appConfig.useMinifiedJs) {
		for (let i in configuration.paths) {
			if (configuration.paths.hasOwnProperty(i)) {

				// Ignore certain paths
				if (['configbox/custom', 'configbox'].indexOf(i) !== -1) {
					continue;
				}

				// Be sure to avoid arrays
				if (typeof(configuration.paths[i]) !== 'string') {
					continue;
				}

				// Ignore paths that use .min in the first place
				if (configuration.paths[i].slice(-4) === '.min') {
					continue;
				}

				configuration.paths[i] += '.min';

			}
		}
	}

	// Init require, get our own cbrequire to stay within context
	window.cbrequire = require.config(configuration);

	// Every core module of the configbox namespace in its .min build, not only those spelled out in `paths` above: the
	// others (configbox/help, configbox/setupAssistant, configbox/dialogHost ...) went to `javascript/<name>.js` and
	// a package served their plain sources. getAmdLoaderJs() turns useMinifiedJs on only when every source under
	// assets/javascript has a fresh .min.js, so none of them 404s. configbox/custom stays plain (customization JS has
	// no .min, see the AMD guide's section 6), and so do a store's own paths outside assets/javascript and plugin
	// resources (an extension of their own).
	if (appConfig.useMinifiedJs) {
		const context = require.s?.contexts?.CB;
		const nameToUrl = context?.nameToUrl;
		if (typeof nameToUrl === 'function') {
			context.nameToUrl = function(moduleName, ext, skipExt) {
				const url = nameToUrl.call(context, moduleName, ext, skipExt);
				const core = context.config.baseUrl + 'javascript/';
				if (ext || skipExt || typeof moduleName !== 'string' || moduleName.indexOf('configbox/') !== 0 || moduleName.indexOf('configbox/custom/') === 0 || url.indexOf(core) !== 0) {
					return url;
				}
				return url.replace(/(\.min)?\.js(\?|$)/, '.min.js$2');
			};
		}
	}

	let dependencies = ['cbj', 'configbox/server'];
	if (appConfig.requireCustomJs === true) {
		dependencies.push('configbox/custom/custom');
	}

	// 'Start' the app (load the customization JS file as well)
	window.cbrequire(dependencies, function(cbj, server) {

		let doneModuleCalls = [];

		// The browser's time zone, for the times the server shows (ConfigboxTimeZoneHelper), and the "Time
		// zone" selects of the account forms, wherever a view brings one.
		window.cbrequire(['configbox/timezone'], function(timezone) {
			timezone.rememberBrowserZone();
			timezone.initSelects(document);
			document.addEventListener('cbx:view-ready', function(event) {
				if (event.detail.wrapper.querySelector('select[data-cb-timezone]')) {
					timezone.initSelects(event.detail.wrapper);
				}
			});
		});

		// The cookie consent hook (configbox/consent) listens from the start, so a banner's early cbx:consent
		// event is not missed by modules that are loaded later. Storefront only - the back office has no gates.
		if (server.config?.consentRequired === true) {
			window.cbrequire(['configbox/consent', 'configbox/consentbridges'], (consent, bridges) => bridges.init());
		}

		// What the visitor does, for the store's analytics and advertising tags (Settings > Conversion tracking)
		if (server.config?.tracking) {
			window.cbrequire(['configbox/tracking'], (tracking) => tracking.init());
		}

		// The skip link and the focus that comes back after a dialog (configbox/a11y). Storefront only: the
		// server sends the skip link's text there and nowhere else.
		if (server.config?.skipLinkText) {
			window.cbrequire(['configbox/a11y'], (a11y) => a11y.init());
		}

		// The phone fields (ConfigboxPhoneHelper::renderField()) of the page and of views that arrive later
		const initPhoneFields = function(root) {
			if (root.querySelector('[data-cb-phone]')) {
				window.cbrequire(['configbox/phonefield'], (phonefield) => phonefield.init(root));
			}
		};
		initPhoneFields(document);
		document.addEventListener('cbx:view-ready', (event) => initPhoneFields(event.detail.wrapper));

		// The form token (configbox/server armForms()): loading the module makes every request of cbj carry
		// it; the POST forms of the page get it now, those of views that arrive later when they are ready,
		// and any other one at the moment it is sent.
		window.cbrequire(['configbox/server'], function(server) {
			server.armForms(document);
			document.addEventListener('cbx:view-ready', function(event) {
				server.armForms(event.detail.wrapper);
			});
			document.addEventListener('submit', function(event) {
				server.armForm(event.target);
			}, true);
		});

		// Keeping track of existing stylesheets (since we can't trust the head data due to sheet concatenators)
		let existingStylesheets = [];

		// This tag gets added by KenedoPlatform::renderOutput
		if (cbj('#cb-stylesheets').length !== 0) {
			existingStylesheets = JSON.parse(cbj('#cb-stylesheets').text());
		}

		/**
		 * Announce that a view's init calls have run and it is ready to be interacted with.
		 *
		 * Two channels, because the two kinds of consumer cannot use the same one. The CSS class is
		 * for anything watching the DOM from outside the page - a browser test waiting for
		 * `.view-init-done` before it clicks, a stylesheet holding back a control until it works.
		 * The event is for code running IN the page: a host-platform integration or a customization
		 * that has to run after ConfigBox has bound its handlers, and would otherwise have to guess.
		 *
		 * The view element is passed to the event so a handler can tell WHICH view became ready -
		 * several are initialised in one pass, and subviews arrive long after the first render.
		 *
		 * @param {jQuery} view The view's wrapping element (.cb-content.kenedo-view.view-<name>)
		 * @fires Event:cbViewInitialized
		 */
		let markInitialised = function(view) {

			view.addClass('view-init-done');
			cbj(document).trigger('cbViewInitialized', [view]);

			// THE VIEW LIFECYCLE EVENT. One native event, one convention: 'cbx:view-ready' fires
			// on the view's wrapper (bubbling) exactly once per wrapper, at the moment its init
			// calls have RUN — initial page load and XHR injection alike. Listen on document and
			// filter by detail.view:
			//
			//   document.addEventListener('cbx:view-ready', function(event) {
			//       if (event.detail.view === 'admintemplate') { /* ... */ }
			//   });
			//
			// detail.wrapper is THIS wrapper element, so a listener works per instance even when
			// the same view appears twice on a page. Convention for future lifecycle events:
			// 'cbx:<subject>-<state>', a native CustomEvent (visible to both addEventListener and
			// cbj.on — the jQuery-triggered cbViewInitialized above is invisible to the former),
			// bubbling, with the facts in detail.
			view.get(0).dispatchEvent(new CustomEvent('cbx:view-ready', {
				bubbles: true,
				detail: {
					view: view.data('view-id') || '',
					wrapper: view.get(0)
				}
			}));

		};

		/**
		 * This function looks into all .cb-content wrappers and checks if there are JS calls to make or CSS to load
		 * @listens Event:cbViewInjected
		 */
		let onViewsInjected = function() {

			// .kenedo-embedded-view: a view's content inside another view (KenedoView::getEmbeddedViewAttributes())
			cbj('.cb-content:not(.view-init-started), .kenedo-embedded-view:not(.view-init-started)').each(function() {

				let view = cbj(this);

				// Claim the view BEFORE doing anything with it. This is the re-entry guard - it is what
				// stops the next `cbViewInjected` from walking a view already being set up - and a guard
				// that is set at the END of the iteration does not guard the iteration itself.
				//
				// It is also the honest name for what it means. It was called `view-processed`, which
				// read like a finish line and was widely used as one; it never was. The init calls below
				// run inside an asynchronous `cbrequire` callback, so at this point the view's modules
				// have not loaded and its handlers do not exist. `view-init-done` is the finish line.
				view.addClass('view-init-started');

				// Get data from view wrapper
				let styleSheets = cbj(this).data('stylesheets');
				let moduleCallsOnce = cbj(this).data('init-calls-once');
				let moduleCallsEach = cbj(this).data('init-calls-each');

				// If there are stylesheet URLs, add them (unless they're already in the head)
				if (styleSheets) {

					cbj.each(styleSheets, function(i, url) {

						if (existingStylesheets.indexOf(url) !== -1) {
							return;
						}

						if (cbj('link[href="' + url + '"]').length !== 0) {
							return;
						}

						existingStylesheets.push(url);

						// Before the store's custom.css, which keeps the last word
						server.insertStylesheet(url);

					});

				}

				// Prime moduleIds and calls (we will split the configbox/cart::initCartPage strings)
				let moduleIds, calls = [];

				// First deal, with the one-off calls
				// Make sure we're empty
				moduleIds = [];
				calls = [];

				// Loop through the module calls
				cbj.each(moduleCallsOnce, function(i, moduleCall) {

					let moduleId, call;

					// If we got a ::, then split between moduleId and call
					if (moduleCall.split('::', 2).length === 2) {
						moduleId = moduleCall.split('::', 2)[0];
						call = moduleCall.split('::', 2)[1];
					}
					// Otherwise leave call null
					else {
						moduleId = moduleCall;
						call = null;
					}

					// Push moduleIds and calls (making sure we keep array indices same)
					moduleIds.push(moduleId);
					calls.push(call);

				});

				// Now the same for recurring init calls
				cbj.each(moduleCallsEach, function(i, moduleCall) {

					let moduleId, call;

					if (moduleCall.split('::', 2).length === 2) {
						moduleId = moduleCall.split('::', 2)[0];
						call = moduleCall.split('::', 2)[1];
					}
					else {
						moduleId = moduleCall;
						call = null;
					}

					moduleIds.push(moduleId);
					calls.push(call);

				});

				// We might have no module calls at all
				if (moduleIds.length !== 0) {

					// Now require all modules at once
					cbrequire(moduleIds, function() {

						// Make a copy of the function arguments for later
						let args = arguments;

						// Loop through all calls
						cbj.each(calls, function(i, call) {

							// Put the module call string together again for next step
							let moduleCall = moduleIds[i] + '::' + calls[i];

							// If the call is part of a one-off, then check if we did it already
							if (moduleCallsOnce.indexOf(moduleCall) !== -1) {
								// If so, skip that loop
								if (doneModuleCalls.indexOf(moduleCall) !== -1) {
									return;
								}
								else {
									doneModuleCalls.push(moduleCall);
								}
							}

							// If there is a module call, do it
							if (call !== null) {

								// In case the function doesn't exist in that module, output some analysis data out
								// and throw an exception
								if (typeof(args[i][call]) !== 'function') {
									console.log('Module contents:');
									console.log(args[i]);
									console.log('All module IDs:');
									console.log(moduleIds);
									console.log('All callback args:');
									console.log(args);
									throw('module function ' + moduleIds[i] + '::' + calls[i] + ' does not exist.');
								}

								// Now call that method
								args[i][call](view);

							}

						});

						// Every init call for this view has now RUN, so its handlers are bound and the
						// view is genuinely interactive. This is the moment `view-init-started` cannot
						// speak for: it was set synchronously above, while this callback waits on an
						// asynchronous AMD load. The gap between the two is why a click on a freshly
						// rendered view gets swallowed with no error at all.
						markInitialised(view);

					});

				}
				else {
					// No init calls at all, so nothing can be pending - the view is interactive as soon
					// as it is in the DOM.
					markInitialised(view);
				}

			});

		};

		// Now set that function up as a handler for cbViewInjected
		cbj(document).on('cbViewInjected', onViewsInjected);
		// Call it initially
		onViewsInjected();

	});

})(window, document, require);

