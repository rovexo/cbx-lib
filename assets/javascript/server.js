/**
 * @module configbox/server
 */
define(['cbj', 'require'], function (cbj, localRequire) {
	"use strict";

	/**
	 * @exports configbox/server
	 */
	var server = {

		/**
		 * This data gets defined in PHP method ConfigboxViewHelper::getAmdLoaderJs
		 */
		config: {
			platformName: '',
			urlSystemAssets: '',
			urlCustomAssets: '',
			urlBase: '',
			urlTinyMceBase: '',
			languageCode: '',
			languageTag: '',
			decimalSymbol: '',
			thousandsSeparator: '',
			cacheVar: '',
			urlXhr: '',
			urlEndpointBase: '',
			useMinifiedJs: true,
			useMinifiedCss: true,
			useAssetsCacheBuster: true,
			requireCustomJs: true,
			requireCustomQuestionJs: true,
			formToken: '',
			consentRequired: false,
			tracking: null
		},

		/**
		 * THE FORM TOKEN. Every task that changes something answers only a POST that carries the
		 * session's form token (KenedoController::getRequestGuard(), docs/technical/com_configbox_kenedo_controller.md
		 * "Request guards"). This module sends it with every request it makes (the header
		 * X-CB-Form-Token, see the ajaxPrefilter at the end), puts it into the POST forms of the page
		 * (armForms()), and, when the server answers 403 FORM_TOKEN_INVALID with a newer token (the
		 * session ended while the page was open, or the page came from a full-page cache), takes that
		 * one and sends the request once more.
		 *
		 * @param {HTMLElement|Document} root
		 */
		armForms: function(root) {
			if (!root || typeof root.querySelectorAll !== 'function') {
				return;
			}
			root.querySelectorAll('form').forEach(function(form) {
				server.armForm(form);
			});
		},

		/**
		 * Puts the form token into one form, when it posts to this site and does not carry it yet.
		 *
		 * @param {HTMLFormElement} form
		 */
		armForm: function(form) {

			if (!(form instanceof HTMLFormElement) || !server.config.formToken) {
				return;
			}

			if (String(form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
				return;
			}

			let action;
			try {
				action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
			}
			catch (error) {
				return;
			}

			if (action.origin !== window.location.origin) {
				return;
			}

			const field = form.querySelector('input[name="cb_form_token"]');

			if (field) {
				field.value = server.config.formToken;
				return;
			}

			const input = document.createElement('input');
			input.type = 'hidden';
			input.name = 'cb_form_token';
			input.value = server.config.formToken;
			form.appendChild(input);
		},

		/**
		 * A 403 FORM_TOKEN_INVALID that brings the session's current token: take it and send the
		 * request once more. Anything else is passed through as it came.
		 *
		 * The new token is compared with the one the refused request CARRIED, not with the current
		 * one: the global ajaxComplete handler below may already have taken the new token over by the
		 * time this runs, and comparing with it would never resend.
		 *
		 * @param {CbResponse} result
		 * @param {function(): Promise<CbResponse>} again Sends the request again
		 * @param {String=} sentToken The token the refused request was sent with
		 * @returns {Promise<CbResponse>}
		 */
		retryWithFreshToken: async function(result, again, sentToken) {

			const meta = result?.problem?.meta ?? {};
			const carried = sentToken ?? server.config.formToken;

			if (result.status !== 403 || result.code !== 'FORM_TOKEN_INVALID' || typeof meta.formToken !== 'string'
				|| meta.formToken === '' || meta.formToken === carried) {
				return result;
			}

			server.config.formToken = meta.formToken;
			server.armForms(document);

			return again();
		},

		/**
		 * Whether a stylesheet URL is the store's custom.css (or custom.min.css, with or without a query string).
		 * @param {string} url
		 * @returns {boolean}
		 */
		isCustomCssUrl: function(url) {
			const base = new URL(server.config.urlCustomAssets + '/css/custom.', document.baseURI).href;
			return new URL(url, document.baseURI).href.indexOf(base) === 0;
		},

		/**
		 * Puts a stylesheet a view brings into the page - BEFORE THE STORE'S custom.css, so that custom.css stays the
		 * last word also for views injected later (KenedoPlatform::getUrlsWithCustomCssLast() does the same on the
		 * server). Without a custom.css on the page, after the last stylesheet of the head - or at the end of the
		 * body where the page has ConfigBox's stylesheets in the body (Magento): in the head the new one would stand
		 * before Bootstrap, which then wins over rules of the same strength.
		 * Every script that adds a view's stylesheet goes through here (main.js, kenedo.addStylesheet(), the dialogs).
		 *
		 * @param {string} url
		 * @returns {HTMLLinkElement} The new link, to listen for its load event
		 */
		insertStylesheet: function(url) {

			const link = document.createElement('link');
			link.rel = 'stylesheet';
			link.type = 'text/css';
			link.href = url;

			const sheets = [...document.querySelectorAll('link[rel="stylesheet"]')];
			const customCss = server.isCustomCssUrl(url) ? null : sheets.find((sheet) => server.isCustomCssUrl(sheet.href));

			if (customCss) {
				customCss.before(link);
			}
			else if (sheets.some((sheet) => document.body.contains(sheet) && sheet.href.includes('/bootstrap-namespaced.'))) {
				document.body.appendChild(link);
			}
			else {
				const lastInHead = sheets.filter((sheet) => sheet.parentNode === document.head).pop();
				if (lastInHead) {
					lastInHead.after(link);
				}
				else {
					document.head.appendChild(link);
				}
			}

			return link;
		},

		/**
		 * Builds the URL to call a given controller task. Uses the generic API endpoint
		 * (e.g. [host]/cbx-api/[controller]/[task] on Joomla with SEF on) when the platform
		 * provided a template in config.urlEndpointBase, and falls back to the plain XHR URL
		 * otherwise (controller/task then travel in the request data instead).
		 *
		 * @param {string} controller - CB controller name
		 * @param {string} task - CB controller task
		 * @returns {string}
		 */
		endpointUrl: function(controller, task) {

			if (server.config.urlEndpointBase) {
				return server.config.urlEndpointBase
					.replace(/__CONTROLLER__/g, encodeURIComponent(controller))
					.replace(/__TASK__/g, encodeURIComponent(task));
			}

			return server.config.urlXhr;
		},

		/**
		 *
		 * @param {string|jQuery} target - CSS selector or jQuery collection
		 * @param {string} controller - CB controller name
		 * @param {string} task - CB controller task
		 * @param {array|object=} data - POST data to send
		 * @param {function=} callback - Callback to send
		 */
		injectHtml: function(target, controller, task, data, callback) {

			var requestData = data || {};
			requestData.option = 'com_configbox';
			requestData.controller = controller;
			requestData.task = task;
			requestData.output_mode = 'view_only';

			var collection = (typeof target === 'string') ? cbj(target) : target;

			collection.load(server.endpointUrl(controller, task), requestData, function() {
				cbj(document).trigger('cbViewInjected');
				if (callback) {
					callback();
				}
			});
		},

		/**
		 * Fetches the HTML a controller task renders, and does nothing with it. Where it goes - and
		 * whether it is still wanted once it arrives - is up to the caller: kenedo.refreshList() drops
		 * an answer that a newer request of the same list has overtaken.
		 *
		 * @param {string} controller - CB controller name
		 * @param {string} task - CB controller task
		 * @param {object=} data - POST data to send
		 * @returns {jqXHR} Resolves with the HTML
		 * @see replaceHtml for fetching and swapping it in
		 */
		fetchHtml: function(controller, task, data) {

			const requestData = data || {};
			requestData.option = 'com_configbox';
			requestData.controller = controller;
			requestData.task = task;
			requestData.output_mode = 'view_only';

			return cbj.ajax({
				url: server.endpointUrl(controller, task),
				data: requestData,
				processData: true,
				dataType: 'html',
				type: 'post'
			});

		},

		replaceHtml: function(target, controller, task, data) {

			const collection = (typeof target === 'string') ? cbj(target) : target;

			return server.fetchHtml(controller, task, data)
				.done(function(html) {
					// A view may render something of its own outside its element - the card above a
					// company's form - which the answer brings again. Replacing one element with all
					// of it would pile that up with every refresh: when the answer contains the view
					// it replaces among other things, what is already on the page is taken out first.
					const fresh = cbj(cbj.parseHTML(String(html), document, true));
					const viewClass = (collection.length === 1) ? String(collection.attr('class') || '').split(/\s+/).find((name) => name.indexOf('view-') === 0) : '';

					if (viewClass && fresh.filter('.' + viewClass).length === 1) {
						fresh.not('.' + viewClass).each(function() {
							const extra = cbj(this);
							const own = String(extra.attr('class') || '').split(/\s+/)[0];
							if (own) {
								collection.siblings('.' + own).remove();
							}
						});
					}

					collection.replaceWith(fresh);
					cbj(document).trigger('cbViewInjected');
				});

		},

		/**
		 * DOCUMENTED FOR DEVELOPERS in docs/technical/com_configbox_frontend_requests.md — the migration
		 * guide from makeRequest() to request(). It reproduces the CbResponse field table below, the two
		 * response shapes, and worked before/after examples. If you change normaliseResponse(), request(),
		 * requestUrl(), submitForm() or this typedef, update that guide IN THE SAME COMMIT: people trust a
		 * migration guide, so a stale one is worse than none.
		 *
		 * @typedef {Object} CbResponse
		 * @property {boolean}  ok       Did it work? Mirrors "HTTP status below 400" and nothing else.
		 * @property {number}   status   The HTTP status.
		 * @property {Object}   data     Payload of a 2xx, or {} — never null, so callers need no guard.
		 * @property {Object}   meta     Cross-cutting info of a 2xx (e.g. meta.feedback), or {}.
		 * @property {?Object}  problem  The RFC 9457 problem body of a failure, or null.
		 * @property {String[]} errors   Human-readable failure messages, ready to display. [] when ok.
		 * @property {String[]} messages Human-readable success messages, ready to display.
		 * @property {Array}    validationIssues Field-level problems, each {field, code, message}. [] when ok.
		 * @property {String}   code     Stable machine error code (e.g. RECORD_IN_USE), '' when ok.
		 * @property {String}   raw      The unparsed body, for diagnostics.
		 */

		/**
		 * Turns any endpoint response into a CbResponse.
		 *
		 * THE point of the choke point: exactly one place in the product understands what a ConfigBox
		 * endpoint can answer. Callers read `ok`, `data`, `errors` and never parse anything.
		 *
		 * Two shapes are alive during the API migration and both are handled here:
		 *   - migrated  the status is the outcome; 2xx is {data, meta}, 4xx/5xx is RFC 9457 problem
		 *               details whose `errors` are {code, message} objects
		 *   - legacy    always 200 with ConfigboxJsonResponse's {success, errors, messages}, errors
		 *               being plain strings
		 *
		 * Never reads `success` to decide the outcome — on a migrated endpoint the field is gone, and
		 * treating a missing field as false is how a refusal becomes a silent wrong action.
		 *
		 * @param {number} status
		 * @param {string} rawText
		 * @returns {CbResponse}
		 */
		normaliseResponse: function(status, rawText) {

			let body = null;

			try {
				body = JSON.parse(rawText);
			}
			catch (e) {
				body = null;
			}

			const result = {
				ok: status < 400,
				status: status,
				data: {},
				meta: {},
				problem: null,
				errors: [],
				messages: [],
				validationIssues: [],
				code: '',
				raw: rawText
			};

			if (body === null || typeof body !== 'object') {
				if (!result.ok) {
					result.errors.push('The server returned an unreadable response (HTTP ' + status + ').');
				}
				return result;
			}

			// Migrated endpoint, failure: RFC 9457 problem details.
			if (!result.ok) {

				result.problem = body;
				result.code = body.code || '';
				result.validationIssues = body.validationIssues || [];

				cbj.each(body.errors || [], function(i, entry) {
					result.errors.push((entry && entry.message) ? entry.message : String(entry));
				});

				if (result.errors.length === 0) {
					result.errors.push(body.detail || ('Request failed (HTTP ' + status + ').'));
				}

				// A page whose session ended under it - a logout in another tab, an expired session
				// - gets LOGIN_REQUIRED from every task on a store that configures for signed-in
				// customers only. An answer that offers the sign-in modal (meta.loginModal, see
				// ConfigboxLoginHelper::getLoginRequiredResponse()) is handled by request(),
				// requestUrl() and submitForm(): modal, then the same request again. One that does
				// not can only be acted on by going where the server says: the sign-in page, with
				// the page the request came from as the way back. The navigation simply wins.
				if (status === 403 && body.code === 'LOGIN_REQUIRED' && body.meta && body.meta.loginModal !== true && typeof body.meta.loginUrl === 'string' && body.meta.loginUrl !== '') {
					window.location.assign(body.meta.loginUrl);
				}

				return result;
			}

			// Migrated endpoint, success: {data, meta}.
			if (typeof body.data !== 'undefined' && typeof body.success === 'undefined') {

				result.data = body.data || {};
				result.meta = body.meta || {};

				if (result.meta.feedback) {
					result.messages.push(result.meta.feedback);
				}

				// Saved, but not all of it as entered (KenedoModel::addStoreNotice()). Plain text, while
				// messages are shown as HTML.
				cbj.each(result.meta.notices || [], function(i, notice) {
					result.messages.push(cbj('<i>').text(notice).html());
				});

				return result;
			}

			// Not migrated: ConfigboxJsonResponse. `success` is the outcome here, because on THIS shape
			// it genuinely is one.
			result.ok = (body.success !== false);
			result.data = (body.data && typeof body.data === 'object') ? body.data : {};
			result.errors = body.errors || [];
			result.messages = body.messages || [];
			result.validationIssues = body.validationIssues || [];

			if (result.ok === false && result.errors.length === 0 && body.feedback) {
				result.errors.push(body.feedback);
			}
			if (result.ok === true && result.messages.length === 0 && body.feedback) {
				result.messages.push(body.feedback);
			}

			return result;
		},

		/**
		 * Calls a controller task and resolves with a CbResponse.
		 *
		 * Resolves for every HTTP status — a 409 is an answer, not a lost request — and rejects only
		 * when the request never completed (network down, request aborted). That is what lets a caller
		 * write `const res = await server.request(...)` and branch on `res.ok` instead of splitting its
		 * logic across .done()/.fail().
		 *
		 * @param {String} controller
		 * @param {String} task
		 * @param {Object=} data Extra request parameters.
		 * @returns {Promise<CbResponse>}
		 */
		request: async function(controller, task, data) {
			const send = () => server.sendRequest(controller, task, data);
			const sentToken = server.config.formToken;
			const result = await server.retryWithFreshToken(await send(), send, sentToken);
			return server.handleLoginRequired(result, send);
		},

		/**
		 * request() without the sign-in modal: one request, one answer.
		 *
		 * @param {String} controller
		 * @param {String} task
		 * @param {Object=} data
		 * @returns {Promise<CbResponse>}
		 */
		sendRequest: function(controller, task, data) {

			return new Promise(function(resolve, reject) {

				const requestData = cbj.extend({
					lang: server.config.languageCode,
					option: 'com_configbox',
					controller: controller,
					task: task,
					output_mode: 'view_only'
				}, data || {});

				cbj.ajax({
					url: server.endpointUrl(controller, task),
					data: requestData,
					dataType: 'text',
					type: 'post'
				})
					.done(function(text, textStatus, jqXhr) {
						resolve(server.normaliseResponse(jqXhr.status, text));
					})
					.fail(function(jqXhr, textStatus) {
						// status 0 means the request never reached us at all.
						if (!jqXhr || jqXhr.status === 0) {
							reject(new Error('The request to ' + controller + '/' + task + ' could not be sent (' + textStatus + ').'));
							return;
						}
						resolve(server.normaliseResponse(jqXhr.status, jqXhr.responseText));
					});

			});

		},

		/**
		 * Calls an endpoint URL that has already been built, and resolves with a CbResponse.
		 *
		 * request() is the normal way in - it builds the URL from a controller and task. This exists for
		 * the callers that are handed a finished URL by the server, where rebuilding it client-side
		 * would mean duplicating the host's SEF routing: the quick-edit toolbar's buttons are the case.
		 *
		 * @param {String} url
		 * @param {Object=} data Extra request parameters.
		 * @returns {Promise<CbResponse>}
		 */
		requestUrl: async function(url, data) {
			const send = () => server.sendRequestUrl(url, data);
			const sentToken = server.config.formToken;
			const result = await server.retryWithFreshToken(await send(), send, sentToken);
			return server.handleLoginRequired(result, send);
		},

		/**
		 * requestUrl() without the sign-in modal.
		 *
		 * @param {String} url
		 * @param {Object=} data
		 * @returns {Promise<CbResponse>}
		 */
		sendRequestUrl: function(url, data) {

			return new Promise(function(resolve, reject) {

				cbj.ajax({
					url: url,
					data: data || {},
					dataType: 'text',
					type: 'post'
				})
					.done(function(text, textStatus, jqXhr) {
						resolve(server.normaliseResponse(jqXhr.status, text));
					})
					.fail(function(jqXhr, textStatus) {
						if (!jqXhr || jqXhr.status === 0) {
							reject(new Error('The request could not be sent (' + textStatus + ').'));
							return;
						}
						resolve(server.normaliseResponse(jqXhr.status, jqXhr.responseText));
					});

			});

		},

		/**
		 * Submits a Kenedo detail form and resolves with a CbResponse.
		 *
		 * Separate from request() because a detail form is a real multipart form with file inputs; it is
		 * posted as FormData to the form's own action rather than rebuilt from parameters.
		 *
		 * @param {HTMLFormElement} formElement
		 * @param {Object=} extraData Fields to set/override before posting, e.g. {task: 'apply'}.
		 * @returns {Promise<CbResponse>}
		 */
		submitForm: async function(formElement, extraData) {
			const send = () => server.sendForm(formElement, extraData);
			const sentToken = server.config.formToken;
			const result = await server.retryWithFreshToken(await send(), send, sentToken);
			return server.handleLoginRequired(result, send);
		},

		/**
		 * LOGIN_REQUIRED, the kind that offers the sign-in modal: the modal (configbox/loginModal),
		 * then - signed in - the same request once more, so the action the visitor started completes
		 * without them starting it again. Closed without signing in: the refusal, as it came.
		 *
		 * Loaded on demand: the modal module needs this one, so it cannot be a dependency of it.
		 *
		 * @param {CbResponse} result
		 * @param {function(): Promise<CbResponse>} again Sends the request again
		 * @returns {Promise<CbResponse>}
		 */
		handleLoginRequired: async function(result, again) {

			const meta = (result.problem && result.problem.meta) ? result.problem.meta : {};

			if (result.status !== 403 || result.code !== 'LOGIN_REQUIRED' || meta.loginModal !== true) {
				return result;
			}

			const loginModal = await new Promise((resolve) => {
				localRequire(['configbox/loginModal'], resolve, () => resolve(null));
			});

			if (!loginModal) {
				if (typeof meta.loginUrl === 'string' && meta.loginUrl !== '') {
					window.location.assign(meta.loginUrl);
				}
				return result;
			}

			const signedIn = await loginModal.ensureLoggedIn();

			return signedIn ? again() : result;
		},

		/**
		 * submitForm() without the sign-in modal.
		 *
		 * @param {HTMLFormElement} formElement
		 * @param {Object=} extraData
		 * @returns {Promise<CbResponse>}
		 */
		sendForm: function(formElement, extraData) {

			return new Promise(function(resolve, reject) {

				const payload = new FormData(formElement);

				cbj.each(extraData || {}, function(key, value) {
					payload.set(key, value);
				});

				const xhr = new XMLHttpRequest();

				// onload fires for every status, including 4xx - which is exactly what we want, because
				// a 422 carries the validation messages we need to show.
				xhr.onload = function() {
					resolve(server.normaliseResponse(xhr.status, xhr.responseText));
				};

				xhr.onerror = function() {
					reject(new Error('The form could not be submitted.'));
				};

				xhr.open('post', formElement.action, true);
				// What jQuery's ajax() sends on its own, and what this raw XHR has to say itself: Magento
				// accepts the form key a full-page-cached page carries only on a request marked as XHR;
				// without the header it refuses the post ("Invalid Form Key") and answers with a redirect.
				xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
				if (server.config.formToken) {
					xhr.setRequestHeader('X-CB-Form-Token', server.config.formToken);
				}
				xhr.send(payload);

			});

		},

		/**
		 * Makes an http request to configbox and gives you jQuery's jqXHR to chain a done, fail and always call.
		 * Your backend method must return a JSON string.
		 *
		 * @param {string} controller - Name of the controller to receive the call
		 * @param {string} task - Task name within given controller
		 * @param {array|object} data - Can contain File objects for file uploads
		 * DEPRECATED for new code — use request(), which resolves with a normalised CbResponse instead of
		 * leaving each caller to work out whether a 200 meant success. The one case this still covers that
		 * request() does not is File/FileList upload outside a Kenedo form. Callers are being migrated; see
		 * docs/technical/com_configbox_frontend_requests.md, and update it if this function changes.
		 *
		 * @returns {jqXHR}
		 */
		makeRequest: function(controller, task, data) {

			if (typeof(controller) !== 'string' || typeof(task) !== 'string') {
				throw('1st and 2nd parameter needs to be a string');
			}

			if (typeof(data) !== 'undefined' && typeof(data) !== 'object') {
				throw('3rd parameter needs to be a flat array or object consisting of strings');
			}

			// See if there is File data
			var hasFiles = false;

			if (typeof(data) !== 'undefined') {
				cbj.each(data, function(key, value) {
					if (value instanceof File) {
						hasFiles = true;
					}
					if (value instanceof FileList) {
						hasFiles = true;
					}
				});
			}

			var requestData;

			if (hasFiles === true) {

				// If we got files, use FormData and override some things in the AJAX call
				requestData = new FormData();

				requestData.append('lang', server.config.languageCode);
				requestData.append('option', 'com_configbox');
				requestData.append('controller', controller);
				requestData.append('task', task);
				requestData.append('output_mode', 'view_only');

				cbj.each(data, function(key, value) {
					if (value instanceof FileList) {
						requestData.append(key, value[0]);
					}
					else {
						requestData.append(key, value);
					}
				});

				return cbj.ajax({
					url: server.endpointUrl(controller, task),
					data: requestData,
					processData: false,
					contentType: false,
					dataType: 'json',
					type: 'post'
				});

			}
			else {

				// Otherwise, make the call in the regular way
				requestData = {
					lang: server.config.languageCode,
					option: 'com_configbox',
					controller: controller,
					task: task,
					output_mode: 'view_only'
				};

				// Mix in the data
				if (typeof(data) !== 'undefined') {
					cbj.each(data, function(i, item) {
						requestData[i] = item;
					});
				}

				return cbj.ajax({
					url: server.endpointUrl(controller, task),
					data: requestData,
					dataType: 'json',
					type: 'post'
				});

			}

		},

		/**
		 * Evaluates a ConfigBox calculation against a cart position's live configuration and
		 * resolves with the calculated number.
		 *
		 * General-purpose async read: given a calculation id and the current cart position, it
		 * returns what that calculation currently evaluates to. Pass `selections` to overlay
		 * in-progress, not-yet-stored values (e.g. a size the customer just typed) so the result
		 * reflects them — the case a custom question's live recommendation needs.
		 *
		 * The server validates that the position belongs to the user and that the calculation
		 * belongs to that position's product (see ConfigboxControllerConfiguratorpage::getCalculationResult).
		 *
		 * @param {number} calculationId - the #__configbox_calculations id to evaluate
		 * @param {number} cartPositionId - the cart position whose configuration to evaluate against
		 * @param {object=} options - optional extras
		 * @param {object=} options.selections - {questionId: selectionString} overlaid as simulated selections
		 * @param {number=} options.regardingQuestionId - "regarding" question for relative calc terms
		 * @returns {Promise<number>} resolves with the calculated number; rejects with an Error on failure
		 */
		getCalculationResult: function (calculationId, cartPositionId, options) {

			options = options || {};

			var data = {
				calculationId: calculationId,
				cartPositionId: cartPositionId
			};

			if (options.regardingQuestionId) {
				data.regardingQuestionId = options.regardingQuestionId;
			}

			if (options.selections) {
				data.selections = JSON.stringify(options.selections);
			}

			// Migrated to the choke point (contract §8.1): the endpoint answers {data, meta} on 2xx
			// and problem details on a refusal, so there is no `success` to test and the raw
			// makeRequest() branch on it is gone. request() resolves for EVERY status - a 400 is an
			// answer, not a lost request - and normaliseResponse() has already turned either shape
			// into `ok` / `data` / `errors`, so nothing here parses a body.
			return new Promise(function (resolve, reject) {
				server.request('configuratorpage', 'getCalculationResult', data)
					.then(function (response) {

						if (!response.ok) {
							reject(new Error(response.errors.length ? response.errors[0] : 'Calculation failed.'));
							return;
						}

						const result = response.data.result;

						if (result === undefined || result === null) {
							reject(new Error('Calculation failed.'));
							return;
						}

						resolve(Number(result));
					})
					.catch(function (error) {
						reject(error instanceof Error ? error : new Error('Request for calculation result failed.'));
					});
			});

		},

		checkoutCart: function(cartId) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'cart',
				task: 'checkoutCart',
				output_mode: 'view_only',
				cartId: cartId
			};

			return cbj.ajax({
				url: server.endpointUrl('cart', 'checkoutCart'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		/**
		 * Sets a cart line's quantity.
		 *
		 * Resolves with a CbResponse whose `data` carries the updated line and the cart's new totals,
		 * so a caller that wants to re-render prices already has them.
		 *
		 * @param {number} cartPositionId
		 * @param {number} quantity
		 * @returns {Promise<CbResponse>}
		 */
		updateCartPositionQuantity: function(cartPositionId, quantity) {

			return server.request('cart', 'setCartPositionQuantity', {
				cart_position_id: cartPositionId,
				quantity: quantity
			});

		},

		/**
		 * Submits the payment method ID for the current order
		 *
		 * @param {int} id
		 * @returns {xhr}
		 */
		setPaymentOption: function (id) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'checkout',
				task: 'storePaymentOption',
				output_mode: 'view_only',
				id: id
			};

			return cbj.ajax({
				url: server.endpointUrl('checkout', 'storePaymentOption'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		/**
		 * Submits the delivery method ID for the current order
		 *
		 * @param {int} id
		 * @returns {xhr}
		 */
		setDeliveryOption: function (id) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'checkout',
				task: 'storeDeliveryOption',
				output_mode: 'view_only',
				id: id
			};

			return cbj.ajax({
				url: server.endpointUrl('checkout', 'storeDeliveryOption'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		/**
		 * @param {Object} [agreements] The ticked agreements: {agreement_terms: 1, agreement_rp: 1} - checked on the server
		 */
		placeOrder: function (agreements) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'checkout',
				task: 'placeOrder',
				output_mode: 'view_only'
			};

			Object.assign(requestData, agreements || {});

			return cbj.ajax({
				url: server.endpointUrl('checkout', 'placeOrder'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		/**
		 *
		 * @param {Number} cartId
		 * @returns {jqXHR}
		 */
		prepareQuote: function (cartId) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'rfq',
				task: 'createQuotation',
				output_mode: 'view_only',
				cartId: cartId
			};

			return cbj.ajax({
				url: server.endpointUrl('rfq', 'createQuotation'),
				data: requestData,
				dataType: 'json',
				type: 'get'
			});

		},

		requestLogin: function (username, password) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'user',
				task: 'loginUser',
				output_mode: 'view_only',
				username: username,
				password: password
			};

			// Through the choke point: loginUser answers with the envelope now (401 on a bad password),
			// and request() resolves for every status so the caller reads `ok` rather than splitting
			// across done/fail.
			return server.request('user', 'loginUser', requestData);

		},

		requestLogout: function () {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'user',
				task: 'logoutUser',
				output_mode: 'view_only',
			};

			return cbj.ajax({
				url: server.endpointUrl('user', 'logoutUser'),
				data: requestData,
				dataType: 'json',
				type: 'post',
				context: cbj(this)
			});

		},

		requestPasswordChangeVerificationCode: function (email) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'user',
				task: 'sendPasswordChangeVerificationCode',
				output_mode: 'view_only',
				email: email
			};

			// Do the request, pass it back
			return cbj.ajax({
				url: server.endpointUrl('user', 'sendPasswordChangeVerificationCode'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		requestPasswordChange: function (code, password, loginUser) {

			var requestData = {
				lang: server.config.languageCode,
				option: 'com_configbox',
				controller: 'user',
				task: 'changePasswordWithCode',
				output_mode: 'view_only',
				code: code,
				password: password,
				login: (loginUser === true) ? '1' : '0'
			};

			// Do the request, pass it back
			return cbj.ajax({
				url: server.endpointUrl('user', 'changePasswordWithCode'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		},

		storeOrderAddress: function (customerData) {

			var requestData = customerData;

			requestData.option = 'com_configbox';
			requestData.controller = 'checkout';
			requestData.task = 'storeOrderAddress';
			requestData.output_mode = 'view_only';
			requestData.lang = server.config.languageCode;

			// Do the request, pass it back
			return cbj.ajax({
				url: server.endpointUrl('checkout', 'storeOrderAddress'),
				data: requestData,
				dataType: 'json',
				type: 'post'
			});

		}

	};

	server.api = {
		makeRequest: function(controller, task, data) {
			window.console.log('Go use makeRequest instead of api.makeRequest');
			return server.makeRequest(controller, task, data);
		}
	};


	// Read the configuration and put it in the config
	if (document.getElementById('cb-require-tag')) {
		server.config = JSON.parse(document.getElementById('cb-require-tag').dataset.appConfig);
	}
	else if(document.getElementById('cb-main-file-tag')) {
		server.config = JSON.parse(document.getElementById('cb-main-file-tag').dataset.appConfig);
	}

	// Every request this page's ConfigBox scripts send through cbj to this site carries the form token
	// (see armForms()). cbj is ConfigBox's own jQuery, so the host's requests are not touched; a GET
	// changes nothing and does not need it.
	cbj.ajaxPrefilter(function(options, originalOptions, jqXhr) {
		if (!options.crossDomain && String(options.type || 'GET').toUpperCase() !== 'GET' && server.config.formToken) {
			jqXhr.setRequestHeader('X-CB-Form-Token', server.config.formToken);
		}
	});

	// A 403 FORM_TOKEN_INVALID carries the session's current token in meta.formToken. request(),
	// requestUrl() and submitForm() resend at once with it (retryWithFreshToken()); the other cbj calls
	// (makeRequest() and the checkout helpers) do not, so take it here as well - the next try then
	// carries a valid token instead of failing the same way again (a page from a full-page cache).
	cbj(document).ajaxComplete(function(event, jqXhr) {
		if (!jqXhr || jqXhr.status !== 403 || typeof jqXhr.responseText !== 'string') {
			return;
		}
		let problem = null;
		try {
			problem = JSON.parse(jqXhr.responseText);
		}
		catch (error) {
			return;
		}
		const token = problem?.meta?.formToken;
		if (problem?.code === 'FORM_TOKEN_INVALID' && typeof token === 'string' && token !== '' && token !== server.config.formToken) {
			server.config.formToken = token;
			server.armForms(document);
		}
	});

	return server;

});