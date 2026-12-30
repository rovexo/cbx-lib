/**
 * @module configbox/loginForm
 *
 * The sign-in card (views/user/tmpl/loginform.php), wherever it stands: on the sign-in page and in
 * the sign-in modal (configbox/loginModal). One handler for both, bound to the document:
 *
 *  - Sign in: sends the form to the loginUser task over XHR (server.submitForm), with a busy button.
 *    Field problems come back as validationIssues and go next to their field (configbox/formissues).
 *    On success the page goes where the answer says (`data.redirect`, checked by the server); in the
 *    modal, and in "Your details" of a checkout (configbox/guestdetails), the card dispatches the native
 *    event `cb-login-success` (detail: the answer's data) and what is around it takes it from there.
 *  - The eye shows and hides the password.
 *  - "Forgot your password?": ConfigBox's code-by-e-mail flow (user/sendPasswordChangeVerificationCode,
 *    user/changePasswordWithCode), which signs the customer in at the end.
 *  - The second step, when the account has one (the answer carries `secondStep.methods`): the panel
 *    asks for a code of the authenticator app, a backup code or the passkey (user/verifySecondStep),
 *    or hands over to the platform's own page (user/continueSecondStepElsewhere).
 *  - "Sign in with a passkey": the e-mail address, then the browser's passkey (user/getPasskeySignInOptions,
 *    user/signInWithPasskey) - no password.
 *
 * A card in a section of another form ("Your details" of the checkout, views/commerce2guestdetails) cannot hold forms:
 * its forms stand after the page's form and are empty, and the card's fields name them with form="<id>". Each part of
 * the card that holds such fields carries data-form-part="<the form's id>" and the class the form would have
 * (.cb-login-form, .cb-login-second-form, ...), so the same handlers work on both.
 *
 * Events, native and bubbling, dispatched on the card (.cb-login):
 *  - `cb-login-success` - signed in, where something around the card decides what comes next (detail: the answer's data)
 *  - `cb-login-panel` - the card shows another panel (detail: {panel: 'signin' | 'second' | 'recover', method}), for
 *    a page that names the step somewhere else, such as the title of "Your details"
 *
 * On a wrong password a form with data-msg-password-again says the server's sentence in its summary, and marks the
 * password, emptied, with that text.
 */
import cbj from 'cbj';
import server from 'configbox/server';
import formIssues from 'configbox/formissues';
import passkeys from 'configbox/passkeys';

/** @returns {HTMLElement} where a form's fields stand: the form, or the part of a card that names it (data-form-part) */
const getPart = (form) => (form.id && document.querySelector(`[data-form-part="${CSS.escape(form.id)}"]`)) || form;

/** @returns {HTMLFormElement|null} the card's sign-in form, also where its fields only name it */
const getLoginForm = (card) => {
	const part = card?.querySelector('.cb-login-form') ?? null;
	return (part === null || part instanceof HTMLFormElement) ? part : document.getElementById(part.dataset.formPart);
};

/** @returns {HTMLElement|null} the card's wrapper */
const getCard = (element) => (element instanceof HTMLFormElement ? getPart(element) : element).closest('.cb-login');

/**
 * Shows one of the card's panels and says so (`cb-login-panel`).
 * @param {HTMLElement} card
 * @param {string} name signin | second | recover
 * @param {string} [method] the second step's way, for 'second'
 */
const showPanel = (card, name, method) => {
	['signin', 'second', 'recover'].forEach((panel) => {
		const element = card.querySelector(`.cb-login-panel--${panel}`);
		if (element) {
			element.hidden = (panel !== name);
		}
	});
	card.dispatchEvent(new CustomEvent('cb-login-panel', {bubbles: true, detail: {panel: name, method: method ?? ''}}));
};

/** @returns {boolean} Whether something around the card decides what comes after the sign-in (the modal, configbox/guestdetails) */
const isHosted = (card) => card !== null && card.matches('.cb-login--modal, .cb-login--inplace');

/**
 * Busy state of a submit button: disabled, spinner, "Signing in...".
 * @param {HTMLButtonElement} button
 * @param {boolean} busy
 */
const setBusy = (button, busy) => {
	if (!button) {
		return;
	}
	const label = button.querySelector('.cb-login-submit-label');
	const spinner = button.querySelector('.cb-login-spinner');
	if (label && !button.dataset.idleLabel) {
		button.dataset.idleLabel = label.textContent;
	}
	button.disabled = busy;
	button.setAttribute('aria-busy', busy ? 'true' : 'false');
	if (spinner) {
		spinner.hidden = !busy;
	}
	if (label) {
		label.textContent = (busy && button.dataset.busyLabel) ? button.dataset.busyLabel : button.dataset.idleLabel;
	}
};

/** @returns {Object<string, string>} validationIssues as formissues takes them: field => message */
const toIssueMap = (validationIssues) => {
	const issues = {};
	(validationIssues || []).forEach((issue) => {
		if (issue && issue.field && !issues[issue.field]) {
			issues[issue.field] = issue.message;
		}
	});
	return issues;
};

/** Says what went wrong in a recover step's alert. */
const showRecoverError = (form, message) => {
	const box = form.querySelector('.cb-login-recover-error');
	if (box) {
		box.textContent = message;
		box.hidden = (message === '');
	}
};

/**
 * Reads one of the legacy JSON answers of the password recovery tasks.
 * @returns {{ok: boolean, errors: Array<{fieldName: string, message: string}>, message: string}}
 */
const readLegacy = (response) => {
	let body = {};
	try {
		body = JSON.parse(response.raw) || {};
	}
	catch (e) {
		body = {};
	}
	const errors = Array.isArray(body.errors) ? body.errors.filter((error) => error && typeof error === 'object') : [];
	return {
		ok: response.ok && body.success !== false,
		secondStep: body.secondStep || null,
		errors: errors,
		message: body.errorMessage || errors.map((error) => error.message).join(' ') || response.errors.join(' ')
	};
};

const module = {

	/** Once per page: the handlers, bound to the document so the modal's card is covered too. */
	initLoginForms: function() {

		if (document.documentElement.dataset.cbLoginFormsBound === '1') {
			module.watchForms();
			return;
		}
		document.documentElement.dataset.cbLoginFormsBound = '1';

		Object.entries(module.getSubmitHandlers()).forEach(([selector, handler]) => cbj(document).on('submit', selector, handler));
		cbj(document).on('click', '.cb-login-reveal', module.onReveal);
		cbj(document).on('click', '.cb-login-forgot', module.onForgot);
		cbj(document).on('click', '.cb-login-back', module.onBack);
		cbj(document).on('click', '.cb-login-second-switch', module.onSecondSwitch);
		cbj(document).on('click', '.cb-login-second-passkey', module.onSecondPasskey);
		cbj(document).on('click', '.cb-login-second-elsewhere, .cb-login-second-continue', module.onSecondElsewhere);
		cbj(document).on('click', '.cb-login-second-back', module.onSecondBack);
		cbj(document).on('click', '.cb-login-passkey', module.onPasskeySignIn);

		module.watchForms();
	},

	/** @returns {Object<string, function>} What the card's forms do, by selector */
	getSubmitHandlers: function() {
		return {
			'.cb-login-form': module.onSubmitLogin,
			'.cb-login-recover-request': module.onRecoverRequest,
			'.cb-login-recover-change': module.onRecoverChange,
			'.cb-login-second-form': module.onSecondSubmit,
			'.cb-login-help-form': module.onAskForHelp,
		};
	},

	/**
	 * A card in place sits in a form of the page. Browsers end a submit at the outer form, the document never
	 * hears of it and the form would be sent the plain way, so such a card hears its own.
	 */
	watchCardsInPlace: function() {
		document.querySelectorAll('.cb-login--inplace:not([data-submit-bound])').forEach((card) => {
			card.dataset.submitBound = '1';
			Object.entries(module.getSubmitHandlers()).forEach(([selector, handler]) => {
				cbj(card).on('submit', selector, function(event) {
					event.stopPropagation();
					handler.call(this, event);
				});
			});
		});
	},

	/** Lets formissues check the forms on the page before they are sent (required, e-mail). */
	watchForms: function() {
		module.watchCardsInPlace();
		document.querySelectorAll('.cb-login-form[data-form-issues]').forEach((form) => formIssues.watch(form));
	},

	/**
	 * @param {Event} event
	 * @returns {Promise<void>}
	 */
	onSubmitLogin: async function(event) {

		event.preventDefault();

		const form = this;
		const button = getPart(form).querySelector('.cb-login-submit');

		if (button && button.disabled) {
			return;
		}

		formIssues.clear(form);
		setBusy(button, true);

		let response;

		try {
			response = await server.submitForm(form);
		}
		catch (e) {
			setBusy(button, false);
			formIssues.show(form, null, e.message);
			return;
		}

		if (!response.ok) {
			setBusy(button, false);
			if (response.code === 'LOGIN_FAILED' && form.dataset.msgPasswordAgain) {
				module.sayPasswordWrong(form, response.errors.join(' '));
				return;
			}
			formIssues.show(form, toIssueMap(response.validationIssues), response.errors.join(' '));
			return;
		}

		if (response.data.secondStep) {
			setBusy(button, false);
			module.showSecondStep(getCard(form), response.data.secondStep.methods || []);
			return;
		}

		module.finishSignIn(getCard(form), response.data);
	},

	/**
	 * A wrong password: the server's sentence in the card's summary, the password emptied and marked "Enter your
	 * password again".
	 * @param {HTMLFormElement} form
	 * @param {string} message
	 */
	sayPasswordWrong: function(form, message) {
		const part = getPart(form);
		const password = part.querySelector('input[name=password]');
		if (password) {
			password.value = '';
			// Emptied by us, not by the visitor: leaving it must not turn "Enter your password again" into "Fill in
			// this field" (configbox/formissues checks a field that was typed in as it is left)
			delete password.dataset.formIssuesTouched;
		}
		formIssues.show(form, {password: form.dataset.msgPasswordAgain});
		const summary = part.querySelector('[data-form-issues-summary]');
		if (summary) {
			summary.textContent = message;
			summary.hidden = (message === '');
		}
	},

	/**
	 * Signed in: the page goes where the answer says; in the modal the card tells the modal - unless
	 * the store wants the account security set up first, then the page goes there either way. Within a checkout or
	 * a quote request only a store that requires it sends people away: a recommendation waits for the next sign-in.
	 * @param {HTMLElement} card
	 * @param {Object} data The answer's data
	 */
	finishSignIn: function(card, data) {

		const isInPlace = card !== null && card.matches('.cb-login--inplace');
		const staysHere = !data.securityPrompt || (isInPlace && data.securityPrompt !== 'required');

		if (isHosted(card) && staysHere) {
			// The modal decides what comes next; the button stays busy until it has.
			card.dispatchEvent(new CustomEvent('cb-login-success', {bubbles: true, detail: data}));
			return;
		}

		// The button stays busy: the page is on its way.
		window.location.href = data.redirect || window.location.href;
	},

	/** @returns {string} Where the sign-in should go afterwards, as the sign-in form carries it */
	getReturnUrl: function(card) {
		return card.querySelector('.cb-login-form input[name=return_success]')?.value ?? '';
	},

	/**
	 * The second step's panel, with the ways this account has.
	 * @param {HTMLElement} card
	 * @param {string[]} methods Of authenticator, backup_code, passkey, elsewhere
	 */
	showSecondStep: function(card, methods) {
		const panel = card.querySelector('.cb-login-panel--second');
		panel.dataset.methods = methods.join(' ');
		// Who signs in, where the card shows it
		const account = panel.querySelector('.cb-login-second-account-name');
		if (account) {
			account.textContent = card.querySelector('.cb-login-form input[name=email]')?.value.trim() ?? '';
		}
		const usable = methods.filter((method) => method !== 'passkey' || passkeys.isSupported());
		// An account whose only factors the platform's own page checks starts there, not at a code field it has no use for
		// None at all: the sign-in was reset, and the link in the e-mail is the way on
		const first = ['authenticator', 'passkey', 'backup_code', 'elsewhere'].find((method) => usable.includes(method)) ?? (methods.length ? 'authenticator' : 'link');
		const help = panel.querySelector('.cb-login-help');
		if (help) {
			help.hidden = false;
			help.open = (first === 'link');
			panel.querySelector('.cb-login-help-done').hidden = true;
			panel.querySelector('.cb-login-second-form').hidden = false;
			panel.querySelector('.cb-login-second-alternatives').hidden = false;
		}
		showPanel(card, 'second', first);
		module.setSecondMethod(card, first);
	},

	/**
	 * @param {HTMLElement} card
	 * @param {string} method authenticator | backup_code | passkey | elsewhere (the platform's own page) | link (reset: the e-mail's link)
	 */
	setSecondMethod: function(card, method) {
		const panel = card.querySelector('.cb-login-panel--second');
		const methods = (panel.dataset.methods || '').split(' ');
		const form = panel.querySelector('.cb-login-second-form');
		const isPasskey = (method === 'passkey');
		const isElsewhere = (method === 'elsewhere');
		const isLink = (method === 'link');
		const isCode = !isPasskey && !isElsewhere && !isLink;
		form.querySelector('input[name=method]').value = (isElsewhere || isLink) ? '' : method;
		const lead = panel.querySelector('.cb-login-second-lead');
		lead.textContent = lead.getAttribute('data-text-' + method) || '';
		const label = panel.querySelector('.cb-login-second-code label');
		label.textContent = label.getAttribute('data-text-' + method) || label.textContent;
		panel.querySelector('.cb-login-second-code').hidden = !isCode;
		form.querySelector('.cb-login-second-submit').hidden = !isCode;
		form.querySelector('.cb-login-second-passkey').hidden = !isPasskey;
		const goOn = form.querySelector('.cb-login-second-continue');
		if (goOn) {
			goOn.hidden = !isElsewhere;
		}
		// With the button above, the link to the platform's page would say the same twice
		panel.querySelector('.cb-login-second-elsewhere').hidden = !methods.includes('elsewhere') || (isElsewhere && goOn !== null);
		panel.querySelectorAll('.cb-login-second-switch').forEach((button) => {
			button.hidden = (button.dataset.method === method || !methods.includes(button.dataset.method) || (button.dataset.method === 'passkey' && !passkeys.isSupported()));
		});
		module.showSecondError(card, '');
		const input = form.querySelector('input[name=code]');
		input.value = '';
		if (isPasskey) {
			form.querySelector('.cb-login-second-passkey').focus();
		}
		else if (isElsewhere) {
			(goOn ?? panel.querySelector('.cb-login-second-elsewhere')).focus();
		}
		else if (isCode) {
			input.focus();
		}
	},

	showSecondError: function(card, message) {
		const box = card.querySelector('.cb-login-second-error');
		if (box) {
			box.textContent = message;
			box.hidden = (message === '');
		}
	},

	/**
	 * The second step's answer was "start again" (took too long, too many wrong codes): back to
	 * the password, with the reason.
	 */
	restartSignIn: function(card, message) {
		showPanel(card, 'signin');
		const part = card.querySelector('.cb-login-form');
		const form = getLoginForm(card);
		const password = part.querySelector('input[name=password]');
		password.value = '';
		formIssues.show(form, {}, message);
		password.focus();
	},

	/**
	 * Sends a code (or the passkey's answer) of the second step.
	 * @param {HTMLElement} card
	 * @param {Object} data method, code | response
	 * @param {HTMLButtonElement} button
	 */
	sendSecondStep: async function(card, data, button) {

		setBusy(button, true);
		module.showSecondError(card, '');

		let response;
		try {
			response = await server.sendRequest('user', 'verifySecondStep', Object.assign({return_success: module.getReturnUrl(card)}, data));
		}
		catch (e) {
			setBusy(button, false);
			module.showSecondError(card, e.message);
			return;
		}

		if (!response.ok) {
			setBusy(button, false);
			if (response.code === 'SECOND_STEP_EXPIRED' || response.code === 'SECOND_STEP_LOCKED') {
				module.restartSignIn(card, response.errors.join(' '));
				return;
			}
			module.showSecondError(card, response.errors.join(' '));
			const input = card.querySelector('.cb-login-second-form input[name=code]');
			if (input && data.method !== 'passkey') {
				input.select();
			}
			return;
		}

		module.finishSignIn(card, response.data);
	},

	/** @param {Event} event */
	onSecondSubmit: function(event) {
		event.preventDefault();
		const form = getPart(this);
		const card = getCard(form);
		const button = form.querySelector('.cb-login-second-submit');
		const method = form.querySelector('input[name=method]').value;
		const input = form.querySelector('input[name=code]');
		const code = input.value.replace(/[\s-]/g, '');
		if (button.disabled || button.hidden || method === 'passkey' || method === '') {
			return;
		}
		if (code === '') {
			module.showSecondError(card, getLoginForm(card)?.dataset.msgRequired ?? '');
			input.focus();
			return;
		}
		module.sendSecondStep(card, {method: method, code: code}, button);
	},

	onSecondSwitch: function() {
		module.setSecondMethod(getCard(this), this.dataset.method);
	},

	/** The passkey as the second step. */
	onSecondPasskey: async function() {

		const button = this;
		const card = getCard(button);

		if (button.disabled) {
			return;
		}

		setBusy(button, true);
		module.showSecondError(card, '');

		let answer;
		try {
			const optionsResponse = await server.sendRequest('user', 'getSecondStepPasskeyOptions', {});
			if (!optionsResponse.ok) {
				setBusy(button, false);
				module.restartSignIn(card, optionsResponse.errors.join(' '));
				return;
			}
			answer = await passkeys.getAssertion(optionsResponse.data.options);
		}
		catch (e) {
			setBusy(button, false);
			module.showSecondError(card, passkeys.isCancelled(e) ? (button.dataset.msgCancelled || e.message) : e.message);
			return;
		}

		module.sendSecondStep(card, {method: 'passkey', response: answer}, button);
	},

	/** A factor only the platform's own page checks: signed in there. */
	onSecondElsewhere: async function() {
		const button = this;
		const card = getCard(button);
		button.disabled = true;
		const response = await server.sendRequest('user', 'continueSecondStepElsewhere', {return_success: module.getReturnUrl(card)});
		if (!response.ok) {
			button.disabled = false;
			module.restartSignIn(card, response.errors.join(' '));
			return;
		}
		window.location.href = response.data.redirect;
	},

	/**
	 * "Ask for help": no passkey, app or code any more. The answer takes the form's place.
	 * @param {Event} event
	 */
	onAskForHelp: async function(event) {

		event.preventDefault();

		// Where the sign-in stands in another form, the fields stand apart from theirs
		const part = getPart(this);
		const card = getCard(part);
		const button = part.querySelector('.cb-login-help-submit');

		if (button.disabled) {
			return;
		}

		setBusy(button, true);
		module.showSecondError(card, '');

		let response;
		try {
			response = await server.sendRequest('user', 'askForSignInHelp', {stolen: part.querySelector('input[name=stolen]:checked')?.value ?? '0'});
		}
		catch (e) {
			setBusy(button, false);
			module.showSecondError(card, e.message);
			return;
		}

		setBusy(button, false);

		if (!response.ok) {
			module.showSecondError(card, response.errors.join(' '));
			return;
		}

		card.querySelector('.cb-login-second-form').hidden = true;
		card.querySelector('.cb-login-second-alternatives').hidden = true;
		part.closest('.cb-login-help').hidden = true;
		const done = card.querySelector('.cb-login-help-done');
		done.textContent = response.messages.join(' ');
		done.hidden = false;
	},

	/** "Back to sign in" from the second step. */
	onSecondBack: function() {
		const card = getCard(this);
		server.sendRequest('user', 'cancelSecondStep', {});
		showPanel(card, 'signin');
		card.querySelector('.cb-login-form input[name=password]').value = '';
		card.querySelector('.cb-login-form input[name=email]')?.focus();
	},

	/** "Sign in with a passkey": the e-mail address above, then the browser's passkey. */
	onPasskeySignIn: async function() {

		const button = this;
		const card = getCard(button);
		const form = getLoginForm(card);
		const email = card.querySelector('.cb-login-form input[name=email]').value.trim();

		if (button.disabled) {
			return;
		}

		formIssues.clear(form);

		if (!passkeys.isSupported()) {
			formIssues.show(form, {}, button.dataset.msgUnsupported || '');
			return;
		}

		setBusy(button, true);

		try {
			const optionsResponse = await server.sendRequest('user', 'getPasskeySignInOptions', {email: email});
			if (!optionsResponse.ok) {
				setBusy(button, false);
				formIssues.show(form, toIssueMap(optionsResponse.validationIssues), optionsResponse.errors.join(' '));
				return;
			}
			const answer = await passkeys.getAssertion(optionsResponse.data.options);
			const response = await server.sendRequest('user', 'signInWithPasskey', {response: answer, return_success: module.getReturnUrl(card)});
			if (!response.ok) {
				setBusy(button, false);
				formIssues.show(form, {}, response.errors.join(' '));
				return;
			}
			module.finishSignIn(card, response.data);
		}
		catch (e) {
			setBusy(button, false);
			formIssues.show(form, {}, passkeys.isCancelled(e) ? (button.dataset.msgCancelled || e.message) : e.message);
		}
	},

	/** The eye: shows the password as text and back. */
	onReveal: function() {
		const button = this;
		const input = document.getElementById(button.getAttribute('aria-controls'));
		if (!input) {
			return;
		}
		const show = (input.type === 'password');
		input.type = show ? 'text' : 'password';
		button.setAttribute('aria-pressed', show ? 'true' : 'false');
		button.setAttribute('aria-label', show ? button.dataset.labelHide : button.dataset.labelShow);
		const icon = button.querySelector('.fa');
		if (icon) {
			icon.classList.toggle('fa-eye', !show);
			icon.classList.toggle('fa-eye-slash', show);
		}
		input.focus();
	},

	/** "Forgot your password?": the recover panel, with the address typed so far. */
	onForgot: function() {
		const card = getCard(this);
		const email = card.querySelector('.cb-login-form input[name=email]')?.value ?? '';
		showPanel(card, 'recover');
		const panel = card.querySelector('.cb-login-panel--recover');
		panel.querySelector('.cb-login-recover-request').hidden = false;
		panel.querySelector('.cb-login-recover-change').hidden = true;
		const field = panel.querySelector('input[name=recover_email]');
		// The recovery code goes to an e-mail address - a username typed to sign in is not one.
		field.value = email.includes('@') ? email : '';
		field.focus();
	},

	/** "Back to sign in". */
	onBack: function() {
		const card = getCard(this);
		showPanel(card, 'signin');
		card.querySelector('.cb-login-form input[name=email]')?.focus();
	},

	/**
	 * Step one of recovery: the code by e-mail.
	 * @param {Event} event
	 */
	onRecoverRequest: async function(event) {

		event.preventDefault();

		const form = getPart(this);
		const button = form.querySelector('.cb-login-submit');
		const email = form.querySelector('input[name=recover_email]').value.trim();

		if (button.disabled) {
			return;
		}

		if (email === '') {
			showRecoverError(form, getLoginForm(getCard(form))?.dataset.msgRequired ?? '');
			return;
		}

		showRecoverError(form, '');
		setBusy(button, true);

		try {
			const answer = readLegacy(await server.request('user', 'sendPasswordChangeVerificationCode', {email: email}));
			if (!answer.ok) {
				showRecoverError(form, answer.message);
				return;
			}
			const next = getCard(form).querySelector('.cb-login-recover-change');
			form.hidden = true;
			next.hidden = false;
			next.querySelector('input[name=verification_code]').focus();
		}
		catch (e) {
			showRecoverError(form, e.message);
		}
		finally {
			setBusy(button, false);
		}
	},

	/**
	 * Step two of recovery: code and new password - which signs the customer in. Then the page
	 * goes on (or the modal is told), as after a sign-in.
	 * @param {Event} event
	 */
	onRecoverChange: async function(event) {

		event.preventDefault();

		const form = getPart(this);
		const button = form.querySelector('.cb-login-submit');

		if (button.disabled) {
			return;
		}

		showRecoverError(form, '');
		setBusy(button, true);

		let answer;

		try {
			answer = readLegacy(await server.request('user', 'changePasswordWithCode', {
				code: form.querySelector('input[name=verification_code]').value,
				password: form.querySelector('input[name=new_password]').value,
				login: '1'
			}));
		}
		catch (e) {
			answer = {ok: false, errors: [], message: e.message};
		}

		if (!answer.ok) {
			setBusy(button, false);
			showRecoverError(form, answer.message);
			return;
		}

		const card = getCard(form);

		// The new password is set; the account's second step still has to pass.
		if (answer.secondStep) {
			setBusy(button, false);
			module.showSecondStep(card, answer.secondStep.methods || []);
			return;
		}

		const loginForm = card.querySelector('.cb-login-form');
		const target = loginForm?.querySelector('input[name=return_success]')?.value || window.location.href;

		if (isHosted(card)) {
			card.dispatchEvent(new CustomEvent('cb-login-success', {bubbles: true, detail: {loggedIn: true, redirect: target}}));
			return;
		}

		window.location.href = target;
	}

};

export default module;
