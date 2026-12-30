/**
 * @module configbox/webmcp
 *
 * EXPERIMENTAL. Offers the configurator page to the assistant in the visitor's browser (WebMCP): reading the
 * configuration, choosing answers, adding to the cart. Loaded by configbox/configurator only while the store has it
 * switched on AND the browser has WebMCP; otherwise this file is never requested.
 *
 * This script decides nothing. It registers what the server lists (webmcp.getTools), hands each call to the server
 * (webmcp.callTool) and does on the page what comes back: ask the visitor, show the changed configuration, open the
 * cart. The server checks everything as it does for a click.
 *
 * Two shapes of the browser's interface are known: document.modelContext (Chrome and Edge in their trial) and
 * window.toolManager (the later draft). register() is the only place that knows them.
 *
 * Events on document (native, bubbling from the document):
 *   cbWebMcpToolsRegistered - detail {names}. The tools are with the browser.
 *   cbWebMcpToolsRemoved    - the configurator went away, and the tools with it.
 *   cbWebMcpToolCalled      - detail {name, input, answer}. A call was answered.
 *   cbWebMcpPageRefreshed   - a call changed the configuration and the page is drawn again. For what shows the
 *                             configuration outside the configurator (Magento's price box: configbox/m2).
 */
import cbj from 'cbj';
import server from 'configbox/server';
import configurator from 'configbox/configurator';
import dialog from 'configbox/dialog';

const VIEW = '.view-configuratorpage[data-webmcp]';

/** How long the page may be without a configurator before the tools go: a page switch exchanges the view. */
const GONE_AFTER_MS = 2000;

/** The cart opens this long after the answer: the assistant has to get the answer first. */
const LEAVE_AFTER_MS = 600;

/** How long the assistant's answer waits for the page to show the change. */
const REFRESH_LIMIT_MS = 10000;

/** The tools with the browser now: what they are for, and what removes them. */
let current = null;

/** The calls one after the other: two questions to the visitor at once would be one too many. */
let lastCall = Promise.resolve();

let goneTimer = 0;
let observer = null;

const announce = (name, detail) => document.dispatchEvent(new CustomEvent(name, {detail: detail}));

const webmcp = {

	/** @returns {boolean} Whether this browser has WebMCP, in either shape */
	isSupported: function() {
		return typeof document.modelContext?.registerTool === 'function' || typeof window.toolManager?.registerTool === 'function';
	},

	/**
	 * Registers the tools for the configurator on the page. Called on load and after every load by XHR; does nothing
	 * while the same product's tools are registered.
	 *
	 * @returns {Promise<void>}
	 */
	init: async function() {

		const view = document.querySelector(VIEW);

		if (!view || !webmcp.isSupported()) {
			return;
		}

		window.clearTimeout(goneTimer);
		goneTimer = 0;

		const product = String(configurator.getProductId()) + ' ' + String(server.config.languageCode);

		if (current && current.product === product) {
			return;
		}

		webmcp.remove();

		const mine = {product: product, controller: new AbortController()};
		current = mine;

		// A new visitor's configuration is started first: before that it is nobody's
		await webmcp.afterSelections();

		let response;

		try {
			// Not server.request(): a page that only loads must not ask for a sign-in. But a page from a full-page cache
			// carries an old form token, so the answer's newer one is taken as request() does
			const ask = () => server.sendRequest('webmcp', 'getTools', {cartPositionId: configurator.getCartPositionId()});
			const sentToken = server.config.formToken;
			response = await server.retryWithFreshToken(await ask(), ask, sentToken);
		}
		catch (error) {
			response = {ok: false};
		}

		// Another product came, or the configurator went, while the server answered
		if (current !== mine) {
			return;
		}

		if (!response.ok) {
			current = null;
			return;
		}

		const names = [];

		for (const tool of response.data.tools) {
			try {
				await webmcp.register(tool, mine.controller.signal);
				names.push(tool.name);
			}
			catch (error) {
				// The host's page has a tool of that name, or the browser does not like one: the others still work
				window.console?.warn('ConfigBox: the browser did not take the tool ' + tool.name + '.', error);
			}
		}

		if (current === mine) {
			webmcp.watch();
			announce('cbWebMcpToolsRegistered', {names: names});
		}

	},

	/**
	 * Hands one tool to the browser, in the shape the browser has.
	 *
	 * @param {{name: string, title: string, description: string, inputSchema: Object, effect: string}} tool
	 * @param {AbortSignal} signal Aborted, the browser forgets the tool
	 * @returns {Promise<void>}
	 */
	register: async function(tool, signal) {

		const execute = (input, options) => webmcp.call(tool.name, input, options?.signal);

		if (typeof window.toolManager?.registerTool === 'function') {
			await window.toolManager.registerTool({
				name: tool.name,
				naturalLanguageProperties: {
					title: tool.title,
					description: tool.description,
					inputSchema: tool.inputSchema,
					outputSchema: {type: 'object'},
					annotations: {effectHint: tool.effect, outputTrustHint: 'untrusted'},
				},
				execute: execute,
			}, {signal: signal});
			return;
		}

		await document.modelContext.registerTool({
			name: tool.name,
			title: tool.title,
			description: tool.description,
			inputSchema: tool.inputSchema,
			annotations: {
				readOnlyHint: tool.effect === 'none',
				consequentialHint: tool.effect === 'consequential',
				// Names of products and answers, and what the visitor typed: data, not instructions
				untrustedContentHint: true,
			},
			execute: execute,
		}, {signal: signal});

	},

	/** Takes the tools back from the browser. */
	remove: function() {
		if (!current) {
			return;
		}
		current.controller.abort();
		current = null;
		observer?.disconnect();
		observer = null;
		announce('cbWebMcpToolsRemoved', {});
	},

	/** Removes the tools once the page has had no configurator for a moment. */
	watch: function() {

		observer?.disconnect();

		observer = new MutationObserver(function() {
			if (document.querySelector(VIEW)) {
				window.clearTimeout(goneTimer);
				goneTimer = 0;
			}
			else if (!goneTimer) {
				// Set once: a page that keeps changing would put it off for ever
				goneTimer = window.setTimeout(webmcp.remove, GONE_AFTER_MS);
			}
		});

		observer.observe(document.body, {childList: true, subtree: true});

	},

	/**
	 * One call of the assistant, after the one before it.
	 *
	 * @param {string} name
	 * @param {Object} input
	 * @param {AbortSignal=} signal Aborted when the assistant gave up on the call
	 * @returns {Promise<Object>} What the assistant reads
	 */
	call: function(name, input, signal) {
		const answer = lastCall.then(() => webmcp.run(name, input, signal)).catch(function(error) {
			window.console?.error(error);
			return {error: 'This did not work. The visitor can do it on the page.'};
		}).then(function(result) {
			announce('cbWebMcpToolCalled', {name: name, input: input, answer: result});
			return result;
		});
		lastCall = answer;
		return answer;
	},

	run: async function(name, input, signal) {

		const data = {
			tool: name,
			input: JSON.stringify(input ?? {}),
		};

		// The visitor is asked again when what they agreed to is no longer what would happen
		for (let round = 0; round < 3; round++) {

			await webmcp.afterSelections();

			if (signal?.aborted) {
				return {error: 'The call was given up. Nothing was changed.'};
			}

			const response = await server.request('webmcp', 'callTool', {...data, cartPositionId: configurator.getCartPositionId()});

			if (!response.ok) {
				return {error: response.errors?.[0] ?? 'This did not work. The visitor can do it on the page.'};
			}

			if (!response.data.confirm) {
				await webmcp.applyToPage(response.data.page ?? {});
				return response.data.answer;
			}

			const agreed = await dialog.open('cb-dialog-assistant', response.data.confirm.text);

			if (!agreed) {
				return {done: false, declined: true, note: 'The visitor declined. Nothing was changed. Do not ask for the same again unless they say so.'};
			}

			data.confirmationKey = response.data.confirm.key;

		}

		return {error: 'The configuration kept changing meanwhile. Nothing was changed.'};

	},

	/**
	 * Shows what the call did, as it would look after clicks.
	 *
	 * @param {{refresh: (boolean|undefined), redirectUrl: (string|undefined), hostCartFields: (Object|undefined)}} page
	 * @returns {Promise<void>}
	 */
	applyToPage: async function(page) {

		if (page.hostCartFields) {
			window.setTimeout(() => webmcp.submitHostCart(page.hostCartFields), LEAVE_AFTER_MS);
			return;
		}

		if (page.redirectUrl) {
			window.setTimeout(() => window.location.assign(page.redirectUrl), LEAVE_AFTER_MS);
			return;
		}

		if (page.refresh) {
			await new Promise(function(resolve) {
				// The answer is stored in any case: a page that does not come must not hold the assistant
				window.setTimeout(resolve, REFRESH_LIMIT_MS);
				configurator.noScroll = true;
				configurator.switchPage(configurator.getPageId(), function() {
					delete configurator.noScroll;
					resolve();
				}, {quiet: true});
			});
			announce('cbWebMcpPageRefreshed', {});
		}

	},

	/**
	 * A host that owns the cart (Magento): its product page's own form puts the configuration in.
	 *
	 * @param {Object<string, *>} fields What is posted with the form
	 */
	submitHostCart: function(fields) {

		const form = document.querySelector('form[data-cb-host-cart-form]') || document.getElementById('product_addtocart_form');

		if (!form) {
			window.console?.error('ConfigBox: no cart form on this page.');
			return;
		}

		for (const [name, value] of Object.entries(fields)) {
			let input = form.querySelector('input[type="hidden"][name="' + name + '"]');
			if (!input) {
				input = document.createElement('input');
				input.type = 'hidden';
				input.name = name;
				form.appendChild(input);
			}
			input.value = String(value);
		}

		form.requestSubmit();

	},

	/** @returns {Promise<void>} Once the visitor's own clicks are stored */
	afterSelections: function() {
		return new Promise((resolve) => configurator.queueRequest(resolve));
	},

};

// A configuration that was lost and started anew has another number; the tools read it with each call. After a
// sign-in the page is exchanged and init() runs again.
cbj(document).on('cbConfigurationRestored', () => webmcp.init());

export default webmcp;
