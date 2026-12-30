/**
 * @module configbox/companyRecord
 *
 * The summary card above a company's form (views/company/tmpl/summary.php): what the company did so
 * far, who looks after it, its welcome e-mail. (Its territories are a property of the form, with a
 * module of their own: configbox/properties/salesTerritories.)
 *
 * Nothing done in the card reloads the page. A form in it marked `.cb-card-action` is sent in the
 * background; the task answers with JSON - `success`, `message`, and `html`, the card as it is after
 * the task (ConfigboxControllerCompanies::answer()) - and the card is swapped for that. So the form
 * below the card keeps whatever was typed into it and not saved yet.
 *
 * A person's name and the manager's name open their record in a dialog over the page (or over the
 * dialog the company's record is in).
 *
 * Three things open a dialog first:
 *   - adding a person: a search over the registered shop accounts, pick one
 *   - the welcome e-mail: the prepared subject and text, to be changed before it goes
 *   - an employee's "Change" (buying companies): role, order limits, AI agents
 *
 * A sales partner's change request that waits shows above the form (tmpl/changerequest.php); its
 * Decline is sent from here, in the background.
 * A third one belongs to configbox/invitations: "Invite a person" (the card's button and the
 * employees list's task) opens its dialog with this company chosen.
 *
 * Every word comes from the page (`data-texts` on .cb-company-summary), and everything the server
 * sends is written with textContent - names and addresses are what customers typed.
 *
 * `bootstrap` is the injected module, never a global (see adminProducts.js for why).
 */
import cbj from 'cbj';
import kenedo from 'kenedo';
import bootstrap from 'bootstrap';
import server from 'configbox/server';
import invitations from 'configbox/invitations';

const SEARCH_DELAY = 250;
/** What passes for an e-mail address before the server has the last word. */
const EMAIL = /^[^\s@,;]+@[^\s@,;]+\.[^\s@,;]+$/;

let bound = false;

/**
 * @param {string} tag
 * @param {string} className
 * @param {string} [text]
 * @returns {HTMLElement}
 */
const el = (tag, className, text) => {
	const node = document.createElement(tag);
	if (className) {
		node.className = className;
	}
	if (text !== undefined) {
		node.textContent = text;
	}
	return node;
};

/** @returns {HTMLElement|null} the card's wrapper on the page */
const getSummary = () => document.querySelector('.cb-company-summary');

/** @returns {Object} the words of the dialogs */
const getTexts = () => JSON.parse(getSummary().dataset.texts);

/**
 * @param {string} url
 * @param {string} query e.g. 'ajax=1'
 * @returns {string}
 */
const withQuery = (url, query) => `${url}${url.includes('?') ? '&' : '?'}${query}`;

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

	let spinner = button.querySelector('.spinner-border');

	if (busy && !spinner) {
		spinner = el('span', 'spinner-border spinner-border-sm me-1');
		spinner.setAttribute('aria-hidden', 'true');
		button.prepend(spinner);
	}

	if (spinner) {
		spinner.classList.toggle('d-none', !busy);
	}
};

/**
 * Says in the card what just happened.
 *
 * @param {boolean} success
 * @param {string} message
 */
const showMessage = (success, message) => {

	const box = getSummary()?.querySelector('.cb-company-message');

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
 * Sends a task of the card and shows what it answers with.
 *
 * @param {string} url
 * @param {FormData} data
 * @returns {Promise<Object>} the answer; `success` false when the request itself failed
 */
const send = async (url, data) => {

	let result = null;

	try {
		const response = await fetch(withQuery(url, 'ajax=1&output_mode=view_only&format=raw'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CB-Form-Token': server.config.formToken || '' } });
		result = response.ok ? await response.json() : null;
	}
	catch (error) {
		result = null;
	}

	if (!result || typeof result.success !== 'boolean') {
		result = { success: false, message: getTexts().failed, html: '' };
	}

	const summary = getSummary();

	if (summary && result.html) {
		summary.innerHTML = result.html;
	}

	showMessage(result.success, result.message);

	return result;
};

/**
 * A dialog of the card: created once, emptied and filled again each time it opens.
 *
 * @param {string} className
 * @param {string} title
 * @returns {{modal: HTMLElement, body: HTMLElement, footer: HTMLElement, show: Function, hide: Function}}
 */
const openDialog = (className, title) => {

	const modal = kenedo.getReusableModal(
		className,
		`<div class="modal cb-modal ${className}" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content"></div></div></div>`
	).get(0);

	const content = modal.querySelector('.modal-content');
	content.textContent = '';

	const header = el('div', 'modal-header');
	header.appendChild(el('h5', 'modal-title', title));

	const close = el('button', 'btn-close');
	close.type = 'button';
	close.dataset.bsDismiss = 'modal';
	close.setAttribute('aria-label', getTexts().close);
	header.appendChild(close);

	const body = el('div', 'modal-body');
	const footer = el('div', 'modal-footer gap-2');

	content.appendChild(header);
	content.appendChild(body);
	content.appendChild(footer);

	const instance = bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal, { keyboard: true, backdrop: true });

	return {
		modal: modal,
		body: body,
		footer: footer,
		show: () => instance.show(),
		hide: () => instance.hide(),
	};
};

/**
 * @param {string} text
 * @param {string} className
 * @returns {HTMLButtonElement} a button that closes the dialog it is in
 */
const dismissButton = (text, className) => {
	const button = el('button', className, text);
	button.type = 'button';
	button.dataset.bsDismiss = 'modal';
	return button;
};

// -------------------------------------------------------------------------------------------
// A person's or the manager's record, opened from the card
// -------------------------------------------------------------------------------------------

/**
 * Opens a record in a dialog of its own. The company's record may itself be in a dialog (opened
 * from the map): this one lies over it and leaves it as it is, whatever was typed there.
 *
 * The form is put into the dialog the way the framework's own form dialog does it (not a frame),
 * so its Cancel and Save-and-close close the dialog (kenedo.closeForm) and it has the page's
 * colour scheme. The card is read again once the dialog closes - a name may have changed.
 *
 * @param {HTMLAnchorElement} link `data-controller` and `data-id` of the record
 */
const openRecord = (link) => {

	const modal = kenedo.getReusableModal(
		'cb-record-modal',
		'<div class="modal cb-record-modal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content"></div></div></div>'
	).get(0);

	// Last in the page, so it is the upper one of two dialogs; its backdrop goes between them.
	modal.parentNode.appendChild(modal);

	if (!modal.dataset.recordWatches) {

		modal.dataset.recordWatches = '1';

		modal.addEventListener('shown.bs.modal', () => {
			const backdrops = document.querySelectorAll('.modal-backdrop');
			if (backdrops.length > 1) {
				backdrops[backdrops.length - 1].style.zIndex = '1070';
			}
		});

		modal.addEventListener('hidden.bs.modal', () => {

			modal.querySelector('.modal-content').textContent = '';

			// Bootstrap takes this off the page with the last dialog it closes - one is still open.
			if (document.querySelector('.modal.show')) {
				document.body.classList.add('modal-open');
			}

			const summary = getSummary();

			if (summary && summary.dataset.urlSummary) {
				const data = new FormData();
				data.append('partner_id', summary.dataset.companyId);
				send(summary.dataset.urlSummary, data);
			}
		});
	}

	link.classList.add('cb-record-loading');

	server.injectHtml(cbj(modal).find('.modal-content').first(), link.dataset.controller, 'edit', { id: link.dataset.id }, () => {
		link.classList.remove('cb-record-loading');
		(bootstrap.Modal.getInstance(modal) || new bootstrap.Modal(modal, { keyboard: false, backdrop: 'static' })).show();
	});
};

// -------------------------------------------------------------------------------------------
// Adding a person: the account picker
// -------------------------------------------------------------------------------------------

/** The employees list in the company's form shows who was just added. */
const refreshPeopleList = () => {

	const list = cbj('.view-company .view-companyusers .cb-list');

	if (list.length) {
		kenedo.refreshList(list);
	}
};

/**
 * "Invite a person": the invitations dialog, for this company. What it answers is said in the
 * card; somebody who had an account already is in the employees list right away.
 */
const openInvitation = () => {

	const summary = getSummary();

	if (!summary) {
		return;
	}

	invitations.openInviteDialog({
		companyId: parseInt(summary.dataset.companyId, 10),
		onInvited: (result) => {
			showMessage(true, result.message);
			refreshPeopleList();
		},
	});
};

const openAccountPicker = () => {

	const summary = getSummary();
	const texts = getTexts();
	const companyId = parseInt(summary.dataset.companyId, 10);
	const dialog = openDialog('cb-account-picker-modal', texts.pickTitle.replace('%s', summary.dataset.companyName));

	dialog.body.appendChild(el('p', 'small text-body-secondary', texts.pickHint));

	const search = el('input', 'form-control cb-account-search');
	search.type = 'search';
	search.placeholder = texts.pickSearch;
	search.setAttribute('aria-label', texts.pickSearch);
	search.autocomplete = 'off';
	dialog.body.appendChild(search);

	const note = el('div', 'small text-body-secondary mt-2 cb-account-note');
	note.setAttribute('role', 'status');
	dialog.body.appendChild(note);

	const error = el('div', 'alert alert-danger py-2 px-3 small mt-2 cb-account-error');
	error.hidden = true;
	dialog.body.appendChild(error);

	const list = el('div', 'list-group mt-2 cb-account-list');
	dialog.body.appendChild(list);

	dialog.footer.appendChild(dismissButton(texts.close, 'btn btn-outline-secondary'));

	let latest = 0;

	const render = (accounts, searched) => {

		list.textContent = '';
		note.textContent = (accounts.length === 0) ? texts.pickNone : (searched ? '' : texts.pickNewest);

		accounts.forEach((account) => {

			const isMember = (account.companyId === companyId);
			// Somebody who signs in for a company already is not who is looked for, as a rule.
			const isTaken = (!!account.companyId);
			const row = el('div', `list-group-item d-flex flex-wrap align-items-center gap-2 cb-account${isTaken ? ' cb-account-taken' : ''}`);
			row.dataset.cbUserId = String(account.id);

			const who = el('div', 'flex-grow-1');
			who.appendChild(el('div', 'fw-semibold cb-account-name', account.name));
			who.appendChild(el('div', 'small text-body-secondary cb-account-email', account.email));

			const where = [account.company, account.place].filter((part) => part !== '').join(' · ');

			if (where) {
				who.appendChild(el('div', 'small text-body-secondary cb-account-where', where));
			}

			row.appendChild(who);

			if (isMember) {
				row.appendChild(el('span', 'badge text-bg-secondary cb-account-member', texts.pickMember));
			}
			else {

				if (account.companyName) {
					row.appendChild(el('span', 'small text-body-secondary cb-account-elsewhere', texts.pickElsewhere.replace('%s', account.companyName)));
				}

				// Out of a direct customer a person can be moved; out of another sales partner only
				// on that partner's own record.
				if (account.companyName && account.movable === false) {
					list.appendChild(row);
					return;
				}

				const add = account.companyName
					? el('button', 'btn btn-sm btn-outline-secondary cb-account-add cb-account-move', texts.pickMove)
					: el('button', 'btn btn-sm btn-primary cb-account-add', texts.pickAdd);
				add.type = 'button';

				if (account.companyName) {
					add.title = texts.pickMoveTitle.replace('%s', account.companyName);
				}

				add.addEventListener('click', async () => {

					error.hidden = true;
					setBusy(add, true);

					const data = new FormData();
					data.append('partner_id', String(companyId));
					data.append('cb_user_id', String(account.id));

					const result = await send(summary.dataset.urlAddPerson, data);

					if (result.success) {
						dialog.hide();
						refreshPeopleList();
					}
					else {
						// The dialog covers the card: say here why it did not work.
						setBusy(add, false);
						error.textContent = result.message;
						error.hidden = false;
					}
				});

				row.appendChild(add);
			}

			list.appendChild(row);
		});
	};

	const load = async () => {

		const request = ++latest;
		const needle = search.value.trim();

		dialog.body.classList.add('cb-loading');
		note.textContent = '';

		let accounts = [];

		try {
			const response = await fetch(withQuery(summary.dataset.urlSearchAccounts, `q=${encodeURIComponent(needle)}`), { credentials: 'same-origin' });
			const result = response.ok ? await response.json() : {};
			accounts = Array.isArray(result.accounts) ? result.accounts : [];
		}
		catch (error) {
			accounts = [];
		}

		// An answer that was overtaken by a later search is dropped.
		if (request !== latest) {
			return;
		}

		dialog.body.classList.remove('cb-loading');
		dialog.modal.classList.add('cb-accounts-loaded');
		render(accounts, needle !== '');
	};

	let timer = 0;

	search.addEventListener('input', () => {
		window.clearTimeout(timer);
		timer = window.setTimeout(load, SEARCH_DELAY);
	});

	dialog.modal.classList.remove('cb-accounts-loaded');
	dialog.modal.addEventListener('shown.bs.modal', function onShown() {
		dialog.modal.removeEventListener('shown.bs.modal', onShown);
		search.focus();
	});

	dialog.show();
	load();
};

// -------------------------------------------------------------------------------------------
// The welcome e-mail
// -------------------------------------------------------------------------------------------

/**
 * "Reset two-factor sign-in" of one of the company's people: why, then the task.
 *
 * @param {HTMLButtonElement} button `data-party-id`, `data-name`
 */
const openResetSignInDialog = (button) => {

	const summary = getSummary();
	const texts = getTexts();
	const dialog = openDialog('cb-reset-signin-modal', texts.resetTitle.replace('%s', button.dataset.name));

	dialog.body.appendChild(el('p', 'cb-reset-signin-text', texts.resetText));

	const addTick = (name, text, hint) => {
		const row = el('div', 'form-check mb-3');
		const tick = el('input', `form-check-input cb-reset-signin-${name}`);
		tick.type = 'checkbox';
		tick.id = `cb-reset-signin-${name}`;
		const tickLabel = el('label', 'form-check-label', text);
		tickLabel.htmlFor = tick.id;
		tickLabel.appendChild(el('span', 'form-text d-block mt-0', hint));
		row.append(tick, tickLabel);
		dialog.body.appendChild(row);
		return tick;
	};

	const spoken = addTick('spoken', texts.resetSpoken.replace('%s', button.dataset.name), texts.resetSpokenText);

	const label = el('label', 'form-label', texts.resetReason);
	label.htmlFor = 'cb-reset-signin-reason';
	const reason = el('input', 'form-control mb-3 cb-reset-signin-reason');
	reason.type = 'text';
	reason.id = 'cb-reset-signin-reason';
	reason.maxLength = 500;
	dialog.body.appendChild(label);
	dialog.body.appendChild(reason);

	const stolen = addTick('stolen', texts.resetStolen, texts.resetStolenText);

	const confirm = el('button', 'btn btn-danger cb-reset-signin-confirm', texts.resetConfirm);
	confirm.type = 'button';
	confirm.addEventListener('click', async () => {

		spoken.classList.toggle('is-invalid', !spoken.checked);
		reason.classList.toggle('is-invalid', reason.value.trim() === '');

		if (!spoken.checked || reason.value.trim() === '') {
			(spoken.checked ? reason : spoken).focus();
			return;
		}

		setBusy(confirm, true);

		const data = new FormData();
		data.append('partner_id', summary.dataset.companyId);
		data.append('spoken', '1');
		data.append('stolen', stolen.checked ? '1' : '0');
		data.append('person_party_id', button.dataset.partyId);
		data.append('reason', reason.value.trim());
		data.append('cb_form_token', summary.dataset.formToken ?? '');

		const result = await send(summary.dataset.urlResetSignIn, data);
		setBusy(confirm, false);
		dialog.hide();

		return result;
	});

	dialog.footer.appendChild(dismissButton(texts.cancel, 'btn btn-outline-secondary'));
	dialog.footer.appendChild(confirm);
	dialog.show();
};

const openWelcomeDialog = () => {

	const summary = getSummary();
	const texts = getTexts();
	const draft = JSON.parse(summary.querySelector('.cb-welcome-draft').textContent);
	const recipients = Array.isArray(draft.recipients) ? draft.recipients : [];
	const dialog = openDialog('cb-welcome-modal', texts.welcomeTitle.replace('%s', summary.dataset.companyName));

	const field = (labelText, control, id) => {
		const group = el('div', 'mb-3');
		const label = el('label', 'form-label', labelText);
		label.htmlFor = id;
		control.id = id;
		group.appendChild(label);
		group.appendChild(control);
		dialog.body.appendChild(group);
	};

	const to = el('div', 'mb-3');
	to.appendChild(el('div', 'form-label', texts.welcomeTo));

	if (recipients.length > 0) {
		to.appendChild(el('div', 'cb-welcome-recipients', recipients.join(', ')));
	}
	else {
		to.appendChild(el('div', 'alert alert-warning py-2 px-3 small mb-0 cb-welcome-nobody', texts.welcomeNobody));
	}

	dialog.body.appendChild(to);

	const cc = el('input', 'form-control cb-welcome-cc');
	cc.type = 'text';
	cc.inputMode = 'email';
	cc.autocomplete = 'off';
	cc.placeholder = 'name@example.com, name@example.com';
	cc.setAttribute('aria-describedby', 'cb-welcome-cc-hint');
	field(texts.welcomeCc, cc, 'cb-welcome-cc');

	const ccHint = el('div', 'form-text cb-welcome-cc-hint', texts.welcomeCcHint);
	ccHint.id = 'cb-welcome-cc-hint';
	cc.after(ccHint);

	const ccError = el('div', 'invalid-feedback cb-welcome-cc-error');
	cc.after(ccError);

	/** @returns {boolean} whether every entry of the copy field is an address; says which is not */
	const checkCc = () => {
		const wrong = cc.value.split(/[,;\s]+/).filter((part) => part !== '').find((part) => !EMAIL.test(part));
		cc.classList.toggle('is-invalid', wrong !== undefined);
		ccError.textContent = (wrong !== undefined) ? texts.welcomeCcInvalid.replace('%s', wrong) : '';
		return (wrong === undefined);
	};

	cc.addEventListener('change', checkCc);
	cc.addEventListener('input', () => {
		if (cc.classList.contains('is-invalid')) {
			checkCc();
		}
	});

	const subject = el('input', 'form-control cb-welcome-subject');
	subject.type = 'text';
	subject.value = draft.subject || '';
	field(texts.welcomeSubject, subject, 'cb-welcome-subject');

	const body = el('textarea', 'form-control cb-welcome-body');
	// As tall as the window leaves room for (admin.css) - the dialog shows whole, without a
	// scrollbar of its own; a longer text scrolls inside the field.
	body.rows = 8;
	body.value = draft.body || '';
	field(texts.welcomeBody, body, 'cb-welcome-body');

	dialog.body.appendChild(el('div', 'form-text cb-welcome-hint', texts.welcomeHint));

	const error = el('div', 'alert alert-danger py-2 px-3 small mt-3 mb-0 cb-welcome-error');
	error.hidden = true;
	dialog.body.appendChild(error);

	dialog.footer.appendChild(dismissButton(texts.cancel, 'btn btn-outline-secondary'));

	const sendButton = el('button', 'btn btn-primary cb-welcome-send-now', texts.welcomeSend);
	sendButton.type = 'button';
	sendButton.disabled = (recipients.length === 0);
	dialog.footer.appendChild(sendButton);

	sendButton.addEventListener('click', async () => {

		error.hidden = true;

		if (!checkCc()) {
			cc.focus();
			return;
		}

		setBusy(sendButton, true);

		const data = new FormData();
		data.append('partner_id', summary.dataset.companyId);
		data.append('cc', cc.value);
		data.append('subject', subject.value);
		data.append('body', body.value);

		const result = await send(summary.dataset.urlSendWelcome, data);

		if (result.success) {
			dialog.hide();
		}
		else {
			setBusy(sendButton, false);
			error.textContent = result.message;
			error.hidden = false;
		}
	});

	dialog.show();
};

// -------------------------------------------------------------------------------------------
// What a member of a buying company may do: role, order limits, AI agents
// -------------------------------------------------------------------------------------------

/**
 * The Employees list's "Change": a dialog with the person's role, both limits and whether they
 * may set up AI agents, filled in. The server applies the storefront's own rule
 * (ConfigboxCommerce2Mandate::setMemberMandate()) and names the field of each refusal; the
 * dialog marks it there. Saved, the list is read again.
 *
 * @param {HTMLElement} button `data-member`: partyId, name, role, limit, monthLimit, agents, agentsHint
 */
const openMemberDialog = (button) => {

	const summary = getSummary();
	const texts = getTexts();
	const member = JSON.parse(button.dataset.member);
	const dialog = openDialog('cb-member-mandate-modal', texts.memberTitle.replace('%s', member.name));
	/** @type {Object<string, HTMLElement>} field name => control */
	const controls = {};

	dialog.body.appendChild(el('p', 'small text-body-secondary mb-4 cb-member-hint', texts.memberHint));

	const error = el('div', 'alert alert-danger py-2 px-3 small mb-3 cb-member-error');
	error.setAttribute('role', 'alert');
	error.hidden = true;
	dialog.body.appendChild(error);

	const row = el('div', 'row g-3');
	dialog.body.appendChild(row);

	/**
	 * @param {string} name the field the server names in its issues
	 * @param {string} labelText
	 * @param {HTMLElement} control
	 * @param {string} [hint]
	 */
	const field = (name, labelText, control, hint) => {
		const col = el('div', 'col-md-6');
		const id = `cb-member-${name}`;
		const label = el('label', 'form-label', labelText);
		label.htmlFor = id;
		control.id = id;
		control.name = name;
		col.appendChild(label);
		col.appendChild(control);
		col.appendChild(el('div', `invalid-feedback cb-member-issue-${name}`));
		if (hint) {
			col.appendChild(el('div', 'form-text', hint));
		}
		row.appendChild(col);
		controls[name] = control;
	};

	const role = el('select', 'form-select');
	Object.entries(texts.memberRoles).forEach(([value, label]) => role.add(new Option(label, value, false, value === member.role)));
	field('member_role', texts.memberRole, role);

	const agents = el('select', 'form-select');
	agents.add(new Option(texts.memberAgentsYes, '1', false, member.agents === '1'));
	agents.add(new Option(texts.memberAgentsNo, '0', false, member.agents === '0'));
	field('agents_allowed', texts.memberAgents, agents, member.agentsHint);

	const amount = (value) => {
		const input = el('input', 'form-control');
		input.type = 'text';
		input.inputMode = 'decimal';
		input.value = value;
		return input;
	};

	field('order_limit_net', `${texts.memberLimit} (${texts.currency})`, amount(member.limit), texts.memberNoLimit);
	field('order_limit_month_net', `${texts.memberMonth} (${texts.currency})`, amount(member.monthLimit), texts.memberNoLimit);

	/** @param {Object<string, string>} issues field => message; marks each on its field */
	const markIssues = (issues) => {
		Object.entries(controls).forEach(([name, control]) => {
			const message = issues[name] || '';
			control.classList.toggle('is-invalid', message !== '');
			control.parentNode.querySelector('.invalid-feedback').textContent = message;
		});
	};

	dialog.footer.appendChild(dismissButton(texts.cancel, 'btn btn-outline-secondary'));

	const save = el('button', 'btn btn-primary cb-member-save', texts.save);
	save.type = 'button';
	dialog.footer.appendChild(save);

	save.addEventListener('click', async () => {

		error.hidden = true;
		markIssues({});
		setBusy(save, true);

		const data = new FormData();
		data.append('partner_id', summary.dataset.companyId);
		data.append('person_party_id', String(member.partyId));
		Object.entries(controls).forEach(([name, control]) => data.append(name, control.value));

		const result = await send(summary.dataset.urlSaveMemberMandate, data);

		if (result.success) {
			dialog.hide();
			refreshPeopleList();
			return;
		}

		setBusy(save, false);
		const issues = result.issues || {};
		markIssues(issues);

		// A refusal that belongs to no field (or a failed request) is said above the fields.
		if (Object.keys(issues).length === 0) {
			error.textContent = result.message;
			error.hidden = false;
		}

		Object.keys(issues).map((name) => controls[name]).find((control) => control)?.focus();
	});

	dialog.show();
};

/**
 * The employees list's "Lift suspension": asks, lifts it in the background, says so in the card
 * and draws the list again.
 *
 * @param {HTMLButtonElement} button
 */
const liftSuspension = async (button) => {

	if (!window.confirm(button.dataset.confirm)) {
		return;
	}

	const summary = getSummary();
	const data = new FormData();
	data.append('partner_id', summary.dataset.companyId);
	data.append('person_party_id', button.dataset.partyId);
	data.append('cb_form_token', summary.dataset.formToken ?? '');

	setBusy(button, true);
	const result = await send(summary.dataset.urlLiftSuspension, data);

	if (result.success) {
		refreshPeopleList();
		return;
	}

	setBusy(button, false);
};

/**
 * A sales partner's person: "Make supervisor" / "Make employee" in their Role cell. Asks first;
 * a refusal (the partner's last supervisor) is said as it is.
 *
 * @param {HTMLButtonElement} button
 */
const changePartnerRole = async (button) => {

	if (!window.confirm(button.dataset.confirm)) {
		return;
	}

	const summary = getSummary();
	const data = new FormData();
	data.append('partner_id', summary.dataset.companyId);
	data.append('person_party_id', button.dataset.partyId);
	data.append('role', button.dataset.role);
	data.append('cb_form_token', summary.dataset.formToken ?? '');

	setBusy(button, true);
	const result = await send(summary.dataset.urlSetPartnerRole, data);

	if (result.success) {
		refreshPeopleList();
		return;
	}

	// send() shows the refusal (the partner's last supervisor) above the list.
	setBusy(button, false);
};

// -------------------------------------------------------------------------------------------
// A sales partner's change request above the form: Decline
// -------------------------------------------------------------------------------------------

/**
 * Declines the request in the background. The form stays as it is, but its fields go back to the
 * record's values (they were filled in with what was asked) and Save no longer applies anything.
 *
 * @param {HTMLButtonElement} button
 */
const declineChange = async (button) => {

	const panel = button.closest('.cb-company-change-panel');
	const result = panel.querySelector('.cb-company-change-result');
	const texts = JSON.parse(panel.dataset.texts);
	const data = new FormData();

	data.append('partner_id', panel.dataset.companyId);
	data.append('decision_note', panel.querySelector('.cb-company-change-note').value);

	setBusy(button, true);

	let answer = null;

	try {
		// Declining changes something: a POST with the session's form token (KenedoController request guards).
		const response = await fetch(withQuery(panel.dataset.urlDecline, 'ajax=1&output_mode=view_only&format=raw'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CB-Form-Token': server.config.formToken || '' } });
		answer = response.ok ? await response.json() : null;
	}
	catch (error) {
		answer = null;
	}

	if (!answer || typeof answer.success !== 'boolean') {
		answer = { success: false, message: texts.failed };
	}

	result.textContent = answer.message;
	result.classList.remove('alert-success', 'alert-danger');
	result.classList.add(answer.success ? 'alert-success' : 'alert-danger');
	result.hidden = false;

	if (!answer.success) {
		setBusy(button, false);
		return;
	}

	panel.querySelector('.cb-company-change-apply')?.remove();
	panel.classList.add('is-declined');
	panel.querySelectorAll('.cb-company-change-how, .cb-company-change-note, .cb-company-change-decline, label[for="cb-company-change-note"]').forEach((node) => {
		node.hidden = true;
	});

	const form = panel.closest('form');
	const current = JSON.parse(panel.dataset.current);

	Object.entries(current).forEach(([name, value]) => {
		const control = form?.querySelector(`[name="${name}"]`);
		if (!control || control.type === 'hidden') {
			return;
		}
		if (control.tomselect) {
			control.tomselect.setValue(value, true);
		}
		control.value = value;
		cbj(control).trigger('change');
	});
};

// -------------------------------------------------------------------------------------------
// The customer group: a sales partner must have one, a direct customer can do without
// -------------------------------------------------------------------------------------------

/**
 * Brings the customer group field in line with the company's type. For a sales partner the field
 * is required and has no "no group" choice: the empty option asks for a group while none is
 * chosen and is gone once one is. For a direct customer the empty option is there and says what
 * it means. The server refuses a sales partner without a group either way (ConfigboxModelCompany).
 *
 * @param {HTMLElement} form the company form
 */
const alignGroupField = (form) => {

	const field = form.querySelector('.cb-field.property-name-customer_group_id');
	const select = field ? field.querySelector('select[name="customer_group_id"]') : null;
	const type = form.querySelector('select[name="company_type"]');

	if (!select || !type) {
		return;
	}

	let definition = {};

	try {
		definition = JSON.parse(field.dataset.propertyDefinition || '{}');
	}
	catch (error) {
		definition = {};
	}

	const required = (type.value === definition.requiredForCompanyType);
	const chosen = (parseInt(select.value, 10) || 0) > 0;
	const wanted = (required && chosen) ? null : (required ? definition.defaultlabelWhenRequired : definition.defaultlabel);
	let empty = select.querySelector('option[value="0"]');
	let changed = (field.classList.contains('required') !== required);

	field.classList.toggle('required', required);

	if (wanted === null && empty) {
		empty.remove();
		changed = true;
	}
	else if (wanted !== null && !empty) {
		empty = new Option(wanted, '0');
		select.prepend(empty);
		changed = true;
	}
	else if (wanted !== null && empty.textContent !== wanted) {
		empty.textContent = wanted;
		changed = true;
	}

	// The searchable dropdown keeps its own copy of the options.
	if (changed && select.tomselect) {
		const value = select.value;
		select.tomselect.clearOptions();
		select.tomselect.sync();
		select.tomselect.setValue(value, true);
		// Emptied, the dropdown leaves a blank option of its own in the select: not a choice of ours.
		select.querySelectorAll('option[value=""]:not(:checked)').forEach((blank) => blank.remove());
	}
};

// -------------------------------------------------------------------------------------------
// The company's address: a state's counties, where the store keeps any
// -------------------------------------------------------------------------------------------

/**
 * Shows the county dropdown only while there is something to choose in it.
 *
 * @param {HTMLSelectElement} county
 */
const showCountyField = (county) => {

	const field = county.closest('.cb-field');

	if (field) {
		const state = county.closest('.cb-form, form')?.querySelector('select[name="state_id"]');
		const hasState = !!state && (parseInt(state.value, 10) || 0) > 0;
		field.classList.toggle('cb-no-counties', !hasState || county.querySelectorAll('option:not([value="0"])').length === 0);
	}
};

/**
 * @param {HTMLSelectElement} state the company form's state dropdown
 */
const loadCounties = async (state) => {

	const county = state.closest('.cb-form, form')?.querySelector('select[name="county_id"]');

	if (!county) {
		return;
	}

	const placeholder = county.dataset.placeholder || county.querySelector('option[value="0"]')?.textContent || '';
	county.replaceChildren(new Option(placeholder, '0'));

	const stateId = parseInt(state.value, 10) || 0;

	if (stateId) {
		try {
			const counties = await server.makeRequest('customerform', 'getCounties', { state_id: stateId });
			(Array.isArray(counties) ? counties : []).forEach((item) => county.add(new Option(item.county_name, String(item.id))));
		}
		catch (error) {
			// Without the list there is no county to choose - the state stands on its own.
		}
	}

	showCountyField(county);
	county.dispatchEvent(new Event('change', { bubbles: true }));
};

const module = {

	/** Per form: a state without counties shows no county dropdown; the group field follows the type. */
	initEach: function() {
		document.querySelectorAll('.view-company select[name="county_id"]').forEach(showCountyField);
		document.querySelectorAll('.view-company .cb-form').forEach(alignGroupField);
	},

	/**
	 * Binds the card once per page: the card itself comes and goes (it is swapped after every
	 * task, and the record is loaded into the page by the admin's navigation), so everything is
	 * delegated from the document.
	 */
	initOnce: function() {

		if (bound) {
			return;
		}

		bound = true;

		// The employees list's "Add a user account": the picker instead of a form.
		kenedo.registerListTaskHandler('pickAccount', async () => {
			openAccountPicker();
		});
		// ...and its "Invite a person": somebody who has no account yet.
		kenedo.registerListTaskHandler('invitePerson', async () => {
			openInvitation();
		});
		// The dialog's form is sent by the invitations module.
		invitations.initOnce();
		// For whoever drives the page (the E2E suite): the card answers clicks from here on.
		document.documentElement.classList.add('cb-company-record-ready');

		document.addEventListener('submit', (event) => {

			const form = event.target.closest ? event.target.closest('.cb-company-summary form.cb-card-action') : null;

			if (!form) {
				return;
			}

			event.preventDefault();

			setBusy(form.querySelector('button[type="submit"]'), true);
			send(form.getAttribute('action'), new FormData(form));
		});

		document.addEventListener('click', (event) => {

			if (!event.target.closest) {
				return;
			}

			const record = event.target.closest('.cb-company-summary a.cb-open-record, .view-company .view-companyusers a.cb-open-record');

			if (record) {
				event.preventDefault();
				openRecord(record);
			}
			else if (event.target.closest('.view-company .cb-company-change-decline')) {
				declineChange(event.target.closest('.cb-company-change-decline'));
			}
			else if (event.target.closest('.view-company .view-companyusers .cb-member-mandate')) {
				event.preventDefault();
				openMemberDialog(event.target.closest('.cb-member-mandate'));
			}
			else if (event.target.closest('.view-company .view-companyusers .cb-partner-role-change')) {
				event.preventDefault();
				changePartnerRole(event.target.closest('.cb-partner-role-change'));
			}
			else if (event.target.closest('.view-company .view-companyusers .cb-member-lift-suspension')) {
				event.preventDefault();
				liftSuspension(event.target.closest('.cb-member-lift-suspension'));
			}
			else if (event.target.closest('.cb-company-summary .cb-send-welcome')) {
				openWelcomeDialog();
			}
			else if (event.target.closest('.cb-company-summary .cb-reset-signin')) {
				openResetSignInDialog(event.target.closest('.cb-reset-signin'));
			}
			else if (event.target.closest('.cb-company-summary .cb-invite-person')) {
				openInvitation();
			}
		});

		// jQuery as well as the DOM: the searchable dropdowns report a choice through jQuery.
		cbj(document).on('change', '.view-company select[name="company_type"], .view-company select[name="customer_group_id"]', function() {
			const form = this.closest('.cb-form');
			if (form) {
				alignGroupField(form);
			}
		});

		// jQuery, not the DOM: the state dropdown's change is triggered through jQuery when the
		// country cascade refills it, and that never reaches a native listener.
		cbj(document).on('change', '.view-company select[name="state_id"]', function() {
			loadCounties(this);
		});
	},

};

export default module;
