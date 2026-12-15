/**
 * @module configbox/invitations
 *
 * The back office's invitations (views/invitations): the list with its filters, "Send again" and
 * "Withdraw" on a row, and the "Invite someone" dialog.
 *
 * The dialog is also what a company's record opens for "Invite a person" (configbox/companyRecord
 * calls openInviteDialog with the company) - so the form comes from the server each time it opens
 * (task `form`), with the company chosen or not, and this module only shows and sends it.
 *
 * Every task answers with JSON: `success`, `message`, and `html`, the list as it is afterwards. A
 * refused invitation also carries `issues` (field => message): configbox/formissues marks every one
 * next to its field, as it marks what is missing before the form is sent at all.
 * Nothing reloads the page. Sending shows a spinner on the button that was pressed and keeps it from
 * being pressed twice - an invitation is an e-mail, and two clicks must not be two e-mails.
 *
 * Every word comes from the page; what the server sends is written with textContent.
 *
 * `bootstrap` is the injected module, never a global (see adminProducts.js for why).
 */
define(['cbj', 'kenedo', 'bootstrap', 'configbox/server', 'configbox/formissues'], function(cbj, kenedo, bootstrap, server, formissues) {

	"use strict";

	const FILTER_DELAY = 300;
	const MODAL_CLASS = 'cb-invite-modal';

	let bound = false;
	let filterTimer = null;
	/** What the dialog does once an invitation went out - set by whoever opened it. */
	let onInvited = null;

	/**
	 * @param {string} task
	 * @returns {string} the task's address, answering without the page around it
	 */
	const taskUrl = (task) => {
		const url = server.endpointUrl('invitations', task);
		const query = `option=com_configbox&controller=invitations&task=${encodeURIComponent(task)}&output_mode=view_only&format=raw`;
		return `${url}${url.includes('?') ? '&' : '?'}${query}`;
	};

	/** @returns {HTMLElement|null} the screen, when it is the page shown */
	const getScreen = () => document.querySelector('.cb-invitations');

	/**
	 * @param {HTMLElement|null} button
	 * @param {boolean} busy
	 */
	const setBusy = (button, busy) => {

		if (!button) {
			return;
		}

		button.disabled = busy;
		button.classList.toggle('cb-busy', busy);
		button.querySelector('.spinner-border')?.classList.toggle('d-none', !busy);
		button.querySelector('.cb-invite-send-idle')?.classList.toggle('d-none', busy);
		button.querySelector('.cb-invite-send-busy')?.classList.toggle('d-none', !busy);
	};

	/**
	 * Says on the screen what just happened.
	 *
	 * @param {boolean} success
	 * @param {string} message
	 */
	const showMessage = (success, message) => {

		const box = getScreen()?.querySelector('.cb-invitations-message');

		if (!box || !message) {
			return;
		}

		box.textContent = message;
		box.classList.remove('alert-success', 'alert-danger');
		box.classList.add(success ? 'alert-success' : 'alert-danger');
		box.dataset.success = success ? '1' : '0';
		box.hidden = false;
	};

	/**
	 * @returns {URLSearchParams} what the list is filtered by right now
	 */
	const getFilters = () => {

		const params = new URLSearchParams();
		const form = getScreen()?.querySelector('.cb-invitations-filters');

		if (form) {
			new FormData(form).forEach((value, key) => params.append(key, String(value)));
		}

		return params;
	};

	/**
	 * Sends a task and returns what it answered.
	 *
	 * @param {string} task
	 * @param {FormData|URLSearchParams} data
	 * @param {string} failedText what to say when the server did not answer as expected
	 * @returns {Promise<{success: boolean, message: string, html: string}>}
	 */
	const send = async (task, data, failedText) => {

		// The list in the answer is the list as it is filtered on the screen.
		getFilters().forEach((value, key) => data.append(key, value));

		let result = null;

		try {
			const response = await fetch(taskUrl(task), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CB-Form-Token': server.config.formToken || '' } });
			result = response.ok ? await response.json() : null;
		}
		catch (error) {
			result = null;
		}

		if (!result || typeof result.success !== 'boolean') {
			result = { success: false, message: failedText, html: '' };
		}

		const list = getScreen()?.querySelector('.cb-invitations-list');

		if (list && result.html) {
			list.innerHTML = result.html;
		}

		return result;
	};

	/** Reads the list again with the filters as they are. */
	const refreshList = async () => {

		const list = getScreen()?.querySelector('.cb-invitations-list');

		if (!list) {
			return;
		}

		list.classList.add('cb-invitations-loading');

		try {
			const response = await fetch(`${taskUrl('listing')}&${getFilters().toString()}`, { credentials: 'same-origin' });
			if (response.ok) {
				list.innerHTML = await response.text();
			}
		}
		catch (error) {
			// The list stays as it was.
		}

		list.classList.remove('cb-invitations-loading');
	};

	/**
	 * Brings the form's company and role fields in line with who is being invited: a sales partner's
	 * employee chooses among the sales partners; a direct customer among the direct customer companies
	 * or none - and only a company of that kind has roles.
	 *
	 * @param {HTMLFormElement} form
	 */
	const alignForm = (form) => {

		const company = form.querySelector('select[name="company_id"]');
		const role = form.querySelector('.cb-invite-role');
		const kindInput = form.querySelector('[name="kind"]');
		const kind = kindInput ? kindInput.value : '';

		if (!company) {
			return;
		}

		let hasChoice = false;

		Array.from(company.options).forEach((option) => {

			const type = option.dataset.type;
			const fits = (kind === 'sales_partner') ? (type === 'choose' || type === 'sales_partner') : (type === 'none' || type === 'direct_customer');

			option.hidden = !fits;
			option.disabled = !fits;

			if (fits && type === 'sales_partner') {
				hasChoice = true;
			}
		});

		const selected = company.options[company.selectedIndex];

		if (!selected || selected.disabled) {
			company.value = (kind === 'sales_partner') ? '' : '0';
		}

		form.querySelector('.cb-invite-no-partners')?.toggleAttribute('hidden', !(kind === 'sales_partner' && !hasChoice));

		// A sales partner's employee needs the sales partner - checked with the rest before sending.
		company.required = (kind === 'sales_partner');

		if (role) {
			const chosen = company.options[company.selectedIndex];
			role.hidden = !(kind === 'direct_customer' && chosen && chosen.dataset.type === 'direct_customer');
		}
	};

	/**
	 * Opens the dialog.
	 *
	 * @param {{companyId?: number, onInvited?: function(Object): void}} [options]
	 *        companyId - the company the person is invited into (the form then asks neither kind nor company)
	 *        onInvited - called with the server's answer after an invitation went out
	 */
	const openInviteDialog = async (options) => {

		const settings = options || {};
		onInvited = settings.onInvited || null;

		const modal = kenedo.getReusableModal(
			MODAL_CLASS,
			`<div class="modal cb-modal ${MODAL_CLASS}" tabindex="-1" role="dialog"><div class="modal-dialog modal-dialog-scrollable" role="document"><div class="modal-content"></div></div></div>`
		).get(0);

		const content = modal.querySelector('.modal-content');
		let html = '';

		try {
			const response = await fetch(`${taskUrl('form')}&company_id=${encodeURIComponent(settings.companyId || 0)}`, { credentials: 'same-origin' });
			html = response.ok ? await response.text() : '';
		}
		catch (error) {
			html = '';
		}

		if (html === '' || !html.includes('cb-invite-form')) {
			showMessage(false, JSON.parse(getScreen()?.dataset.texts || '{}').failed || '');
			return;
		}

		content.innerHTML = html;

		const form = content.querySelector('.cb-invite-form');
		alignForm(form);
		formissues.watch(form);

		if (!modal.dataset.focusWatches) {
			modal.dataset.focusWatches = '1';
			// Bootstrap 5 events are native.
			modal.addEventListener('shown.bs.modal', () => {
				modal.querySelector('input[name="email"]')?.focus();
			});
		}

		(bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal, { keyboard: true, backdrop: 'static' })).show();
	};

	/**
	 * @param {HTMLFormElement} form the dialog's form
	 */
	const submitInvite = async (form) => {

		const button = form.querySelector('.cb-invite-send');

		if (button.disabled) {
			return;
		}

		setBusy(button, true);

		const result = await send('invite', new FormData(form), form.dataset.textFailed || '');

		setBusy(button, false);

		if (!result.success) {
			formissues.show(form, result.issues || null, result.message);
			return;
		}

		const modal = form.closest('.modal');

		if (modal) {
			bootstrap.Modal.getInstance(modal)?.hide();
		}

		showMessage(true, result.message);

		if (onInvited) {
			onInvited(result);
		}
	};

	/**
	 * "Send again" or "Withdraw" on a row.
	 *
	 * @param {HTMLButtonElement} button
	 */
	const runRowTask = async (button) => {

		const row = button.closest('.cb-invitation-row');
		const texts = JSON.parse(getScreen()?.dataset.texts || '{}');
		const task = button.dataset.task;

		if (!row || button.disabled) {
			return;
		}

		if (task === 'withdraw' && !window.confirm((texts.confirmWithdraw || '').replace('%s', row.dataset.email))) {
			return;
		}

		row.querySelectorAll('button').forEach((other) => { other.disabled = true; });
		setBusy(button, true);

		const data = new FormData();
		data.append('id', row.dataset.invitationId);

		const result = await send(task, data, texts.failed || '');

		// The list was replaced when the task answered; a failed one leaves the row as it was.
		if (!result.html) {
			row.querySelectorAll('button').forEach((other) => { other.disabled = false; });
			setBusy(button, false);
		}

		showMessage(result.success, result.message);
	};

	const module = {

		openInviteDialog: openInviteDialog,

		/** Each time the screen is on the page: for whoever drives it (the E2E suite). */
		initEach: function() {
			getScreen()?.classList.add('cb-invitations-ready');
		},

		/**
		 * Binds everything once per page. The screen and the dialog come and go (the admin's
		 * navigation loads them into the page), so everything is delegated from the document.
		 */
		initOnce: function() {

			if (bound) {
				return;
			}

			bound = true;

			document.addEventListener('click', (event) => {

				if (!event.target.closest) {
					return;
				}

				if (event.target.closest('.cb-invitations .cb-invite-open')) {
					openInviteDialog({});
					return;
				}

				const rowButton = event.target.closest('.cb-invitations .cb-invitation-actions button[data-task]');

				if (rowButton) {
					runRowTask(rowButton);
				}
			});

			document.addEventListener('submit', (event) => {

				if (!event.target.matches) {
					return;
				}

				if (event.target.matches('.cb-invite-form')) {
					event.preventDefault();
					submitInvite(event.target);
				}
				else if (event.target.matches('.cb-invitations-filters')) {
					event.preventDefault();
					refreshList();
				}
			});

			document.addEventListener('change', (event) => {

				if (!event.target.closest) {
					return;
				}

				const form = event.target.closest('.cb-invite-form');

				if (form) {
					alignForm(form);
				}
				else if (event.target.closest('.cb-invitations-filters')) {
					refreshList();
				}
			});

			document.addEventListener('input', (event) => {

				if (event.target.matches && event.target.matches('.cb-invitations-filters input[type="search"]')) {
					window.clearTimeout(filterTimer);
					filterTimer = window.setTimeout(refreshList, FILTER_DELAY);
				}
			});
		},

	};

	return module;

});
