/**
 * @module configbox/accountSecurity
 *
 * The "Account security" section (views/accountsecurity/tmpl/content.php), on the page of its own and
 * in the areas' tab. Sends to the tasks of ConfigboxControllerAccountsecurity with the section's form
 * token, and reloads the page after a change - except where the answer holds something shown once
 * (new backup codes), which is shown first and reloads when the customer says they saved it.
 *
 *  - Authenticator app: start (QR code and key from the server), confirm with a code, remove.
 *  - Backup codes: make new ones (shown once, copy button).
 *  - Passkeys: add (configbox/passkeys asks the browser), rename, remove.
 *  - Password: change it with the current one.
 *  - The prompt after sign-in: "Not now".
 */
import cbj from 'cbj';
import server from 'configbox/server';
import passkeys from 'configbox/passkeys';

/**
 * @param {HTMLButtonElement} button
 * @param {boolean} busy
 */
const setBusy = (button, busy) => {
	if (!button) {
		return;
	}
	const label = button.querySelector('.cb-busy-label');
	const spinner = button.querySelector('.spinner-border');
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

/** @returns {HTMLElement} */
const getSection = (element) => element.closest('.cb-account-security');

const module = {

	initSection: function() {

		// The template prints it locked: without this script the button could not do what it says.
		document.querySelectorAll('.cb-account-security-passkey-start[disabled]').forEach((button) => {
			button.disabled = false;
		});

		if (document.documentElement.dataset.cbAccountSecurityBound === '1') {
			return;
		}
		document.documentElement.dataset.cbAccountSecurityBound = '1';

		cbj(document).on('click', '.cb-account-security-app-start', module.onAppStart);
		cbj(document).on('click', '.cb-account-security-app-cancel', module.onAppCancel);
		cbj(document).on('submit', '.cb-account-security-app-setup', module.onAppConfirm);
		cbj(document).on('click', '.cb-account-security-remove', module.onRemove);
		cbj(document).on('click', '.cb-account-security-rename', module.onRename);
		cbj(document).on('click', '.cb-account-security-codes-new', module.onNewCodes);
		cbj(document).on('click', '.cb-account-security-codes-copy', module.onCopyCodes);
		cbj(document).on('click', '.cb-account-security-codes-print', () => window.print());
		cbj(document).on('click', '.cb-account-security-codes-done', module.reload);
		cbj(document).on('submit', '.cb-account-security-passkey-add', module.onAddPasskey);
		cbj(document).on('submit', '.cb-account-security-password-form', module.onChangePassword);
		cbj(document).on('click', '.cb-account-security-dismiss', module.onDismiss);
	},

	/**
	 * @param {HTMLElement} section
	 * @param {string} task
	 * @param {Object=} data
	 * @returns {Promise<CbResponse>}
	 */
	send: function(section, task, data) {
		return server.request('accountsecurity', task, Object.assign({cb_form_token: section.dataset.token}, data || {}));
	},

	/** Says what happened (or went wrong) above the cards. */
	say: function(section, message, isError) {
		const ok = section.querySelector('.cb-account-security-feedback');
		const error = section.querySelector('.cb-account-security-error');
		ok.hidden = true;
		error.hidden = true;
		if (!message) {
			return;
		}
		const box = isError ? error : ok;
		box.textContent = message;
		box.hidden = false;
		box.scrollIntoView({block: 'nearest', behavior: 'smooth'});
	},

	reload: function() {
		// The prompt after sign-in comes back as "Your account is protected" with Continue.
		window.location.reload();
	},

	/** "Set up an authenticator app": the QR code and the key, then the code. */
	onAppStart: async function() {

		const button = this;
		const section = getSection(button);
		const form = section.querySelector('.cb-account-security-app-setup');

		setBusy(button, true);
		module.say(section, '');

		const response = await module.send(section, 'startAuthenticator');
		setBusy(button, false);

		if (!response.ok) {
			module.say(section, response.errors.join(' '), true);
			return;
		}

		form.querySelector('.cb-account-security-qr').innerHTML = response.data.qrSvg || '';
		form.querySelector('.cb-account-security-secret').textContent = response.data.secret;
		form.hidden = false;
		section.querySelector('.cb-account-security-app-start-row').hidden = true;
		form.querySelector('input[name=code]').focus();
	},

	onAppCancel: function() {
		const section = getSection(this);
		const form = section.querySelector('.cb-account-security-app-setup');
		form.hidden = true;
		form.querySelector('.cb-account-security-qr').innerHTML = '';
		form.querySelector('.cb-account-security-secret').textContent = '';
		form.reset();
		section.querySelector('.cb-account-security-app-start-row').hidden = false;
	},

	/** @param {Event} event */
	onAppConfirm: async function(event) {

		event.preventDefault();

		const form = this;
		const section = getSection(form);
		const button = form.querySelector('.cb-account-security-app-confirm');
		const input = form.querySelector('input[name=code]');

		if (button.disabled) {
			return;
		}

		setBusy(button, true);
		module.say(section, '');
		input.classList.remove('is-invalid');

		const response = await module.send(section, 'confirmAuthenticator', {
			code: input.value.replace(/\D/g, ''),
			title: form.querySelector('input[name=title]').value
		});

		if (!response.ok) {
			setBusy(button, false);
			input.classList.add('is-invalid');
			module.say(section, response.errors.join(' '), true);
			input.select();
			return;
		}

		if (response.data.backupCodes && response.data.backupCodes.length) {
			form.hidden = true;
			module.say(section, response.messages.join(' '));
			module.showCodes(section, response.data.backupCodes);
			return;
		}

		module.reload();
	},

	/**
	 * Shows backup codes once, with "I have saved them" (which reloads).
	 * @param {HTMLElement} section
	 * @param {string[]} codes
	 */
	showCodes: function(section, codes) {
		const box = section.querySelector('.cb-account-security-codes');
		const list = box.querySelector('.cb-account-security-codes-list');
		list.innerHTML = '';
		codes.forEach((code) => {
			const item = document.createElement('li');
			item.textContent = String(code).replace(/^(\d{4})(\d{4})$/, '$1 $2');
			item.dataset.code = code;
			list.appendChild(item);
		});
		box.hidden = false;
		section.querySelector('.cb-account-security-codes-new-row')?.setAttribute('hidden', '');
		section.querySelector('.cb-account-security-backup-needs-app')?.setAttribute('hidden', '');
		box.scrollIntoView({block: 'center', behavior: 'smooth'});
	},

	onNewCodes: async function() {

		const button = this;
		const section = getSection(button);

		if (!window.confirm(section.dataset.msgConfirmCodes)) {
			return;
		}

		setBusy(button, true);
		module.say(section, '');

		const response = await module.send(section, 'createBackupCodes');
		setBusy(button, false);

		if (!response.ok) {
			module.say(section, response.errors.join(' '), true);
			return;
		}

		module.showCodes(section, response.data.codes || []);
	},

	onCopyCodes: async function() {
		const button = this;
		const codes = Array.from(getSection(button).querySelectorAll('.cb-account-security-codes-list li')).map((item) => item.textContent).join('\n');
		try {
			await navigator.clipboard.writeText(codes);
			button.textContent = button.dataset.doneLabel;
		}
		catch (e) {
			// No clipboard (an insecure page, a refusal): the codes are on the screen to copy by hand.
		}
	},

	onRemove: async function() {

		const button = this;
		const section = getSection(button);
		const item = button.closest('[data-factor-id]');

		if (!window.confirm(section.dataset.msgConfirmRemove)) {
			return;
		}

		button.disabled = true;
		module.say(section, '');

		const response = await module.send(section, 'removeFactor', {factor_id: item.dataset.factorId});

		if (!response.ok) {
			button.disabled = false;
			module.say(section, response.errors.join(' '), true);
			return;
		}

		module.reload();
	},

	onRename: async function() {

		const button = this;
		const section = getSection(button);
		const item = button.closest('[data-factor-id]');
		const title = window.prompt(section.dataset.msgRename, item.dataset.title || '');

		if (title === null || title.trim() === '') {
			return;
		}

		button.disabled = true;
		const response = await module.send(section, 'renamePasskey', {factor_id: item.dataset.factorId, title: title.trim()});
		button.disabled = false;

		if (!response.ok) {
			module.say(section, response.errors.join(' '), true);
			return;
		}

		item.dataset.title = title.trim();
		item.querySelector('.cb-account-security-item-title').textContent = title.trim();
	},

	/** @param {Event} event */
	onAddPasskey: async function(event) {

		event.preventDefault();

		const form = this;
		const section = getSection(form);
		const button = form.querySelector('.cb-account-security-passkey-start');

		if (button.disabled) {
			return;
		}

		module.say(section, '');

		if (!passkeys.isSupported()) {
			module.say(section, section.dataset.msgPasskeyUnsupported, true);
			return;
		}

		setBusy(button, true);

		try {
			const optionsResponse = await module.send(section, 'getPasskeyOptions');
			if (!optionsResponse.ok) {
				setBusy(button, false);
				module.say(section, optionsResponse.errors.join(' '), true);
				return;
			}
			const answer = await passkeys.createCredential(optionsResponse.data.options);
			const response = await module.send(section, 'addPasskey', {response: answer, title: form.querySelector('input[name=title]').value});
			if (!response.ok) {
				setBusy(button, false);
				module.say(section, response.errors.join(' '), true);
				return;
			}
			if (response.data.backupCodes && response.data.backupCodes.length) {
				form.hidden = true;
				module.say(section, response.messages.join(' '));
				module.showCodes(section, response.data.backupCodes);
				return;
			}
			module.reload();
		}
		catch (e) {
			setBusy(button, false);
			module.say(section, passkeys.isCancelled(e) ? section.dataset.msgPasskeyCancelled : e.message, true);
		}
	},

	/** @param {Event} event */
	onChangePassword: async function(event) {

		event.preventDefault();

		const form = this;
		const section = getSection(form);
		const button = form.querySelector('.cb-account-security-password-save');

		if (button.disabled) {
			return;
		}

		setBusy(button, true);
		module.say(section, '');
		form.querySelectorAll('.is-invalid').forEach((field) => field.classList.remove('is-invalid'));

		const response = await module.send(section, 'changePassword', {
			current_password: form.querySelector('input[name=current_password]').value,
			new_password: form.querySelector('input[name=new_password]').value
		});

		setBusy(button, false);

		if (!response.ok) {
			response.validationIssues.forEach((issue) => form.querySelector('[name="' + issue.field + '"]')?.classList.add('is-invalid'));
			module.say(section, response.errors.join(' '), true);
			return;
		}

		form.reset();
		module.say(section, response.messages.join(' '));
	},

	onDismiss: async function() {

		const button = this;
		const section = getSection(button);

		setBusy(button, true);

		const response = await module.send(section, 'dismissPrompt', {return: section.dataset.return});

		if (!response.ok) {
			setBusy(button, false);
			module.say(section, response.errors.join(' '), true);
			return;
		}

		window.location.href = response.data.redirect;
	}

};

export default module;
