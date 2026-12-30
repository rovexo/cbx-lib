/* global console: false */
/**
 * The script loader. The page gets it as a module (ConfigboxViewHelper::getAmdLoaderJs()), with the settings
 * for the scripts in the JSON element #cb-app-config and an import map that names every ES module of the
 * component, of the libraries and of the store.
 *
 * Three ways to a module, all by its name:
 *
 *     import questions from 'configbox/questions';                 // in an ES module
 *     cbimport('configbox/questions').then((questions) => {});     // anywhere: a promise
 *     cbrequire(['cbj', 'configbox/questions'], function(cbj, questions) {});   // anywhere: a callback
 *
 * What a caller gets is the module's default export (all exports as one object where it has none).
 *
 * A name that is not in the import map is a script in the AMD format (define([...], function() {})): a
 * store's script, or a library that only stores use (jQuery UI, Chosen). RequireJS is loaded for it at that
 * moment, with the context 'CB' as ever, and a dependency of such a script that is an ES module is handed to
 * RequireJS from here - so a module exists once, whoever asks for it and in whichever format.
 *
 * Then it runs the init calls of the views on the page and of views that arrive later
 * (KenedoView::getJsInitCallsOnce(), getJsInitCallsEach(): 'module::function').
 */

// The settings from the server
const appConfig = JSON.parse(document.getElementById('cb-app-config')?.textContent || '{}');

/** @type {Set<string>} The names the page's import maps know: these are ES modules */
const esModules = new Set();

document.querySelectorAll('script[type="importmap"]').forEach(function(map) {
	try {
		Object.keys(JSON.parse(map.textContent).imports || {}).forEach((name) => esModules.add(name));
	}
	catch (error) {
		// Another software's map that is no JSON: not ours to judge
	}
});

/**
 * Libraries that are plain scripts and leave a global: name => where it is and what it leaves.
 * (TinyMCE finds its plugins and skins from the place it was loaded from.)
 */
const plainScripts = {
	'tinyMCE': {url: 'kenedo/external/tinymce-6.8.6/tinymce', global: 'tinyMCE'},
};

/** @type {Map<string, Promise>} Name => the module, once asked for */
const loaded = new Map();

/** @type {Map<string, *>} Name => the module, once it is there */
const values = new Map();

/**
 * @param {string} path - under the assets folder, without .js
 * @returns {string} Its URL, minified and with the cache buster as the settings say
 */
const getAssetUrl = function(path) {
	const min = (appConfig.useMinifiedJs && path.slice(-4) !== '.min') ? '.min' : '';
	const query = (appConfig.useAssetsCacheBuster === true) ? '?version=' + appConfig.cacheVar : '';
	return appConfig.urlSystemAssets + '/' + path + min + '.js' + query;
};

/**
 * @param {string} url
 * @returns {Promise} Resolves when the script has run
 */
const addScript = function(url) {
	return new Promise(function(resolve, reject) {
		const script = document.createElement('script');
		script.src = url;
		script.async = true;
		script.onload = resolve;
		script.onerror = () => reject(new Error('Could not load ' + url));
		document.head.appendChild(script);
	});
};

/** @type {?Promise<Function>} RequireJS in the context 'CB', once a script in the AMD format was asked for */
let amdLoader = null;

/**
 * @returns {Promise<Function>} The require function of the context 'CB'
 */
const getAmdLoader = function() {

	if (amdLoader) {
		return amdLoader;
	}

	// Another software's RequireJS serves (Magento has one on every page); else the component's copy
	const ready = (typeof window.requirejs === 'function') ? Promise.resolve() : addScript(appConfig.urlRequireJs).then(function() {
		// Says that this RequireJS is not the host's: it knows none of the host's scripts (see configbox/m2)
		window.requirejs.isCbxCopy = true;
	});

	amdLoader = ready.then(function() {

		const requirejs = window.requirejs;

		const configuration = {

			// Context will minimize interoperability problems with other software using requireJS
			context: 'CB',

			waitSeconds: 30,

			// This comes from KenedoPlatform::getUrlAssets
			baseUrl: appConfig.urlSystemAssets,

			// For cache busting
			urlArgs: (appConfig.useAssetsCacheBuster === true) ? 'version=' + appConfig.cacheVar : null,

			paths: {
				// Mind this is a directory
				'configbox':					'javascript',
				'configbox/custom': 			appConfig.urlCustomAssets + '/javascript',
				'kenedo':						'kenedo/kenedo',
				'configbox/ruleEditor': 		'javascript/rule-editor',
				'configbox/calcEditor': 		'javascript/calc-editor',
				'cbj.bootstrap':				'javascript/cbj.bootstrap',
				// For stores' scripts: jQuery UI (the library and, once per page, its stylesheet: javascript/cbj.ui.js)
				// and Chosen. Both got wrapped in a define requiring cbj.
				'cbj.ui': 						'javascript/cbj.ui',
				'cbj.ui.library': 				'kenedo/external/jquery.ui-1.12.1/jquery-ui',
				'cbj.chosen': 					'kenedo/external/jquery.chosen-1.8.7/chosen.jquery',
			},

			shim: {},

		};

		// With a customization function one can add shims (see ConfigboxViewHelper::getAmdLoaderJs)
		Object.assign(configuration.shim, appConfig.customShims || {});

		// With a customization function one can add custom paths (see ConfigboxViewHelper::getAmdLoaderJs)
		Object.assign(configuration.paths, appConfig.customPaths || {});

		// Change path config to use min files if settings say so
		if (appConfig.useMinifiedJs) {
			Object.keys(configuration.paths).forEach(function(name) {
				const path = configuration.paths[name];
				// Not the directories, not arrays, not what is minified already
				if (['configbox/custom', 'configbox'].indexOf(name) === -1 && typeof path === 'string' && path.slice(-4) !== '.min') {
					configuration.paths[name] += '.min';
				}
			});
		}

		const amdRequire = requirejs.config(configuration);
		const context = requirejs.s.contexts.CB;

		// Every core script of the configbox namespace in its .min build, not only those spelled out in `paths`
		// above. configbox/custom stays plain (customization JS has no .min, see the scripts guide), and so do a
		// store's own paths outside assets/javascript and plugin resources (an extension of their own).
		if (appConfig.useMinifiedJs) {
			const nameToUrl = context.nameToUrl;
			context.nameToUrl = function(moduleName, ext, skipExt) {
				const url = nameToUrl.call(context, moduleName, ext, skipExt);
				const core = context.config.baseUrl + 'javascript/';
				if (ext || skipExt || typeof moduleName !== 'string' || moduleName.indexOf('configbox/') !== 0 || moduleName.indexOf('configbox/custom/') === 0 || url.indexOf(core) !== 0) {
					return url;
				}
				return url.replace(/(\.min)?\.js(\?|$)/, '.min.js$2');
			};
		}

		// A dependency that is no AMD script - an ES module, a plain script - comes from load() below and
		// is handed to RequireJS under its name, the way a script that has just run its define() is
		const loadScript = context.load;
		context.load = function(name, url) {

			if (!esModules.has(name) && !plainScripts[name]) {
				loadScript.call(context, name, url);
				return;
			}

			load(name).then(function(module) {
				window.define(name, [], () => module);
				context.completeLoad(name);
			}, function(error) {
				// As RequireJS reports a script that did not load: to the error callback of whoever asked
				error.requireType = 'scripterror';
				error.requireModules = [name];
				context.onError(error);
			});

		};

		return amdRequire;

	});

	return amdLoader;

};

/**
 * @param {string} name - 'configbox/questions', 'cbj', 'configbox/custom/mine' ...
 * @returns {Promise} The module: of an ES module its default export (all its exports as one object where it
 *                    has none), of an AMD script what its factory returned, of a plain script its global
 */
const load = function(name) {

	if (loaded.has(name)) {
		return loaded.get(name);
	}

	let module;

	if (esModules.has(name)) {
		module = import(name).then((exports) => (('default' in exports) ? exports.default : exports), function(error) {
			// A browser takes an import map only before the page's first module is asked for
			if (error instanceof TypeError && String(error.message).indexOf(name) !== -1) {
				console.error('ConfigBox: the browser did not take the import map, so "' + name + '" cannot be found. Another script of the page loaded an ES module before the map: the map belongs before it, in the head.');
			}
			throw error;
		});
	}
	else if (plainScripts[name]) {
		module = addScript(getAssetUrl(plainScripts[name].url)).then(() => window[plainScripts[name].global]);
	}
	else {
		module = getAmdLoader().then((amdRequire) => new Promise((resolve, reject) => amdRequire([name], resolve, reject)));
	}

	module = module.then(function(value) {
		values.set(name, value);
		return value;
	}, function(error) {
		// Forgotten, so that asking again tries again (a payment provider's script after a network fault)
		loaded.delete(name);
		if (amdLoader && !esModules.has(name) && !plainScripts[name]) {
			amdLoader.then((amdRequire) => amdRequire.undef(name));
		}
		throw error;
	});

	loaded.set(name, module);

	return module;

};

/**
 * @param {string} name
 * @returns {Promise} The module
 */
window.cbimport = load;

/**
 * Loads modules and calls back with them, the way RequireJS's require did - and still does for scripts in
 * the AMD format. As with RequireJS, cbrequire('name') gives a module that has been loaded already (and
 * throws when it has not), cbrequire.defined('name') says whether it has, and cbrequire.specified('name')
 * whether it has been asked for.
 * @param {string[]|string} names
 * @param {Function=} callback - gets the modules, in the order of the names
 * @param {Function=} onError - gets the error when a module did not load; without it the error is thrown
 *                              and shows in the console. Asking again tries to load it again
 * @returns {*} The module where one name was given as a string
 */
window.cbrequire = function(names, callback, onError) {

	if (typeof names === 'string') {
		if (!values.has(names)) {
			throw new Error('Module "' + names + '" has not been loaded yet: use cbrequire([\'' + names + '\'], function(module) {})');
		}
		return values.get(names);
	}

	// Out of the promise, so that it is an error of the page like any other
	const rethrow = function(error) {
		setTimeout(function() {
			throw error;
		});
	};

	// onError hears of modules that did not load, not of what the callback itself throws
	Promise.all(names.map(load)).then(function(modules) {
		if (callback) {
			try {
				callback.apply(window, modules);
			}
			catch (error) {
				rethrow(error);
			}
		}
	}, onError || rethrow);

};

window.cbrequire.defined = (name) => values.has(name);

window.cbrequire.specified = (name) => loaded.has(name);

/**
 * @param {string} path - 'configbox/custom/pictures/a.svg', 'kenedo/external/x/y.css': a module's name or a file beside one
 * @returns {string} Its URL
 */
window.cbrequire.toUrl = function(path) {
	if (/^(https?:)?\//.test(path)) {
		return path;
	}
	if (path.indexOf('configbox/custom/') === 0) {
		return appConfig.urlCustomAssets + '/javascript/' + path.slice(17);
	}
	if (path.indexOf('configbox/') === 0) {
		return appConfig.urlSystemAssets + '/javascript/' + path.slice(10);
	}
	return appConfig.urlSystemAssets + '/' + path;
};

const cbrequire = window.cbrequire;

let dependencies = ['cbj', 'configbox/server'];
if (appConfig.requireCustomJs === true) {
	dependencies.push('configbox/custom/custom');
}

// 'Start' the app (load the customization JS file as well)
cbrequire(dependencies, function(cbj, server) {

	let doneModuleCalls = [];

	// The browser's time zone, for the times the server shows (ConfigboxTimeZoneHelper), and the "Time
	// zone" selects of the account forms, wherever a view brings one.
	cbrequire(['configbox/timezone'], function(timezone) {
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
		cbrequire(['configbox/consent', 'configbox/consentbridges'], (consent, bridges) => bridges.init());
	}

	// What the visitor does, for the store's analytics and advertising tags (Settings > Conversion tracking)
	if (server.config?.tracking) {
		cbrequire(['configbox/tracking'], (tracking) => tracking.init());
	}

	// The skip link and the focus that comes back after a dialog (configbox/a11y). Storefront only: the
	// server sends the skip link's text there and nowhere else.
	if (server.config?.skipLinkText) {
		cbrequire(['configbox/a11y'], (a11y) => a11y.init());
	}

	// The phone fields (ConfigboxPhoneHelper::renderField()) of the page and of views that arrive later
	const initPhoneFields = function(root) {
		if (root.querySelector('[data-cb-phone]')) {
			cbrequire(['configbox/phonefield'], (phonefield) => phonefield.init(root));
		}
	};
	initPhoneFields(document);
	document.addEventListener('cbx:view-ready', (event) => initPhoneFields(event.detail.wrapper));

	// The form token (configbox/server armForms()): loading the module makes every request of cbj carry
	// it; the POST forms of the page get it now, those of views that arrive later when they are ready,
	// and any other one at the moment it is sent.
	cbrequire(['configbox/server'], function(server) {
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

				// Now load all modules at once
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
							if (typeof(args[i]?.[call]) !== 'function') {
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
					// speak for: it was set synchronously above, while this callback waits on the
					// modules to load. The gap between the two is why a click on a freshly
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
