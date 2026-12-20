/**
 * @module configbox/loginModal
 *
 * Sign in without leaving the page - for an action that needs a signed-in customer halfway through
 * ("Add to a quote", or any endpoint answering LOGIN_REQUIRED). The modal holds the same sign-in card
 * as the sign-in page (user/getLoginForm renders views/user/tmpl/loginform.php), sent by
 * configbox/loginForm over XHR.
 *
 *     const signedIn = await loginModal.ensureLoggedIn();
 *     if (signedIn) { ...do the action again... }
 *
 * ensureLoggedIn() resolves true at once for somebody signed in already, true after a sign-in in the
 * modal, and false when the visitor closes it (X, Esc, Cancel, a click beside it). Calls made while the
 * modal is open share it.
 *
 * After a sign-in, what depends on the session is brought up to date without a reload: the host's
 * account control (the top bar's "Log in" becomes "Signed in as"), the platform's form tokens (the
 * platform starts a new session on sign-in), and listeners of the jQuery event `cbLogin` get the
 * answer's data. The page itself - a configuration in progress - stays as it is.
 *
 * configbox/server opens it on its own for a LOGIN_REQUIRED answer and sends the request again
 * (server.request, requestUrl, submitForm).
 */
define(['cbj', 'bootstrap', 'configbox/server', 'configbox/loginForm', 'configbox/dialogHost'], function(cbj, bootstrap, server, loginForm, dialogHost) {

	"use strict";

	/** The host's account control - what says "Log in" / "Signed in as" outside ConfigBox's views. */
	const SESSION_REGIONS = '.cbx-account-control, [data-cb-session-region]';

	/** @type {?Promise<boolean>} the modal that is open, shared by every caller while it is */
	let pending = null;

	/**
	 * Loads the card's stylesheet where the page has none (the cart, a page somebody signed out on).
	 * @returns {Promise<void>} Once it applies, or could not be loaded: the card is shown then, not before
	 */
	const ensureStylesheet = () => {
		const config = server.config;
		if (!config.urlSystemAssets) {
			return Promise.resolve();
		}
		const isCard = (link) => /\/css\/login(\.min)?\.css(\?|$)/.test(link.href);
		let link = Array.from(document.querySelectorAll('link[rel="stylesheet"]')).find(isCard);
		if (!link) {
			const suffix = config.useMinifiedCss ? '.min.css' : '.css';
			const buster = (config.useAssetsCacheBuster && config.cacheVar) ? '?' + config.cacheVar : '';
			link = server.insertStylesheet(config.urlSystemAssets + '/css/login' + suffix + buster);
		}
		if (link.sheet || link.dataset.failed) {
			return Promise.resolve();
		}
		return new Promise((resolve) => {
			link.addEventListener('load', () => resolve(), {once: true});
			link.addEventListener('error', () => {
				link.dataset.failed = '1';
				resolve();
			}, {once: true});
		});
	};

	/**
	 * Brings what depends on the session up to date after a sign-in.
	 * @param {Object} data loginUser's answer
	 */
	const refreshSession = async (data) => {

		// The platform's form tokens: same value, new name (Joomla's token is per session and user).
		const token = data.csrfToken || {};
		if (token.name) {
			document.querySelectorAll('input[type=hidden]').forEach((input) => {
				if (/^[0-9a-f]{32}$/.test(input.name) && input.value === '1' && input.name !== token.name) {
					input.name = token.name;
				}
			});
		}

		// The host's account control, taken from a light page of the new session.
		const regions = document.querySelectorAll(SESSION_REGIONS);
		if (regions.length !== 0 && data.refreshUrl) {
			try {
				const html = await (await fetch(data.refreshUrl, {credentials: 'same-origin'})).text();
				const fresh = new DOMParser().parseFromString(html, 'text/html').querySelectorAll(SESSION_REGIONS);
				regions.forEach((region, index) => {
					if (fresh[index]) {
						region.replaceWith(document.importNode(fresh[index], true));
					}
				});
			}
			catch (e) {
				// The old control stays until the next page; nothing else depends on it.
			}
		}

		cbj(document).trigger('cbLogin', [data]);
	};

	const module = {

		/**
		 * Brings what depends on the session up to date after a sign-in that happened elsewhere - the sign-in card in
		 * another dialog ("Save your cart"), or an account set up by a form: the host's account control, the form
		 * tokens, and `cbLogin` for its listeners.
		 * @param {Object} data An answer with csrfToken and refreshUrl (loginUser's, saveOrder's)
		 * @returns {Promise<void>}
		 */
		refreshSession: refreshSession,

		/** Loads the sign-in card's stylesheet where the page has none; resolves once it applies. */
		ensureStylesheet: ensureStylesheet,

		/**
		 * @param {Object=} options returnUrl: where the card's own links and a password reset lead back to;
		 *        onOpen: called once the dialog is there (the button that opened it stops being busy)
		 * @returns {Promise<boolean>} true when somebody is signed in afterwards
		 */
		ensureLoggedIn: function(options) {

			if (pending) {
				return pending;
			}

			pending = module.open(options || {}).finally(() => {
				pending = null;
			});

			return pending;
		},

		/**
		 * @param {Object} options
		 * @returns {Promise<boolean>}
		 */
		open: async function(options) {

			let response;

			try {
				response = await server.request('user', 'getLoginForm', {return_success: options.returnUrl || window.location.href});
			}
			catch (e) {
				return false;
			}

			if (!response.ok) {
				return false;
			}

			if (response.data.loggedIn === true) {
				return true;
			}

			await ensureStylesheet();

			const element = module.getShellHtml(response.data.html);
			const host = dialogHost.add(element);

			loginForm.initLoginForms();

			return new Promise((resolve) => {

				let signedIn = false;
				const modal = new bootstrap.Modal(element);

				element.addEventListener('cb-login-success', async (event) => {
					signedIn = true;
					await refreshSession(event.detail || {});
					modal.hide();
				});

				// Bootstrap 5 dispatches native events - jQuery's .on() does not hear them.
				element.addEventListener('shown.bs.modal', () => {
					element.querySelector('input[name=email]')?.focus();
				});

				element.addEventListener('hidden.bs.modal', () => {
					modal.dispose();
					host.remove();
					resolve(signedIn);
				});

				modal.show();
				options.onOpen?.();
			});
		},

		/**
		 * The modal around the card - its close button and title come from the card's own words.
		 * @param {String} cardHtml
		 * @returns {String}
		 */
		getShellHtml: function(cardHtml) {

			const shell = document.createElement('div');
			shell.className = 'modal fade cb-login-modal';
			shell.tabIndex = -1;
			shell.setAttribute('role', 'dialog');
			shell.setAttribute('aria-modal', 'true');
			shell.innerHTML = '<div class="modal-dialog modal-dialog-centered"><div class="modal-content"></div></div>';

			const content = shell.querySelector('.modal-content');
			content.innerHTML = cardHtml;

			const card = content.querySelector('.cb-login');
			const close = document.createElement('button');
			close.type = 'button';
			close.className = 'btn-close cb-login-modal-close';
			close.setAttribute('data-bs-dismiss', 'modal');
			close.setAttribute('aria-label', card?.dataset.closeLabel || 'Close');
			content.prepend(close);

			const title = content.querySelector('.cb-login-title[id]');
			if (title) {
				shell.setAttribute('aria-labelledby', title.id);
			}

			return shell;
		}

	};

	return module;

});
