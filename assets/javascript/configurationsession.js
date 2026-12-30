/* global window, document, navigator */

/**
 * @module configbox/configurationsession
 *
 * Keeps the configurator page's configuration in the visitor's session.
 *
 * A NEW VISITOR'S PAGE. A visitor without ConfigBox's cookie gets the page drawn on a provisional session
 * (KSession::beginProvisional(), ConfigboxViewConfiguratorpage::display()): no session and no cookie yet, and the
 * configuration the page shows belongs to nobody (configuratorData.sessionPending). Before anything else is sent, this
 * module starts it anew under the visitor's session (configuratorpage.restoreConfiguration, with the page's
 * restoreCode) - the first request makes the session, its answer brings the cookie. Pages a new visitor opened at the
 * same instant take turns for that (a Web Lock, navigator.locks): the first makes the session, the others come with its
 * cookie and get their configurations in the same session. Without the lock (an http:// address, an old browser)
 * they may still start a session each; what then follows is the safety net below. Nobody waits for the lock longer
 * than LOCK_LIMIT_MS, and nobody holds it longer: a page whose request hangs must not stop the visitor's other pages.
 * A page that waited that long goes on without the lock, a holder lets go of it while its own request goes on - in
 * both cases the safety net heals a session that comes of it.
 *
 * A LOST CONFIGURATION. When the server says the page's configuration is not the visitor's
 * (CART_POSITION_NOT_FOUND - the session ended, or another page's session took the cookie's place), the page starts
 * its configuration anew the same way, with the selections it holds (the restoreCode of the latest answer), and goes
 * on: the answer is sent again (configbox/configurator), the picture asked for again (configbox/visualization), the
 * page drawn again (redraw()). A configuration of somebody else is never taken over: it is always a new one.
 *
 * A FORM SENT BEFORE THE START. The page has no form token while its configuration is not started (it would be nobody's).
 * While the page's data says sessionPending, a POST form of this site sent meanwhile (the currency picker beside the configurator, a sign-in) waits for the start,
 * gets the token (server.armForm()) and is sent then. A start that failed is tried once more for it; a form that still
 * has no token then goes as it is - the server's refusal starts the session, and the form sent again works. A page with
 * nothing pending is left alone, also without a token (a page from a full-page cache, as Magento's product page: its
 * forms, Magento's Add to Cart among them, go as they are).
 *
 * Event on document (jQuery): cbConfigurationRestored, with {cartPositionId, previousCartPositionId, reason
 * ('start' or 'recover'), leftOutCount}, once the page works with the new configuration. A store's script that keeps
 * the cart position id itself takes the new one from there.
 */
import cbj from 'cbj';
import server from 'configbox/server';
import configurator from 'configbox/configurator';

/** The Web Lock the pages of a new visitor take turns with. One per origin, like the session cookie. */
const LOCK_NAME = 'cbx-configuration-session';

/** Longest wait for the lock, and longest hold of it, in milliseconds */
const LOCK_LIMIT_MS = 10000;

/**
 * localStorage key of the mark that this browser has a session already (set after the first answer that made or used
 * one, removed when the server said the configuration was lost). Only decides whether a platform script's request
 * takes the lock (withSessionLockForNewVisitor); a stale mark costs nothing the safety net does not heal.
 */
const SESSION_MARK = 'cbx-configuration-session';

/** @type {Promise<void>|null} The start of a page drawn without a session, once it was begun */
let starting = null;

/** Whether the listener for forms sent before the start is in place (init() may run more than once) */
let holdsForms = false;

/** @type {Promise<Object>|null} A restore under way - several callers that find the configuration lost share it */
let restoring = null;

/**
 * @returns {Object} The configurator data, {} on a page without the configurator
 */
const getData = function() {
	try {
		return configurator.getConfiguratorData() || {};
	}
	catch (e) {
		return {};
	}
};

/**
 * Runs fn while no other page of this site does (the pages of a new visitor take turns starting their configuration).
 * Waits for the lock LOCK_LIMIT_MS at the longest and then runs fn without it; holds the lock LOCK_LIMIT_MS at the
 * longest, while fn goes on. Without Web Locks fn runs at once.
 *
 * @param {function(): Promise<*>} fn
 * @returns {Promise<*>} fn's result
 */
const withSessionLock = function(fn) {

	if (!navigator.locks?.request || typeof AbortController !== 'function') {
		return Promise.resolve().then(fn);
	}

	return new Promise(function(resolve, reject) {

		/** @type {Promise<*>|null} */
		let result = null;

		/** Runs fn once - under the lock, or without it after the wait ran out */
		const run = function() {
			if (!result) {
				result = Promise.resolve().then(fn);
				result.then(resolve, reject);
			}
			return result;
		};

		const controller = new AbortController();
		const waitTimer = window.setTimeout(() => controller.abort(), LOCK_LIMIT_MS);

		navigator.locks.request(LOCK_NAME, {signal: controller.signal}, function() {
			window.clearTimeout(waitTimer);
			if (result) {
				// Ran without the lock already (the grant came just after the wait ran out)
				return undefined;
			}
			// Let go of the lock when fn is done, or after the limit while fn goes on
			return Promise.race([
				run().catch(() => undefined),
				new Promise((done) => window.setTimeout(done, LOCK_LIMIT_MS)),
			]);
		}).catch(function() {
			// AbortError: waited too long. Any other refusal (a sandboxed frame) as well: go on without the lock
			window.clearTimeout(waitTimer);
			run();
		});

	});

};

/**
 * @param {HTMLFormElement} form
 * @returns {boolean} Whether the form posts to this site (and needs the form token)
 */
const postsHere = function(form) {
	if (String(form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
		return false;
	}
	try {
		return new URL(form.getAttribute('action') || window.location.href, window.location.href).origin === window.location.origin;
	}
	catch (e) {
		return false;
	}
};

/**
 * Submit listener (capture): holds a POST form of this site sent while the page has no form token yet, and sends it
 * once the configuration is started and the form carries the token.
 *
 * @param {SubmitEvent} event
 */
const holdFormUntilStarted = function(event) {

	const form = event.target;

	// Only while the page's configuration waits for its start (sessionPending - also after a start that failed). A
	// page from a full-page cache (Magento) has no token either, but nothing pending: its forms go as they are.
	if (getData().sessionPending !== true || server.config.formToken || !(form instanceof HTMLFormElement)
		|| form.dataset.cbSessionChecked === '1' || !postsHere(form)) {
		return;
	}

	event.preventDefault();
	event.stopImmediatePropagation();

	const submitter = (event.submitter && form.contains(event.submitter)) ? event.submitter : null;

	const send = function() {
		server.armForm(form);
		form.dataset.cbSessionChecked = '1';
		try {
			if (typeof form.requestSubmit === 'function') {
				form.requestSubmit(submitter ?? undefined);
			}
			else {
				form.submit();
			}
		}
		finally {
			delete form.dataset.cbSessionChecked;
		}
	};

	module.whenReady().then(function() {
		if (server.config.formToken || getData().sessionPending !== true) {
			return undefined;
		}
		// The start failed: once more, for this form
		starting = null;
		return module.whenReady();
	}).then(send, send);

};

/**
 * @returns {boolean} Whether this browser had a session with this site already (SESSION_MARK)
 */
const hasSessionMark = function() {
	try {
		return window.localStorage.getItem(SESSION_MARK) === '1';
	}
	catch (e) {
		return false;
	}
};

/**
 * @param {boolean} set
 */
const setSessionMark = function(set) {
	try {
		if (set) {
			window.localStorage.setItem(SESSION_MARK, '1');
		}
		else {
			window.localStorage.removeItem(SESSION_MARK);
		}
	}
	catch (e) {
		// No storage (privacy settings): every page takes the lock, as without the mark
	}
};

/**
 * Puts the new configuration's id wherever the page keeps the old one.
 *
 * @param {number} previousId
 * @param {Object} answer restoreConfiguration's
 */
const usePosition = function(previousId, answer) {

	const positionId = parseInt(answer.cartPositionId);

	configurator.setConfiguratorDataItem('cartPositionId', positionId);
	configurator.setConfiguratorDataItem('sessionPending', false);
	if (typeof answer.restoreCode === 'string') {
		configurator.setConfiguratorDataItem('restoreCode', answer.restoreCode);
	}
	if (typeof answer.configurationLinkCode === 'string' && getData().configurationLinkCode !== undefined) {
		configurator.setConfiguratorDataItem('configurationLinkCode', answer.configurationLinkCode);
	}

	document.querySelectorAll('.view-configuratorpage[data-cart-position-id], [data-cb-visualization][data-position-id]').forEach((element) => {
		if (element.matches('[data-cart-position-id]')) {
			element.dataset.cartPositionId = String(positionId);
		}
		if (element.matches('[data-position-id]') && parseInt(element.dataset.positionId) === previousId) {
			element.dataset.positionId = String(positionId);
		}
	});

};

/**
 * Starts the page's configuration anew under the visitor's session.
 *
 * @param {string} reason 'start' or 'recover'
 * @returns {Promise<Object>} restoreConfiguration's answer
 */
const restore = function(reason) {

	if (restoring) {
		return restoring;
	}

	const previousId = configurator.getCartPositionId();

	const send = () => server.request('configuratorpage', 'restoreConfiguration', {
		prod_id: configurator.getProductId(),
		code: getData().restoreCode ?? '',
		languageTag: server.config.languageTag,
	});

	restoring = withSessionLock(send).then(function(response) {

		restoring = null;

		if (!response?.ok || !response.data?.cartPositionId) {
			throw new Error(response?.errors?.[0] ?? 'The configuration could not be started.');
		}

		usePosition(previousId, response.data);
		setSessionMark(true);

		// The session's form token: a page drawn before there was a session has none, or one of nobody's
		if (typeof response.meta?.formToken === 'string' && response.meta.formToken !== '') {
			server.config.formToken = response.meta.formToken;
			server.armForms(document);
		}

		/**
		 * @event cbConfigurationRestored
		 * @property {{cartPositionId: number, previousCartPositionId: number, reason: string, leftOutCount: number}}
		 */
		cbj(document).trigger('cbConfigurationRestored', [{
			cartPositionId: parseInt(response.data.cartPositionId),
			previousCartPositionId: previousId,
			reason: reason,
			leftOutCount: parseInt(response.data.leftOutCount) || 0,
		}]);

		return response.data;

	}, function(error) {
		restoring = null;
		throw error;
	});

	return restoring;

};

/**
 * @exports configbox/configurationsession
 */
const module = {

	/**
	 * Starts a page that was drawn without a session, and every page drawn so later (a page switch while the visitor
	 * still had none). Keeps the latest restore code.
	 */
	init: function() {

		cbj(document).on('serverResponseReceived', function(event, data) {
			if (typeof data?.restoreCode === 'string' && data.restoreCode !== '') {
				configurator.setConfiguratorDataItem('restoreCode', data.restoreCode);
			}
		});

		cbj(document).on('cbPageSwitchEnd', function() {
			if (getData().sessionPending === true) {
				starting = null;
				module.whenReady();
			}
		});

		if (!holdsForms) {
			holdsForms = true;
			document.addEventListener('submit', holdFormUntilStarted, true);
		}

		module.whenReady();

	},

	/**
	 * @returns {Promise<void>} Once the page's configuration is the visitor's: at once on a page that was drawn for
	 *          the visitor's session; on one drawn without a session, once it is started. Never rejects - a start
	 *          that failed leaves the safety net to the requests that follow.
	 */
	whenReady: function() {

		if (starting) {
			return starting;
		}

		if (getData().sessionPending !== true) {
			return Promise.resolve();
		}

		// Holds a place in the selection queue, so that answers, a link's configuration and the finish buttons wait
		starting = new Promise(function(resolve) {
			configurator.enqueueSelectionRequest(async function(finish) {
				try {
					await restore('start');
				}
				catch (e) {
					window.console?.warn?.('ConfigBox: the configuration could not be started under the visitor\'s session.', e);
				}
				finish();
				resolve();
			});
		});

		return starting;

	},

	/**
	 * The server said the page's configuration is not the visitor's (CART_POSITION_NOT_FOUND): starts it anew with
	 * the selections the page holds. Callers that find it at the same time share one restore.
	 *
	 * @returns {Promise<Object>} restoreConfiguration's answer; rejects when that failed as well
	 */
	recover: function() {
		setSessionMark(false);
		return restore('recover');
	},

	/**
	 * Draws the page again from the server's configuration - after a recovery that did not come from an answer
	 * being sent (that one is sent again, and its answer brings prices and the rest).
	 */
	redraw: function() {
		configurator.queueRequest(function() {
			configurator.switchPage(configurator.getPageId(), null, {quiet: true});
		});
	},

	/**
	 * @param {Object} response A configbox/server request() result, or a ConfigboxJsonResponse body
	 * @returns {boolean} Whether the server said the configuration is not the visitor's
	 */
	isLostConfiguration: function(response) {
		return response?.code === 'CART_POSITION_NOT_FOUND';
	},

	/**
	 * The page shows another configuration now, one the server made for this visitor (a link's: configbox/configurationlinks).
	 * Puts its id wherever the page keeps the old one, so that page switches, answers and the picture name the new one.
	 *
	 * @param {{cartPositionId: number, restoreCode: (string|undefined), configurationLinkCode: (string|undefined)}} answer
	 */
	usePosition: function(answer) {
		if (parseInt(answer?.cartPositionId) > 0) {
			usePosition(configurator.getCartPositionId(), answer);
		}
	},

	/**
	 * Runs fn while no other page of this site starts its configuration - for a platform's script that makes the
	 * configuration with a request of its own (configbox/m2 loads the configurator with getConfiguratorHtml).
	 */
	withSessionLock: withSessionLock,

	/**
	 * Like withSessionLock, but only while this browser has no session with the site yet (as far as it knows):
	 * a returning visitor's pages load side by side. Call noteSession() once fn's request was answered.
	 *
	 * @param {function(): Promise<*>} fn
	 * @returns {Promise<*>} fn's result
	 */
	withSessionLockForNewVisitor: function(fn) {
		return hasSessionMark() ? Promise.resolve().then(fn) : withSessionLock(fn);
	},

	/**
	 * Notes that this browser has a session with the site now - after a platform script's request that made or used
	 * one was answered (configbox/m2).
	 */
	noteSession: function() {
		setSessionMark(true);
	},

};

export default module;
