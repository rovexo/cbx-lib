/* global define: false */
/* jshint -W116 */
/**
 * @module configbox/store
 *
 * A small Redux-style state store for the configurator page.
 * ==========================================================
 *
 * Historically the configurator's client state lived as a single mutable JSON blob stashed in the
 * jQuery `.data('json')` store of `#configurator-data`, poked at directly through
 * `getConfiguratorData` / `setConfiguratorDataItem` / `replaceConfiguratorData`. That worked, but the
 * data was essentially write-once: interactions mutated the DOM and fired events, yet the state object
 * itself drifted out of sync (e.g. a required question got answered but `missingProductSelections`
 * never changed). Nothing owned the transitions.
 *
 * This module gives the state a single owner. It is a minimal Redux implementation (no dependency, no
 * bundler — plain ES5 AMD to fit this codebase):
 *
 *   - ONE immutable state tree. Reducers never mutate; they shallow-copy and return a new tree.
 *   - `dispatch(action)` is the ONLY way to change state. Every transition is a named, inspectable action.
 *   - `getState()` returns the current tree; `select(selector)` runs a selector against it.
 *   - `subscribe(listener)` registers a listener fired after every committed change; returns an
 *     unsubscribe function.
 *
 * State is normalised the way a React/Redux app would want it: entities (questions) live in a by-id map
 * (`entities.questions`), and everything a selector needs is derivable from the tree without touching
 * the DOM. Server round-trips fold into the tree through a single `mergeServerResponse` action.
 *
 * Backward compatibility: on every commit the store mirrors a plain snapshot back into
 * `#configurator-data`'s jQuery `.data('json')` store, so legacy code (and the E2E specs) that still
 * read the blob directly keep seeing an up-to-date object. New code should go through the store.
 *
 * @see configbox/configurator — seeds the store and shims its old accessors onto it.
 */
define(['cbj'], function(cbj) {

	"use strict";

	// ---------------------------------------------------------------------------------------------
	// Action types
	// ---------------------------------------------------------------------------------------------

	/**
	 * The full set of action types the store understands. Kept as an object (not bare strings) so call
	 * sites are typo-proof and the set is discoverable.
	 * @readonly
	 * @enum {string}
	 */
	var ActionTypes = {
		/** Seed the whole tree from the server-rendered `#configurator-data` blob. Payload: the raw blob. */
		INIT: 'configbox/INIT',
		/** Replace the whole tree from a raw blob (legacy `replaceConfiguratorData`). Payload: the raw blob. */
		REPLACE: 'configbox/REPLACE',
		/** Set one top-level key (legacy `setConfiguratorDataItem`). Payload: {key, value}. */
		SET_ITEM: 'configbox/SET_ITEM',
		/** Record a question's current selection. Payload: {questionId, selection, outputValue, selectedBy}. */
		SET_SELECTION: 'configbox/SET_SELECTION',
		/** Update the pricing block. Payload: the pricing object. */
		SET_PRICING: 'configbox/SET_PRICING',
		/** Update the ids of unanswered required questions on the current page. Payload: number[]. */
		SET_MISSING_PAGE: 'configbox/SET_MISSING_PAGE',
		/** Update the ids of unanswered required questions across the whole product. Payload: number[]. */
		SET_MISSING_PRODUCT: 'configbox/SET_MISSING_PRODUCT',
		/** Fold a whole configurator server response into the tree. Payload: the server `data` object. */
		MERGE_SERVER_RESPONSE: 'configbox/MERGE_SERVER_RESPONSE'
	};

	// ---------------------------------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------------------------------

	/**
	 * Shallow clone of a plain object. Reducers use this to produce a new top-level tree (or sub-slice)
	 * without mutating the previous one — the Redux immutability contract, done by hand.
	 * @param {Object} obj
	 * @returns {Object}
	 */
	function shallow(obj) {
		var out = {}, k;
		for (k in obj) {
			if (Object.prototype.hasOwnProperty.call(obj, k)) {
				out[k] = obj[k];
			}
		}
		return out;
	}

	/**
	 * Normalise the server blob's `questions` into a by-id map keyed by question id (as a String, so
	 * numeric and string ids resolve the same). The server already hands us a map keyed by id; this
	 * copies it so the store owns the container and callers can't mutate the source blob through it.
	 * @param {Object} questions
	 * @returns {Object.<string, Object>}
	 */
	function normaliseQuestions(questions) {
		var byId = {}, id;
		if (!questions) {
			return byId;
		}
		for (id in questions) {
			if (Object.prototype.hasOwnProperty.call(questions, id)) {
				byId[String(id)] = questions[id];
			}
		}
		return byId;
	}

	/**
	 * Build the initial immutable tree from the raw server-rendered blob.
	 *
	 * The tree separates three concerns the old flat blob mashed together:
	 *   - `entities`  — normalised, by-id domain data (questions). React/Redux-shaped.
	 *   - `selections`— per-question current selection, by question id. Maintained through interactions.
	 *   - `config` / top-level scalars — everything else, kept flat so the legacy accessor shims can read
	 *     any original key straight through.
	 *
	 * @param {Object} blob The parsed `#configurator-data` object.
	 * @returns {Object} the initial state tree
	 */
	function buildInitialState(blob) {
		blob = blob || {};

		// Keep every original top-level key on the tree so the legacy accessors (which read arbitrary
		// keys like 'dateFormat', 'pageSequence', 'cartPositionId', ...) resolve unchanged.
		var state = shallow(blob);

		// Overlay the normalised, store-owned containers.
		state.entities = {
			questions: normaliseQuestions(blob.questions)
		};

		// Per-question selection map. The server blob doesn't carry live selections (the DOM does at
		// render time), so we start empty and fill it as selections happen / server responses arrive.
		state.selections = {};

		// Guarantee the required-selection arrays exist so selectors never trip on undefined.
		state.missingPageSelections = blob.missingPageSelections || [];
		state.missingProductSelections = blob.missingProductSelections || [];

		return state;
	}

	// ---------------------------------------------------------------------------------------------
	// Reducer
	// ---------------------------------------------------------------------------------------------

	/**
	 * The root reducer. Pure: given the previous state and an action, returns the next state without
	 * mutating the previous one. Unknown actions return the previous state unchanged.
	 *
	 * @param {Object} state previous state (undefined on the very first call)
	 * @param {{type: string, payload: *}} action
	 * @returns {Object} next state
	 */
	function reducer(state, action) {

		switch (action.type) {

			case ActionTypes.INIT:
			case ActionTypes.REPLACE:
				return buildInitialState(action.payload);

			case ActionTypes.SET_ITEM: {
				// Legacy single-key set. Route the known structural keys through their proper reducers so
				// the normalised containers stay coherent; everything else is a flat top-level set.
				var key = action.payload.key;
				var value = action.payload.value;
				if (key === 'pricing') {
					return reducer(state, { type: ActionTypes.SET_PRICING, payload: value });
				}
				if (key === 'missingPageSelections') {
					return reducer(state, { type: ActionTypes.SET_MISSING_PAGE, payload: value });
				}
				if (key === 'missingProductSelections') {
					return reducer(state, { type: ActionTypes.SET_MISSING_PRODUCT, payload: value });
				}
				if (key === 'questions') {
					var withQ = shallow(state);
					withQ.questions = value;
					withQ.entities = shallow(state.entities);
					withQ.entities.questions = normaliseQuestions(value);
					return withQ;
				}
				var next = shallow(state);
				next[key] = value;
				return next;
			}

			case ActionTypes.SET_SELECTION: {
				var s = shallow(state);
				s.selections = shallow(state.selections);
				s.selections[String(action.payload.questionId)] = {
					selection: action.payload.selection,
					outputValue: (typeof action.payload.outputValue === 'undefined') ? null : action.payload.outputValue,
					selectedBy: action.payload.selectedBy || 'user'
				};
				return s;
			}

			case ActionTypes.SET_PRICING: {
				var p = shallow(state);
				p.pricing = action.payload;
				return p;
			}

			case ActionTypes.SET_MISSING_PAGE: {
				var mp = shallow(state);
				mp.missingPageSelections = action.payload || [];
				return mp;
			}

			case ActionTypes.SET_MISSING_PRODUCT: {
				var mpr = shallow(state);
				mpr.missingProductSelections = action.payload || [];
				return mpr;
			}

			case ActionTypes.MERGE_SERVER_RESPONSE: {
				// One place folds a configurator server response into the tree. Only the slices the
				// server actually sent are touched; absent slices are left as-is.
				var data = action.payload || {};
				var m = state;

				// The change the server confirmed we made (updateSelection is also fired from the
				// event handler for the DOM side; here we keep the state selection in sync).
				if (data.requestedChange && typeof data.requestedChange.questionId !== 'undefined') {
					m = reducer(m, {
						type: ActionTypes.SET_SELECTION,
						payload: {
							questionId: data.requestedChange.questionId,
							selection: data.requestedChange.selection,
							outputValue: data.requestedChange.outputValue,
							selectedBy: 'user'
						}
					});
				}

				if (typeof data.pricing !== 'undefined') {
					m = reducer(m, { type: ActionTypes.SET_PRICING, payload: data.pricing });
				}
				if (typeof data.missingPageSelections !== 'undefined') {
					m = reducer(m, { type: ActionTypes.SET_MISSING_PAGE, payload: data.missingPageSelections });
				}
				if (typeof data.missingProductSelections !== 'undefined') {
					m = reducer(m, { type: ActionTypes.SET_MISSING_PRODUCT, payload: data.missingProductSelections });
				}
				return m;
			}

			default:
				return state;
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Store factory
	// ---------------------------------------------------------------------------------------------

	/**
	 * Create a store instance. Kept as a factory (rather than a bare singleton) so it is unit-testable
	 * and so a second configurator context could, in principle, hold its own store.
	 *
	 * @param {Function} rootReducer
	 * @param {Object} [preloadedState]
	 * @returns {Object} the store API
	 */
	function createStore(rootReducer, preloadedState) {

		var currentState = (typeof preloadedState === 'undefined') ? undefined : preloadedState;
		var listeners = [];
		var isDispatching = false;

		/**
		 * @returns {Object} the current state tree
		 */
		function getState() {
			return currentState;
		}

		/**
		 * Run a selector against the current state.
		 * @param {function(Object): *} selector
		 * @returns {*}
		 */
		function select(selector) {
			return selector(currentState);
		}

		/**
		 * Register a listener fired after every committed dispatch. Returns an unsubscribe function.
		 * @param {Function} listener
		 * @returns {function(): void}
		 */
		function subscribe(listener) {
			if (typeof listener !== 'function') {
				throw new Error('store.subscribe expects a function');
			}
			listeners.push(listener);
			var subscribed = true;
			return function unsubscribe() {
				if (!subscribed) {
					return;
				}
				subscribed = false;
				var idx = listeners.indexOf(listener);
				if (idx !== -1) {
					listeners.splice(idx, 1);
				}
			};
		}

		/**
		 * Dispatch an action: run it through the reducer, commit the new state, notify listeners.
		 * Guards against reducer-triggered re-entrancy (the classic Redux invariant).
		 * @param {{type: string}} action
		 * @returns {{type: string}} the action, for chaining
		 */
		function dispatch(action) {
			if (!action || typeof action.type === 'undefined') {
				throw new Error('store.dispatch expects an action with a "type"');
			}
			if (isDispatching) {
				throw new Error('Reducers may not dispatch actions');
			}
			try {
				isDispatching = true;
				currentState = rootReducer(currentState, action);
			}
			finally {
				isDispatching = false;
			}
			for (var i = 0; i < listeners.length; i++) {
				listeners[i](currentState, action);
			}
			return action;
		}

		// Prime the state (Redux does this with a dummy INIT action).
		dispatch({ type: '@@configbox/INIT_STORE' });

		return {
			getState: getState,
			select: select,
			subscribe: subscribe,
			dispatch: dispatch
		};
	}

	// ---------------------------------------------------------------------------------------------
	// Action creators — the vocabulary the rest of the app speaks
	// ---------------------------------------------------------------------------------------------

	var actions = {
		init: function(blob) {
			return { type: ActionTypes.INIT, payload: blob };
		},
		replace: function(blob) {
			return { type: ActionTypes.REPLACE, payload: blob };
		},
		setItem: function(key, value) {
			return { type: ActionTypes.SET_ITEM, payload: { key: key, value: value } };
		},
		setSelection: function(questionId, selection, outputValue, selectedBy) {
			return {
				type: ActionTypes.SET_SELECTION,
				payload: { questionId: questionId, selection: selection, outputValue: outputValue, selectedBy: selectedBy }
			};
		},
		setPricing: function(pricing) {
			return { type: ActionTypes.SET_PRICING, payload: pricing };
		},
		setMissingPageSelections: function(ids) {
			return { type: ActionTypes.SET_MISSING_PAGE, payload: ids };
		},
		setMissingProductSelections: function(ids) {
			return { type: ActionTypes.SET_MISSING_PRODUCT, payload: ids };
		},
		mergeServerResponse: function(data) {
			return { type: ActionTypes.MERGE_SERVER_RESPONSE, payload: data };
		}
	};

	// ---------------------------------------------------------------------------------------------
	// Selectors — the read vocabulary. Pure functions of state; never touch the DOM.
	// ---------------------------------------------------------------------------------------------

	var selectors = {
		/** @returns {Object.<string, Object>} the by-id question map */
		questions: function(state) {
			return (state.entities && state.entities.questions) || {};
		},
		/** @returns {Object|undefined} one question by id */
		question: function(state, questionId) {
			return selectors.questions(state)[String(questionId)];
		},
		/**
		 * A question's property value.
		 * @throws if the question or property is unknown (matches the legacy accessor's contract)
		 */
		questionProp: function(state, questionId, propName) {
			var q = selectors.question(state, questionId);
			if (typeof q === 'undefined') {
				throw 'Question ID "' + questionId + '" does not exist';
			}
			if (typeof q[propName] === 'undefined') {
				throw 'Questions do not have property "' + propName + '"';
			}
			return q[propName];
		},
		/** @returns {boolean} whether a question carries the given property */
		questionHasProp: function(state, questionId, propName) {
			var q = selectors.question(state, questionId);
			return (typeof q !== 'undefined') && (typeof q[propName] !== 'undefined');
		},
		/** @returns {Array} ids of unanswered required questions across the product */
		missingProductSelections: function(state) {
			return state.missingProductSelections || [];
		},
		/** @returns {Array} ids of unanswered required questions on the current page */
		missingPageSelections: function(state) {
			return state.missingPageSelections || [];
		},
		/** @returns {Object|undefined} the current selection recorded for a question */
		selection: function(state, questionId) {
			return state.selections ? state.selections[String(questionId)] : undefined;
		},
		/** @returns {Object|undefined} the current pricing block */
		pricing: function(state) {
			return state.pricing;
		}
	};

	// ---------------------------------------------------------------------------------------------
	// The configurator singleton store + DOM mirror
	// ---------------------------------------------------------------------------------------------

	// The DOM element that both seeds the store and mirrors it back for legacy readers.
	var DATA_SELECTOR = '#configurator-data';

	var singleton = null;
	var mirrorUnsub = null;

	/**
	 * Produce a plain, flat snapshot of the tree for legacy consumers reading `#configurator-data`'s
	 * `.data('json')`. It preserves every original top-level key (so `getConfiguratorData('anything')`
	 * still works) and reflects the store-owned slices (pricing, missing selections, questions).
	 * The normalised `entities` / `selections` containers are intentionally kept off the legacy
	 * snapshot's hot path but attached under `_store` for anyone who wants them.
	 * @param {Object} state
	 * @returns {Object}
	 */
	function toLegacySnapshot(state) {
		var snap = shallow(state);
		// Keep `questions` pointed at the (normalised) live map so `questions[id][prop]` reads stay valid.
		snap.questions = selectors.questions(state);
		delete snap.entities;
		delete snap.selections;
		snap._store = { entities: state.entities, selections: state.selections };
		return snap;
	}

	/**
	 * Write the current state back into `#configurator-data`'s jQuery data store so legacy readers and
	 * the E2E specs see fresh data after every change.
	 * @param {Object} state
	 */
	function mirrorToDom(state) {
		var el = cbj(DATA_SELECTOR);
		if (el.length) {
			el.data('json', toLegacySnapshot(state));
		}
	}

	/**
	 * Read and parse the server-rendered blob out of the DOM. Prefers the live jQuery data (in case
	 * something already populated it) and falls back to the `data-json` attribute.
	 * @returns {Object}
	 */
	function readSeedBlob() {
		var el = cbj(DATA_SELECTOR);
		if (!el.length) {
			return {};
		}
		var live = el.data('json');
		if (live && typeof live === 'object') {
			return live;
		}
		var attr = el.attr('data-json');
		if (attr) {
			try {
				return JSON.parse(attr);
			}
			catch (e) {
				return {};
			}
		}
		return {};
	}

	/**
	 * Get (creating on first use) the configurator's singleton store, seeded from the DOM blob and
	 * wired to mirror every change back to `#configurator-data` for backward compatibility.
	 * @returns {Object} the store API
	 */
	function getStore() {
		if (singleton) {
			return singleton;
		}
		var seed = readSeedBlob();
		singleton = createStore(reducer, buildInitialState(seed));
		// Keep the legacy DOM blob in lock-step with the store.
		mirrorToDom(singleton.getState());
		mirrorUnsub = singleton.subscribe(function(state) {
			mirrorToDom(state);
		});
		return singleton;
	}

	/**
	 * Reset the singleton (mainly for tests / re-init on SPA-style page swaps).
	 */
	function resetStore() {
		if (mirrorUnsub) {
			mirrorUnsub();
			mirrorUnsub = null;
		}
		singleton = null;
	}

	// ---------------------------------------------------------------------------------------------
	// Public module API
	// ---------------------------------------------------------------------------------------------

	return {
		// Store lifecycle
		getStore: getStore,
		resetStore: resetStore,
		createStore: createStore,

		// The reducer + vocabulary (exported for advanced use / testing)
		reducer: reducer,
		actions: actions,
		selectors: selectors,
		ActionTypes: ActionTypes,

		// Low-level helpers reused by the legacy shims
		buildInitialState: buildInitialState,
		toLegacySnapshot: toLegacySnapshot
	};

});
