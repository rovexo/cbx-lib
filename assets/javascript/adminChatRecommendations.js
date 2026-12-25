/**
 * @module configbox/adminChatRecommendations
 *
 * The Recommendations screen: the list with its tabs, shortcuts and filters, and the page of one
 * recommendation.
 *
 * SAVING. Every save is a form `[data-cbr-form="<task>"]` (the button's `data-cbr-task` goes before it).
 * What is missing is marked before it is sent (configbox/formissues); what the server refuses comes back
 * per field and is marked there, too. The answer holds the recommendation as it is now, which takes the
 * place of what is shown - no page is loaded, and what somebody typed elsewhere on the page stays. When
 * nothing comes back, the form keeps its text and says so.
 *
 * On the list, adding one, bringing in analysed conversations and a change to ticked ones ask for the list
 * again (listAjax) with the filters in use; what is ticked stays ticked.
 *
 * GOING BACK. The browser may put the page back as it was left, without asking the server. It is then
 * brought up to date (onReturn()), or it would show what was changed in between as it used to be.
 *
 * Events (native, bubbling, from the part that changed): `cbr:saved` {task, id, data} and `cbr:list` {}.
 *
 * All wording is server-rendered; the module toggles classes and hidden flags.
 */
define(['bootstrap', 'configbox/server', 'configbox/tomselect', 'configbox/formissues'], function(bootstrap, server, tomselect, formissues) {

	"use strict";

	const CONTROLLER = 'adminchatrecommendations';
	const VIEW = '.view-adminchatrecommendations';

	/** @returns {string} what is said when no answer comes back */
	const getFailedText = () => document.querySelector(VIEW)?.dataset.textFailed ?? '';

	/**
	 * What a fresh piece of the page needs: its searches over accounts and its forms' checks.
	 *
	 * @param {HTMLElement} root
	 */
	const enhance = (root) => {
		root.querySelectorAll('select[data-picker-search-url]').forEach((select) => tomselect.enhance(select));
		root.querySelectorAll('form[data-form-issues]').forEach((form) => formissues.watch(form));
	};

	/**
	 * @param {HTMLElement|null} box
	 * @param {string} text '' hides it
	 */
	const say = (box, text) => {
		if (box) {
			box.textContent = text;
			box.hidden = (text === '');
		}
	};

	/**
	 * @param {HTMLElement|null} button
	 * @param {boolean} busy
	 */
	const setBusy = (button, busy) => {
		if (button) {
			button.classList.toggle('cbr-running', busy);
			button.disabled = busy;
			button.setAttribute('aria-busy', busy ? 'true' : 'false');
		}
	};

	/**
	 * Closes a dialog and waits until it is gone: replaced while it fades, its backdrop would stay.
	 *
	 * @param {HTMLElement|null} dialog
	 * @returns {Promise<void>}
	 */
	const closeDialog = (dialog) => new Promise((resolve) => {
		const modal = dialog ? bootstrap.Modal.getInstance(dialog) : null;
		if (!modal || !dialog.classList.contains('show')) {
			resolve();
			return;
		}
		// Bootstrap 5's events are native, with dots in their names.
		dialog.addEventListener('hidden.bs.modal', () => {
			modal.dispose();
			resolve();
		}, { once: true });
		modal.hide();
	});

	/** @returns {string} what tells a form from the others, also after the page was rendered again */
	const getFormKey = (form) => `${form.dataset.cbrForm}/${form.querySelector('[name="status"]')?.value ?? ''}`;

	/** @returns {boolean} whether somebody changed the text field since it was rendered */
	const isChanged = (field) => field.value !== field.defaultValue;

	/**
	 * What was typed into the other forms and is not saved yet.
	 *
	 * @param {HTMLElement} root
	 * @param {HTMLFormElement} savedForm
	 * @returns {Map<string, Map<string, string>>}
	 */
	const collectUnsaved = (root, savedForm) => {
		const unsaved = new Map();
		root.querySelectorAll('form[data-cbr-form]').forEach((form) => {
			if (form === savedForm) {
				return;
			}
			const fields = new Map();
			form.querySelectorAll('textarea[name], input[type="text"][name], input[type="date"][name]').forEach((field) => {
				if (isChanged(field)) {
					fields.set(field.name, field.value);
				}
			});
			if (fields.size) {
				unsaved.set(getFormKey(form), fields);
			}
		});
		return unsaved;
	};

	/**
	 * @param {HTMLElement} root
	 * @param {Map<string, Map<string, string>>} unsaved
	 */
	const putUnsavedBack = (root, unsaved) => {
		root.querySelectorAll('form[data-cbr-form]').forEach((form) => {
			unsaved.get(getFormKey(form))?.forEach((value, name) => {
				const field = Array.from(form.elements).find((element) => element.name === name);
				if (!field) {
					return;
				}
				const quote = field.closest('[data-cbr-vendor-quote]');
				if (quote && value === '') {
					toggleQuote(quote.querySelector('[data-cbr-quote-remove]'));
				}
				else {
					field.value = value;
				}
			});
		});
	};

	/**
	 * Puts the recommendation as the server has it now in place.
	 *
	 * @param {string} html '' when the user does not see it any more (handed to somebody else)
	 * @param {HTMLFormElement|null} savedForm
	 */
	const showDetail = (html, savedForm) => {
		const holder = document.querySelector('[data-cbr-detail]');
		if (!holder) {
			return;
		}
		if (!html) {
			window.location.assign(document.querySelector('[data-cbr-back]').href);
			return;
		}
		const unsaved = collectUnsaved(holder, savedForm);
		holder.querySelectorAll('select').forEach((select) => select.tomselect?.destroy());
		holder.innerHTML = html;
		putUnsavedBack(holder, unsaved);
		enhance(holder);
	};

	/**
	 * Asks for the list as it is now, with the tab and the filters in use.
	 *
	 * @returns {Promise<void>}
	 */
	const refreshList = async () => {

		const content = document.querySelector('[data-cbr-content]');

		if (!content) {
			return;
		}

		const query = JSON.parse(content.querySelector('[data-cbr-query]')?.dataset.cbrQuery || '{}');
		const ticked = getTicked().map((box) => box.value);
		content.classList.add('cbr-content--busy');

		try {
			const response = await server.request(CONTROLLER, 'listAjax', query);
			if (response.ok && response.data.listHtml) {
				content.innerHTML = response.data.listHtml;
				restoreGroups();
				content.querySelectorAll('[data-cbr-select]').forEach((box) => { box.checked = ticked.includes(box.value); });
				showSelection();
				content.dispatchEvent(new CustomEvent('cbr:list', { bubbles: true }));
			}
		}
		finally {
			content.classList.remove('cbr-content--busy');
		}
	};

	/**
	 * Saves a form.
	 *
	 * @param {HTMLFormElement} form
	 * @param {HTMLElement|null} button The one pressed
	 * @returns {Promise<void>}
	 */
	const save = async (form, button) => {

		if (form.dataset.cbrSaving === '1') {
			return;
		}

		const task = button?.dataset.cbrTask || form.dataset.cbrForm;
		const detail = document.querySelector('[data-cbr-detail-rec]');
		const isCreate = (task === 'createAjax');
		const isSelected = form.matches('[data-cbr-selected-form]');
		const data = {};

		new FormData(form).forEach((value, key) => { data[key] = value; });

		if (isSelected) {
			data.recommendation_ids = getTicked().map((box) => box.value).join(',');
		}
		else if (!isCreate) {
			data.recommendation_id = detail?.dataset.cbrDetailRec ?? 0;
		}

		const summary = form.querySelector('[data-form-issues-summary]') ?? document.querySelector('[data-cbr-detail-error]');

		form.dataset.cbrSaving = '1';
		setBusy(button, true);
		say(summary, '');
		say(document.querySelector('[data-cbr-detail-error]'), '');
		say(document.querySelector('[data-cbr-detail-message]'), '');

		try {

			const response = await server.request(CONTROLLER, task, data);
			const answer = response.data ?? {};

			if (!response.ok && !answer.detailHtml) {
				const errors = (response.errors ?? []).join(' ');
				if (form.matches('[data-form-issues]')) {
					openFoldsOf(form, answer.issues);
					formissues.show(form, answer.issues ?? null, errors || getFailedText());
				}
				const said = errors || Object.values(answer.issues ?? {}).join(' ');
				if (!form.querySelector('[aria-invalid="true"]') && summary?.hidden) {
					say(summary, said || getFailedText());
				}
				else if (errors && summary?.hidden) {
					say(summary, errors);
				}
				return;
			}

			await closeDialog(form.closest('.modal'));

			if (isCreate) {
				await afterCreate(form, answer);
				return;
			}

			if (isSelected) {
				await afterSelected(form, task, answer);
				return;
			}

			showDetail(answer.detailHtml ?? '', form);

			const fresh = document.querySelector('[data-cbr-detail-rec]');

			if (!fresh) {
				return;
			}

			// The software vendor's hub may refuse it: the page shows where it stands, and why.
			if (response.ok) {
				say(fresh.querySelector('[data-cbr-detail-message]'), answer.message ?? '');
			}
			else {
				say(fresh.querySelector('[data-cbr-detail-error]'), (response.errors ?? []).join(' ') || getFailedText());
			}

			(response.ok ? fresh.querySelector('[data-cbr-detail-message]') : fresh.querySelector('[data-cbr-detail-error]'))?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
			fresh.dispatchEvent(new CustomEvent('cbr:saved', { bubbles: true, detail: { task: task, id: answer.id, data: answer } }));
		}
		catch (error) {
			say(summary, getFailedText() || error.message);
			summary?.scrollIntoView({ block: 'nearest' });
		}
		finally {
			delete form.dataset.cbrSaving;
			setBusy(button, false);
		}
	};

	/**
	 * A field the server refused may stand in a part that is closed: it is opened, so the mark can show.
	 *
	 * @param {HTMLFormElement} form
	 * @param {Object<string, string>|undefined} issues
	 */
	const openFoldsOf = (form, issues) => {
		Object.keys(issues ?? {}).forEach((name) => {
			Array.from(form.elements).find((element) => element.name === name)?.closest('details')?.setAttribute('open', '');
		});
	};

	/**
	 * One was added: the list shows it, and a line above it says so with the way to it.
	 *
	 * @param {HTMLFormElement} form
	 * @param {Object} answer
	 * @returns {Promise<void>}
	 */
	const afterCreate = async (form, answer) => {

		form.reset();
		form.querySelectorAll('select').forEach((select) => select.tomselect?.clear(true));
		form.querySelector('[data-cbr-create-more]')?.removeAttribute('open');
		formissues.clear(form);

		await refreshList();

		const box = document.querySelector('[data-cbr-message]');
		const row = document.querySelector(`[data-cbr-list] [data-cbr-rec="${answer.id}"]`);

		if (box) {
			const link = document.createElement('a');
			link.href = answer.url;
			link.textContent = answer.message;
			box.replaceChildren(link);
			box.classList.remove('cbr-note--warning');
			box.hidden = false;
			box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}

		if (row) {
			row.closest('details')?.setAttribute('open', '');
			revealIfHidden(row);
			row.classList.add('cbr-row--new');
		}

		(row ?? box)?.dispatchEvent(new CustomEvent('cbr:saved', { bubbles: true, detail: { task: 'createAjax', id: answer.id, data: answer } }));
	};

	/**
	 * Something was done with the ticked ones: the list as it is now, and a line above it. Those it was not
	 * done for are named with the reason and stay ticked.
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} task
	 * @param {{done: number[], failed: {id: number, title: string, message: string}[], message: string, failedMessage: string}} answer
	 * @returns {Promise<void>}
	 */
	const afterSelected = async (form, task, answer) => {

		form.reset();
		formissues.clear(form);

		const done = answer.done.map(String);
		getTicked().forEach((box) => { box.checked = !done.includes(box.value); });

		await refreshList();

		const box = document.querySelector('[data-cbr-message]');

		if (box) {
			const parts = [document.createElement('strong')];
			parts[0].textContent = answer.message;
			if (answer.failed.length) {
				const why = document.createElement('p');
				why.textContent = answer.failedMessage;
				const list = document.createElement('ul');
				answer.failed.forEach((item) => {
					const line = document.createElement('li');
					line.textContent = `${item.title} – ${item.message}`;
					list.append(line);
				});
				parts.push(why, list);
			}
			box.replaceChildren(...parts);
			box.classList.toggle('cbr-note--warning', answer.failed.length > 0);
			box.hidden = false;
			box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}

		(document.querySelector('[data-cbr-content]') ?? document).dispatchEvent(new CustomEvent('cbr:saved', { bubbles: true, detail: { task: task, id: 0, data: answer } }));
	};

	/* ---- the list ------------------------------------------------------- */

	/** @returns {HTMLInputElement[]} */
	const getTicked = () => Array.from(document.querySelectorAll('[data-cbr-select]:checked'));

	/** @returns {string} where this tab's opened groups are remembered while the browser tab lives */
	const getGroupsKey = () => `cbrGroups:${document.querySelector('[data-cbr-section]')?.dataset.cbrSection ?? ''}`;

	/** @returns {string[]} */
	const readGroups = () => {
		try {
			return JSON.parse(window.sessionStorage.getItem(getGroupsKey()) || '[]');
		}
		catch (error) {
			return [];
		}
	};

	/**
	 * @param {string} key
	 * @param {boolean} open
	 */
	const rememberGroup = (key, open) => {
		try {
			const keys = readGroups().filter((other) => other !== key);
			window.sessionStorage.setItem(getGroupsKey(), JSON.stringify(open ? keys.concat(key) : keys));
		}
		catch (error) {
			// No storage (private window): the groups open as the server says.
		}
	};

	/** @param {HTMLElement} button "Show the other N" */
	const reveal = (button) => {
		const target = document.getElementById(button.dataset.cbrReveal);
		if (target) {
			target.hidden = false;
			button.setAttribute('aria-expanded', 'true');
		}
	};

	/** @param {HTMLElement} row One that may stand behind "Show the other N" */
	const revealIfHidden = (row) => {
		const hidden = row.closest('ol[hidden]');
		if (hidden) {
			reveal(document.querySelector(`[data-cbr-reveal="${hidden.id}"]`));
		}
	};

	/** What was opened on this tab before - also when somebody comes back from a recommendation. */
	const restoreGroups = () => {
		readGroups().forEach((key) => {
			document.querySelector(`details[data-cbr-group="${key}"]`)?.setAttribute('open', '');
			const button = document.querySelector(`[data-cbr-reveal="${key}"]`);
			if (button) {
				reveal(button);
			}
		});
	};

	/** The strip over the list: with something ticked it says how many and offers what can be done with them. */
	const showSelection = () => {

		const bar = document.querySelector('[data-cbr-selection]');

		if (!bar) {
			return;
		}

		const ticked = getTicked();
		const numbers = ticked.map((box) => `#${box.value}`).join(', ');

		bar.closest('[data-cbr-strip]')?.classList.toggle('cbr-strip--selecting', ticked.length > 0);
		bar.querySelector('[data-cbr-selection-count]').textContent = getCountText(bar, ticked.length);
		bar.querySelector('[data-cbr-selection-all]').disabled = (ticked.length === document.querySelectorAll('[data-cbr-select]').length);
		bar.querySelectorAll('[data-cbr-prompt]').forEach((button) => {
			button.setAttribute('data-cb-assistant-prompt', button.dataset.cbrPrompt.replace('{numbers}', numbers));
		});
	};

	/**
	 * @param {HTMLElement} element With data-text-one and data-text-many
	 * @param {number} count
	 * @returns {string}
	 */
	const getCountText = (element, count) => ((count === 1) ? element.dataset.textOne : element.dataset.textMany.replace('%s', String(count)));

	/** @param {HTMLElement} dialog One that asks about the ticked recommendations: how many, and which */
	const fillSelectedDialog = (dialog) => {
		const ticked = getTicked();
		const title = dialog.querySelector('[data-cbr-selected-title]');
		title.textContent = getCountText(title, ticked.length);
		dialog.querySelector('[data-cbr-selected-list]').replaceChildren(...ticked.map((box) => {
			const line = document.createElement('li');
			line.textContent = box.closest('[data-cbr-rec]').querySelector('.cbr-row-title').textContent;
			return line;
		}));
		formissues.clear(dialog.querySelector('form'));
	};

	/**
	 * The browser put the page back as it was left: what is busy or open since then is taken back, and what
	 * is shown comes from the server again. Without an answer it stays as it is.
	 *
	 * @returns {Promise<void>}
	 */
	const onReturn = async () => {

		document.querySelectorAll('.cbr-running').forEach((button) => setBusy(button, false));
		await Promise.all(Array.from(document.querySelectorAll('.cbr-modal.show')).map(closeDialog));

		const detail = document.querySelector('[data-cbr-detail-rec]');

		try {
			if (!detail) {
				await refreshList();
				return;
			}
			const response = await server.request(CONTROLLER, 'detailAjax', { recommendation_id: detail.dataset.cbrDetailRec });
			if (response.ok && response.data.detailHtml) {
				showDetail(response.data.detailHtml, null);
			}
		}
		catch (error) {
			// Offline: what was there still is.
		}
	};

	/** @param {HTMLFormElement} form The dialog Filters: every filter in use goes into the address */
	const applyFilters = (form) => {
		// The screen's routed address plus the filters - the same on every platform.
		const url = new URL(form.dataset.cbrBaseUrl, window.location.href);
		new FormData(form).forEach((value, key) => {
			if (String(value) !== '' && !(key === 'f_status' && value === 'active') && !(key === 'filter_source' && value === 'both')) {
				url.searchParams.set(key, String(value));
			}
		});
		setBusy(form.querySelector('[type="submit"]'), true);
		window.location.assign(url.toString());
	};

	/** @param {HTMLElement} button Takes a quote out of what goes to the vendor, and back in */
	const toggleQuote = (button) => {
		const wrap = button.closest('[data-cbr-vendor-quote]');
		const field = wrap.querySelector('textarea');
		const removed = wrap.classList.toggle('cbr-vendor-quote--removed');
		button.setAttribute('aria-pressed', removed ? 'true' : 'false');
		field.readOnly = removed;
		if (removed) {
			field.dataset.cbrKept = field.value;
			field.value = '';
		}
		else {
			field.value = field.dataset.cbrKept ?? '';
		}
	};

	/**
	 * @exports configbox/adminChatRecommendations
	 */
	const module = {

		initRecommendationsOnce: function() {

			document.addEventListener('submit', (event) => {

				const form = event.target;

				if (form.matches?.('[data-cbr-filters]')) {
					event.preventDefault();
					applyFilters(form);
				}
				else if (form.matches?.('form[data-cbr-form]')) {
					event.preventDefault();
					save(form, event.submitter ?? form.querySelector('[type="submit"]'));
				}
			});

			document.addEventListener('click', (event) => {

				const find = (selector) => event.target.closest?.(selector);

				const opener = find('[data-cbr-dialog]');
				if (opener) {
					const dialog = document.querySelector(opener.dataset.cbrDialog);
					if (dialog) {
						enhance(dialog);
						if (dialog.matches('[data-cbr-selected-dialog]')) {
							fillSelectedDialog(dialog);
						}
						dialog.addEventListener('shown.bs.modal', () => {
							dialog.querySelector('.modal-body textarea, .modal-body input[type="text"]:not([role="combobox"])')?.focus();
						}, { once: true });
						bootstrap.Modal.getOrCreateInstance(dialog).show();
					}
					return;
				}

				const more = find('[data-cbr-reveal]');
				if (more) {
					reveal(more);
					rememberGroup(more.dataset.cbrReveal, true);
					document.getElementById(more.dataset.cbrReveal)?.querySelector('a, input')?.focus();
					return;
				}

				const quote = find('[data-cbr-quote-remove]');
				if (quote) {
					toggleQuote(quote);
					return;
				}

				if (find('[data-cbr-selection-clear], [data-cbr-selection-all]')) {
					const tick = Boolean(find('[data-cbr-selection-all]'));
					document.querySelectorAll('[data-cbr-select]').forEach((box) => { box.checked = tick; });
					showSelection();
					return;
				}

				if (find('[data-cadv-reconcile]')) {
					module.onReconcile(find('[data-cadv-reconcile]'));
					return;
				}

				if (find('[data-cadv-relay-preview]')) {
					module.onRelayPreview(find('[data-cadv-relay-preview]'));
				}
			});

			document.addEventListener('change', (event) => {

				if (event.target.matches?.('[data-cbr-select]')) {
					showSelection();
				}

				// Somebody searched for goes before the people offered - and one of those takes it back.
				const form = event.target.closest?.('[data-cbr-assign-form]');
				if (form) {
					const other = form.querySelector('[data-cbr-assign-other]');
					if (event.target.name === 'user_id' && other.value !== '') {
						if (other.tomselect) {
							other.tomselect.clear(true);
						}
						other.value = '';
					}
					form.querySelector('.cbr-people').classList.toggle('cbr-people--other', other.value !== '');
				}
			});

			window.addEventListener('pageshow', (event) => {
				if (event.persisted && document.querySelector(VIEW)) {
					onReturn();
				}
			});

			// `toggle` does not bubble.
			document.addEventListener('toggle', (event) => {
				if (event.target.matches?.('details[data-cbr-group]')) {
					rememberGroup(event.target.dataset.cbrGroup, event.target.open);
				}
			}, true);
		},

		/** Per render of the view: also when the back office loaded it into the page. */
		initRecommendationsEach: function() {
			document.querySelectorAll(VIEW).forEach((view) => {
				enhance(view);
				view.dataset.cbrReady = '1';
			});
			restoreGroups();
			showSelection();
		},

		/**
		 * What would be sent to the software vendor, without sending it.
		 *
		 * @param {HTMLElement} button
		 * @returns {Promise<void>}
		 */
		onRelayPreview: async function(button) {

			const box = document.querySelector('[data-cadv-relay-preview-box]');
			const error = document.querySelector('.cadv-relay-error');

			setBusy(button, true);
			say(error, '');

			try {

				const response = await server.request(CONTROLLER, 'relayPreviewAjax', {});

				if (!response.ok) {
					say(error, response.errors.join(' '));
					return;
				}

				box.querySelector('.cadv-relay-json').textContent = (response.data.due === 0) ? box.dataset.textNothing : JSON.stringify(response.data.payload, null, 2);
				say(box.querySelector('.cadv-relay-preview-more'), response.data.note ?? '');
				box.hidden = false;
				box.open = true;
			}
			catch (caught) {
				say(error, caught.message);
			}
			finally {
				setBusy(button, false);
			}
		},

		/**
		 * Brings analysed conversations into the list, then shows it as it is.
		 *
		 * @param {HTMLElement} button
		 * @returns {Promise<void>}
		 */
		onReconcile: async function(button) {

			const error = document.querySelector('[data-cbr-foldin-error]');

			setBusy(button, true);
			say(error, '');

			try {

				const response = await server.request(CONTROLLER, 'reconcileAjax', {});

				if (!response.ok) {
					say(error, response.errors.join(' '));
					return;
				}

				await refreshList();
				say(document.querySelector('[data-cbr-message]'), response.data.message ?? '');
			}
			catch (caught) {
				say(error, caught.message);
			}
			finally {
				setBusy(button, false);
			}
		},

	};

	return module;

});
