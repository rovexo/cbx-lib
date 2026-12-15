/**
 * @module configbox/adminChatRecommendations
 *
 * The Recommendations screen (3.8.290): the filters reload the list (every filter is in the address);
 * a row opens the detail in a dialog (detailAjax); the detail's controls - status, hand over with a
 * deadline, notes, the review for the software vendor - each call one task and put the server's
 * answer in place: the detail rendered again and the row of the list rendered again. A recommendation
 * of one's own is added in a second dialog. For who reads the journal also: folding in, the relay
 * preview, the brief's copy button, the links that open a section under the list.
 *
 * All wording is server-rendered (each button carries its idle and busy label); the module toggles
 * classes and hidden flags, so nothing here needs translating. Every control shows a busy state.
 */
define(['cbj', 'bootstrap', 'configbox/server', 'configbox/tomselect'], function(cbj, bootstrap, server, tomselect) {

	"use strict";

	/** @type {number} The recommendation the detail dialog shows */
	let currentId = 0;

	/**
	 * @param {HTMLElement} root
	 */
	const enhancePickers = (root) => {
		root.querySelectorAll('select[data-picker-search-url]').forEach((select) => tomselect.enhance(select));
	};

	/**
	 * The address with ?rec= set or removed - so a reload, and the e-mails' links, show the same.
	 *
	 * @param {number} id 0 removes it
	 */
	const setAddressRec = (id) => {
		const url = new URL(window.location.href);
		if (id) {
			url.searchParams.set('rec', String(id));
		}
		else {
			url.searchParams.delete('rec');
		}
		window.history.replaceState(null, '', url.toString());
	};

	/**
	 * Puts a row rendered by the server in place of the old one ('' takes it away).
	 *
	 * @param {number} id
	 * @param {string} html
	 */
	const replaceRow = (id, html) => {
		const row = document.querySelector(`[data-cbr-list] [data-cbr-rec="${id}"]`);
		if (!row) {
			return;
		}
		if (!html) {
			row.remove();
			return;
		}
		const holder = document.createElement('ol');
		holder.innerHTML = html.trim();
		const fresh = holder.firstElementChild;
		if (fresh) {
			fresh.classList.add('cbr-row--updated');
			row.replaceWith(fresh);
			window.setTimeout(() => fresh.classList.remove('cbr-row--updated'), 1500);
		}
	};

	/**
	 * @param {HTMLElement} body The dialog's body
	 * @param {string} html
	 */
	const showDetail = (body, html) => {
		body.innerHTML = html;
		enhancePickers(body);
	};

	/**
	 * @param {HTMLElement} detail
	 * @param {string[]} errors
	 */
	const showError = (detail, errors) => {
		const box = detail?.querySelector('[data-cbr-detail-error]');
		if (box) {
			box.textContent = errors.join(' ');
			box.hidden = false;
			box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}
	};

	/**
	 * What a task sends, read from the detail's fields.
	 *
	 * @param {string} task
	 * @param {HTMLElement} button
	 * @param {HTMLElement} detail
	 * @returns {Object|null} null when something has to be filled in first (the message is shown)
	 */
	const collect = (task, button, detail) => {

		const data = { recommendation_id: currentId };
		const field = (name) => detail.querySelector(`[name="${name}"]`);

		switch (task) {

			case 'statusAjax':
			case 'vendorKeepAjax': {
				const note = field('status_note');
				data.note = note ? note.value.trim() : '';
				if (task === 'statusAjax') {
					data.status = button.dataset.cbrStatus;
				}
				if (button.hasAttribute('data-cbr-needs-note') && data.note === '') {
					note?.classList.add('is-invalid');
					note?.focus();
					return null;
				}
				return data;
			}

			case 'assignAjax': {
				if (button.dataset.cbrUser) {
					data.user_id = button.dataset.cbrUser;
					return data;
				}
				const quick = field('assignee_quick');
				let userId = quick ? quick.value : '0';
				if (userId === 'other') {
					userId = field('assignee_search')?.value ?? '';
					if (!userId) {
						field('assignee_search')?.tomselect?.focus();
						return null;
					}
				}
				data.user_id = userId;
				data.deadline = field('deadline')?.value ?? '';
				data.note = field('assign_note')?.value.trim() ?? '';
				return data;
			}

			case 'noteAjax': {
				const note = field('note_text');
				data.note = note ? note.value.trim() : '';
				if (data.note === '') {
					note?.classList.add('is-invalid');
					note?.focus();
					return null;
				}
				return data;
			}

			case 'vendorReviseAjax':
			case 'vendorSendAjax': {
				const vendor = detail.querySelector('[data-cbr-vendor]');
				if (!vendor) {
					return data;
				}
				vendor.querySelectorAll('input[name], textarea[name]').forEach((input) => {
					data[input.name] = input.value;
				});
				return data;
			}
		}

		return data;
	};

	/**
	 * Runs a task of the detail, with the button's busy state, and puts the answer in place.
	 *
	 * @param {HTMLElement} button
	 * @returns {Promise<void>}
	 */
	const runTask = async (button) => {

		const detail = button.closest('[data-cbr-detail-rec]');
		const body = button.closest('[data-cbr-detail-body]');
		const task = button.dataset.cbrTask;

		if (!detail || !body || button.classList.contains('cbr-running')) {
			return;
		}

		detail.querySelector('[data-cbr-detail-error]')?.setAttribute('hidden', '');
		detail.querySelector('[data-cbr-detail-message]')?.setAttribute('hidden', '');

		const data = collect(task, button, detail);

		if (data === null) {
			return;
		}

		const buttons = detail.querySelectorAll('[data-cbr-task]');
		button.classList.add('cbr-running');
		buttons.forEach((other) => { other.disabled = true; });

		try {

			// Sending reads what is in the fields: they are saved first, so what leaves is what was read.
			if (button.dataset.cbrSaveFirst) {
				const saved = await server.request('adminchatrecommendations', button.dataset.cbrSaveFirst, collect(button.dataset.cbrSaveFirst, button, detail));
				if (!saved.ok) {
					showError(detail, saved.errors);
					return;
				}
			}

			const response = await server.request('adminchatrecommendations', task, data);

			if (response.data && response.data.detailHtml) {
				showDetail(body, response.data.detailHtml);
				replaceRow(currentId, response.data.rowHtml ?? '');
			}

			const fresh = body.querySelector('[data-cbr-detail-rec]');

			if (!response.ok) {
				showError(fresh ?? detail, response.errors);
				return;
			}

			if (response.data.message && fresh) {
				const message = fresh.querySelector('[data-cbr-detail-message]');
				if (message) {
					message.textContent = response.data.message;
					message.hidden = false;
				}
			}

		}
		catch (error) {
			showError(detail, [error.message]);
		}
		finally {
			button.classList.remove('cbr-running');
			if (document.body.contains(button)) {
				buttons.forEach((other) => { other.disabled = false; });
			}
		}
	};

	/**
	 * Opens the detail of one recommendation.
	 *
	 * @param {number} id
	 * @returns {Promise<void>}
	 */
	const openDetail = async (id) => {

		const dialog = document.querySelector('[data-cbr-detail]');

		if (!dialog || !id) {
			return;
		}

		const body = dialog.querySelector('[data-cbr-detail-body]');
		const view = dialog.closest('.view-adminchatrecommendations');
		currentId = id;

		body.innerHTML = '';
		const loading = document.createElement('div');
		loading.className = 'cbr-detail-loading';
		loading.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> ';
		loading.appendChild(document.createTextNode(view?.dataset.textLoading ?? ''));
		body.appendChild(loading);

		bootstrap.Modal.getOrCreateInstance(dialog).show();
		setAddressRec(id);

		try {
			const response = await server.request('adminchatrecommendations', 'detailAjax', { recommendation_id: id });
			if (!response.ok) {
				body.textContent = response.errors.join(' ');
				return;
			}
			showDetail(body, response.data.detailHtml);
		}
		catch (error) {
			body.textContent = error.message;
		}
	};

	/**
	 * @exports configbox/adminChatRecommendations
	 */
	const module = {

		initRecommendationsOnce: function() {

			// The filters: a change reloads the list (a GET form), with the spinner meanwhile.
			document.addEventListener('change', (event) => {
				const input = event.target;
				if (input.matches?.('[data-cbr-autosubmit]')) {
					const form = input.closest('form');
					form.classList.add('cbr-filters--busy');
					// The screen's routed address plus the filters - the same on every platform.
					const url = new URL(form.dataset.cbrBaseUrl, window.location.href);
					new FormData(form).forEach((value, key) => {
						if (!['option', 'controller', 'filter_source'].includes(key) && String(value) !== '' && !(key === 'f_status' && value === 'active')) {
							url.searchParams.set(key, String(value));
						}
					});
					window.location.assign(url.toString());
				}
			});

			document.addEventListener('click', (event) => {

				const open = event.target.closest?.('[data-cbr-open]');
				if (open) {
					openDetail(parseInt(open.dataset.cbrOpen, 10));
					return;
				}

				const task = event.target.closest?.('[data-cbr-task]');
				if (task) {
					runTask(task);
					return;
				}

				// Taking a visitor's quote out of what goes to the vendor - and back.
				const remove = event.target.closest?.('[data-cbr-quote-remove]');
				if (remove) {
					const wrap = remove.closest('[data-cbr-vendor-quote]');
					const text = wrap.querySelector('textarea');
					if (wrap.classList.toggle('cbr-vendor-quote--removed')) {
						text.dataset.cbrKept = text.value;
						text.value = '';
						text.readOnly = true;
					}
					else {
						text.value = text.dataset.cbrKept ?? '';
						text.readOnly = false;
					}
					return;
				}

				if (event.target.closest?.('[data-cbr-create-open]')) {
					const dialog = document.querySelector('[data-cbr-create]');
					if (dialog) {
						enhancePickers(dialog);
						bootstrap.Modal.getOrCreateInstance(dialog).show();
					}
				}
			});

			// "Somebody else…" shows the search over every account.
			document.addEventListener('change', (event) => {
				if (event.target.matches?.('[data-cbr-assignee-quick]')) {
					const other = event.target.closest('[data-cbr-assign-form]').querySelector('[data-cbr-assignee-other]');
					other.hidden = (event.target.value !== 'other');
					if (!other.hidden) {
						other.querySelector('select')?.tomselect?.focus();
					}
				}
			});

			document.addEventListener('input', (event) => {
				if (event.target.classList?.contains('is-invalid')) {
					event.target.classList.remove('is-invalid');
				}
			});

			// A recommendation of one's own.
			document.addEventListener('submit', async (event) => {

				const form = event.target.closest?.('[data-cbr-create-form]');

				if (!form) {
					return;
				}

				event.preventDefault();

				const submit = form.querySelector('[data-cbr-create-submit]');
				const error = form.querySelector('[data-cbr-create-error]');
				const title = form.querySelector('[name="title"]');

				if (title.value.trim() === '') {
					title.classList.add('is-invalid');
					title.focus();
					return;
				}

				if (submit.classList.contains('cbr-running')) {
					return;
				}

				submit.classList.add('cbr-running');
				submit.disabled = true;
				error.hidden = true;

				const data = {};
				new FormData(form).forEach((value, key) => { data[key] = value; });

				try {
					const response = await server.request('adminchatrecommendations', 'createAjax', data);
					if (!response.ok) {
						error.textContent = response.errors.join(' ');
						error.hidden = false;
						return;
					}
					// The list is sorted by the server: show it again, with the new one open.
					const url = new URL(window.location.href);
					url.searchParams.set('rec', String(response.data.id));
					window.location.assign(url.toString());
				}
				catch (caught) {
					error.textContent = caught.message;
					error.hidden = false;
				}
				finally {
					submit.classList.remove('cbr-running');
					submit.disabled = false;
				}
			});

			// The journal's tools.
			cbj(document).on('click', '[data-cadv-reconcile]', module.onReconcile);
			cbj(document).on('click', '[data-cadv-relay-preview]', module.onRelayPreview);
			cbj(document).on('click', '[data-cadv-copy]', module.onCopyBrief);
			cbj(document).on('click', '[data-cadv-open-section]', function() {
				const key = cbj(this).attr('data-cadv-open-section');
				cbj('[data-cadv-section="' + key + '"]').prop('open', true);
			});
		},

		/**
		 * Per render of the view: the dialog's closing takes ?rec= out of the address, and a ?rec= in
		 * it (an e-mail's link) opens that recommendation.
		 */
		initRecommendationsEach: function() {

			const dialog = document.querySelector('[data-cbr-detail]');

			if (dialog && !dialog.dataset.cbrBound) {
				dialog.dataset.cbrBound = '1';
				// Bootstrap 5's events are native, with dots in their names.
				dialog.addEventListener('hidden.bs.modal', () => {
					currentId = 0;
					setAddressRec(0);
				});
			}

			const view = document.querySelector('.view-adminchatrecommendations[data-cadv-open-rec]');
			const openId = view ? parseInt(view.dataset.cadvOpenRec, 10) : 0;

			if (openId > 0 && !view.dataset.cbrOpened) {
				view.dataset.cbrOpened = '1';
				openDetail(openId);
			}
		},

		/**
		 * The relay's preview: the exact envelope that would be sent, without sending.
		 *
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onRelayPreview: async function(event) {

			const button = cbj(event.currentTarget);
			const panel = button.closest('.cadv-relay');
			const box = panel.find('[data-cadv-relay-preview-box]');

			if (button.hasClass('cadv-running')) {
				return;
			}

			button.addClass('cadv-running').prop('disabled', true);
			panel.find('.cadv-relay-error').text('');

			try {

				const response = await server.request('adminchatrecommendations', 'relayPreviewAjax', {});

				if (!response.ok) {
					panel.find('.cadv-relay-error').text(response.errors.join(' '));
					return;
				}

				if (response.data.due === 0) {
					box.find('.cadv-relay-json').text(box.attr('data-text-nothing'));
				}
				else {
					box.find('.cadv-relay-json').text(JSON.stringify(response.data.payload, null, 2));
				}

				const more = box.find('.cadv-relay-preview-more');
				more.text(response.data.note ?? '');
				more.prop('hidden', !response.data.note);

				box.prop('hidden', false);
				box.prop('open', true);

			}
			catch (error) {
				panel.find('.cadv-relay-error').text(error.message);
			}
			finally {
				button.removeClass('cadv-running').prop('disabled', false);
			}

		},

		/**
		 * Folds analysed-but-unreconciled conversations into the list, then reloads.
		 *
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onReconcile: async function(event) {

			const button = cbj(event.currentTarget);

			if (button.hasClass('cadv-running')) {
				return;
			}

			button.addClass('cadv-running').prop('disabled', true);
			cbj('.cadv-reconcile-error').text('');

			try {

				const response = await server.request('adminchatrecommendations', 'reconcileAjax', {});

				if (!response.ok) {
					cbj('.cadv-reconcile-error').text(response.errors.join(' '));
					return;
				}

				window.location.reload();

			}
			catch (error) {
				cbj('.cadv-reconcile-error').text(error.message);
			}
			finally {
				button.removeClass('cadv-running').prop('disabled', false);
			}

		},

		/**
		 * @param {Event} event
		 */
		onCopyBrief: function(event) {

			const button = cbj(event.currentTarget);
			const text = button.parent().find('.cadv-brief-text');

			if (text.length === 0) {
				return;
			}

			text.get(0).select();

			navigator.clipboard.writeText(text.val()).then(function() {
				button.addClass('cadv-copied');
				window.setTimeout(function() { button.removeClass('cadv-copied'); }, 1500);
			}).catch(function() { document.execCommand('copy'); });

		}

	};

	return module;

});
