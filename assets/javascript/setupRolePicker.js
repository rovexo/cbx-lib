/**
 * The setup assistant's people picker: the dialog over "Who handles what" (part role_picker) that a role's "Change"
 * opens (part role, .cb-sa-role-change) - on a role's main row and on each kind of request or recommendations' group.
 * It reads the role from the fieldset's data-picker (question, searchUrl, you, others, groupTitle, recommendations),
 * the kinds the row offers from its data-kinds, whether it takes several people from its data-several and whom it
 * names now from its data-holders, and writes the choice into the row's hidden inputs (roles[<field>],
 * roles_other[<field>]: the accounts, comma-separated) and chips - stored with the step's "Save and continue".
 *
 * A row that takes several people (the approvers, the people who price quotes, a recommendations' group) lists the
 * accounts with checkboxes; the ones ticked stay above the search as chips (.cb-sa-picker-chosen), whatever is
 * searched for next.
 *
 * Event, on the row (bubbling CustomEvent): cbx:setup-role-chosen  detail {field, kind, account, accounts}
 * (account: the first of accounts, or null)
 */
define(['cbj', 'configbox/server', 'bootstrap'], function(cbj, server, bootstrap) {

	'use strict';

	const module = {

		/**
		 * @param {jQuery} page
		 * @param {HTMLElement} button The row's "Change"
		 */
		open: function(page, button) {

			const dialog = page.find('.cb-sa-picker');
			const row = cbj(button).closest('.cb-sa-role-row');
			const role = row.closest('.cb-sa-role');
			if (!dialog.length || !row.length) {
				return;
			}

			module.bindOnce(page, dialog);

			const data = role.data('picker') || {};
			const value = String(row.find('.cb-sa-role-value').val() || '');
			const other = String(row.find('.cb-sa-role-other').val() || '');
			const keepLabel = String(row.data('keep-label') || '');
			const several = String(row.attr('data-several')) === '1';
			const holders = Array.isArray(row.data('holders')) ? row.data('holders') : [];

			// The kinds this row offers (its data-kinds): "supervisor" is Somebody else, labelled for the recommendations'
			// supervisor; a kind of request also offers "The same as for all", a recommendations' group "Nobody yet"
			const kinds = String(row.data('kinds') || 'you,other,keep,nobody,later').split(',');
			const isSupervisor = kinds.includes('supervisor');
			const isKindRow = row.hasClass('cb-sa-role-row--kind');

			dialog.data({row: row, role: data, opener: button, chosen: [], supervisor: isSupervisor, several: several});
			dialog.find('.modal-title').text(isKindRow ? (row.data('question') || '') : (data.question || ''));

			dialog.find('.cb-sa-option[data-kind]').each(function() {
				const kind = this.dataset.kind;
				let shown = kinds.includes(kind) || (kind === 'other' && isSupervisor);
				if (kind === 'you') {
					shown = shown && !!data.you;
				}
				if (kind === 'keep') {
					shown = shown && keepLabel !== '';
				}
				this.hidden = !shown;
			});
			dialog.find('[data-kind="other"] .form-check-label').text(isSupervisor ? dialog.data('text-supervisor') : dialog.data('text-other'));
			dialog.find('[data-kind="other"] .cb-sa-option-hint').text(isSupervisor ? dialog.data('text-supervisor-hint') : dialog.data(several ? 'text-other-hint-several' : 'text-other-hint'));
			dialog.find('.cb-sa-picker-you-name').text(data.you ? data.you.name : '');
			dialog.find('.cb-sa-picker-keep-names').text(keepLabel);
			const nobodyHint = dialog.find('[data-kind="nobody"] .cb-sa-option-hint');
			nobodyHint.data('default', nobodyHint.data('default') ?? nobodyHint.text());
			nobodyHint.text((isKindRow && data.recommendations) ? dialog.data('text-nobody-group-hint') : nobodyHint.data('default'));

			let kind = value;
			if (value === 'other') {
				kind = (data.you && other === String(data.you.id) && !isSupervisor) ? 'you' : 'other';
			}
			dialog.find('.cb-sa-picker-kind').prop('checked', false).filter(function() { return this.value === kind; }).prop('checked', true);

			// The list to start from: the candidates - and you among them where you can be one of several
			const everybody = (isSupervisor || several) && data.you ? [data.you].concat(data.others ?? []) : (data.others ?? []);
			if (kind === 'other') {
				const ids = other.split(',').filter((id) => id !== '');
				const chosen = ids.map((id) => holders.find((account) => String(account.id) === id)
					?? everybody.find((account) => String(account.id) === id)
					?? {id: id, name: '', email: ''});
				dialog.data('chosen', chosen);
			}

			dialog.find('.cb-sa-picker-search').val('');
			dialog.find('.cb-sa-picker-results').attr('role', several ? 'group' : 'radiogroup');
			module.showKind(dialog);
			module.showAccounts(dialog, everybody, null);

			bootstrap.Modal.getOrCreateInstance(dialog.get(0)).show();
		},

		/**
		 * @param {jQuery} page
		 * @param {jQuery} dialog
		 */
		bindOnce: function(page, dialog) {

			if (dialog.data('cb-bound')) {
				return;
			}
			dialog.data('cb-bound', true);

			dialog.on('change', '.cb-sa-picker-kind', function() {
				module.showKind(dialog);
				if (this.value === 'other') {
					dialog.find('.cb-sa-picker-search').trigger('focus');
				}
			});

			let timer = null;
			dialog.on('input', '.cb-sa-picker-search', function() {
				const term = this.value.trim();
				window.clearTimeout(timer);
				timer = window.setTimeout(() => module.search(dialog, term), 250);
			});

			dialog.on('change', '.cb-sa-picker-account', function() {
				const account = cbj(this).closest('.cb-sa-picker-result').data('account');
				const others = module.getChosen(dialog).filter((chosen) => String(chosen.id) !== String(account.id));
				// One of several: ticked is added, unticked taken away. One person: the account replaces whoever it was.
				dialog.data('chosen', dialog.data('several') ? (this.checked ? others.concat([account]) : others) : [account]);
				module.showChosen(dialog);
				module.showNote(dialog);
			});

			// A chip above the list: take that person away again
			dialog.on('click', '.cb-sa-picker-unchoose', function() {
				const id = String(this.dataset.accountId);
				dialog.data('chosen', module.getChosen(dialog).filter((chosen) => String(chosen.id) !== id));
				dialog.find('.cb-sa-picker-account').filter(function() { return this.value === id; }).prop('checked', false);
				module.showChosen(dialog);
				module.showNote(dialog);
				dialog.find('.cb-sa-picker-search').trigger('focus');
			});

			dialog.on('click', '.cb-sa-picker-choose', function() {
				module.choose(page, dialog);
			});

			dialog.get(0).addEventListener('hidden.bs.modal', function() {
				const opener = dialog.data('opener');
				if (opener && document.body.contains(opener)) {
					opener.focus();
				}
			});
		},

		/**
		 * The search shows only for "Somebody else"; the button says whom it chooses.
		 *
		 * @param {jQuery} dialog
		 */
		showKind: function(dialog) {
			const kind = dialog.find('.cb-sa-picker-kind:checked').val() || '';
			dialog.find('.cb-sa-picker-find').prop('hidden', kind !== 'other');
			module.showChosen(dialog);
			module.showNote(dialog);
		},

		/**
		 * @param {jQuery} dialog
		 * @returns {Object[]} The accounts ticked for "Somebody else" (id, name, email)
		 */
		getChosen: function(dialog) {
			return Array.isArray(dialog.data('chosen')) ? dialog.data('chosen') : [];
		},

		/**
		 * A row that takes several people: the ones ticked, as chips above the search, each with a button that takes it away.
		 *
		 * @param {jQuery} dialog
		 */
		showChosen: function(dialog) {

			const box = dialog.find('.cb-sa-picker-chosen');
			const list = box.find('.cb-sa-picker-chosen-list').empty();
			const chosen = dialog.data('several') ? module.getChosen(dialog).filter((account) => account.name) : [];

			chosen.forEach(function(account) {
				const chip = cbj('<li class="cb-sa-chip cb-sa-picker-chosen-chip">').attr('data-account-id', account.id);
				chip.append(cbj('<span class="cb-sa-avatar" aria-hidden="true">').text(module.initials(account.name))).append(document.createTextNode(account.name));
				const remove = cbj('<button type="button" class="btn-close cb-sa-picker-unchoose">').attr({'data-account-id': account.id, 'aria-label': String(dialog.data('text-remove')).replace('%s', account.name)});
				list.append(chip.append(remove));
			});

			box.prop('hidden', chosen.length === 0);
		},

		/**
		 * @param {jQuery} dialog
		 * @param {Object[]} accounts id, name, email, note
		 * @param {number|null} count
		 */
		showAccounts: function(dialog, accounts, count) {

			const list = dialog.find('.cb-sa-picker-results').empty();
			const chosenIds = module.getChosen(dialog).map((account) => String(account.id));
			const data = dialog.data('role') || {};
			const type = dialog.data('several') ? 'checkbox' : 'radio';

			accounts.forEach(function(account) {
				const id = `cb-sa-picker-account-${account.id}`;
				const item = cbj('<li class="cb-sa-picker-result">').data('account', account);
				const input = cbj(`<input type="${type}" class="form-check-input cb-sa-picker-account" name="cb-sa-picker-account">`).attr({id: id, value: account.id});
				input.prop('checked', chosenIds.includes(String(account.id)));
				const label = cbj('<label class="cb-sa-picker-result-label">').attr('for', id);
				label.append(cbj('<span class="cb-sa-avatar" aria-hidden="true">').text(module.initials(account.name)));
				const text = cbj('<span class="cb-sa-picker-result-text">');
				text.append(cbj('<strong>').text(account.name)).append(' ').append(cbj('<span class="cb-sa-picker-email">').text(account.email));
				// The second line: the account's website groups; for the recommendations (worked in the back office)
				// also whether it can open the back office
				const second = [account.groups ?? '', data.recommendations ? (account.note ?? '') : ''].filter((part) => part !== '').join(' · ');
				if (second !== '') {
					text.append(cbj('<span class="cb-sa-picker-result-note">').text(second));
				}
				label.append(text);
				list.append(item.append(input).append(label));
			});

			const counter = dialog.find('.cb-sa-picker-count');
			if (count === null) {
				counter.text('');
			}
			else if (count === 0) {
				counter.text('');
				list.append(cbj('<li class="cb-sa-picker-empty">').text(dialog.data('text-none-found')));
			}
			else {
				counter.text(String(dialog.data('text-count')).replace('%d', String(count)));
			}
			module.showNote(dialog);
		},

		/**
		 * @param {jQuery} dialog
		 * @param {string} term
		 */
		search: async function(dialog, term) {

			const data = dialog.data('role') || {};
			if (!data.searchUrl) {
				return;
			}

			const url = new URL(data.searchUrl, window.location.href);
			url.searchParams.set('term', term);

			let response;
			try {
				response = await server.requestUrl(url.toString(), {});
			}
			catch (error) {
				response = {ok: false};
			}

			// An answer to an older term is not shown over a newer one
			if (dialog.find('.cb-sa-picker-search').val().trim() !== term) {
				return;
			}

			const options = response.ok ? (response.data.options ?? []) : [];
			const accounts = options.map((option) => ({id: option.value, name: option.name ?? option.text, email: option.email ?? '', groups: option.groups ?? '', note: option.note ?? ''}));
			module.showAccounts(dialog, accounts, accounts.length);
		},

		/**
		 * @param {jQuery} dialog
		 * @returns {Object[]} Whom the dialog's choice names: you, the accounts ticked, or nobody
		 */
		getAccounts: function(dialog) {
			const kind = dialog.find('.cb-sa-picker-kind:checked').val() || '';
			const data = dialog.data('role') || {};
			if (kind === 'you') {
				return data.you ? [data.you] : [];
			}
			return (kind === 'other') ? module.getChosen(dialog) : [];
		},

		/**
		 * The note under the list: which website group the chosen accounts are put into; the button says whom it chooses.
		 *
		 * @param {jQuery} dialog
		 */
		showNote: function(dialog) {

			const kind = dialog.find('.cb-sa-picker-kind:checked').val() || '';
			const data = dialog.data('role') || {};
			const accounts = module.getAccounts(dialog);
			const names = accounts.map((account) => account.name).filter((name) => !!name);
			const note = dialog.find('.cb-sa-picker-note');
			const choose = dialog.find('.cb-sa-picker-choose');

			if (names.length && data.groupTitle) {
				const text = String(dialog.data(names.length > 1 ? 'text-group-note-many' : 'text-group-note'));
				note.text(text.replace('%1$s', names.join(', ')).replace('%2$s', data.groupTitle)).prop('hidden', false);
			}
			else {
				note.prop('hidden', true).empty();
			}

			let label = dialog.data('text-choose-plain');
			if (kind === 'other' && accounts.length > 1) {
				label = String(dialog.data('text-choose-many')).replace('%d', String(accounts.length));
			}
			else if (kind === 'other' && names.length === 1) {
				label = String(dialog.data('text-choose')).replace('%s', names[0]);
			}
			choose.text(label);
			choose.prop('disabled', kind === '' || (kind === 'other' && accounts.length === 0));
		},

		/**
		 * Writes the choice into the row: its hidden inputs and its chips.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} dialog
		 */
		choose: function(page, dialog) {

			const row = dialog.data('row');
			const data = dialog.data('role') || {};
			const kind = dialog.find('.cb-sa-picker-kind:checked').val() || '';
			const accounts = module.getAccounts(dialog);
			const account = accounts[0] ?? null;
			const holders = row.find('.cb-sa-role-holders').empty();

			if (accounts.length) {
				row.find('.cb-sa-role-value').val('other');
				row.find('.cb-sa-role-other').val(accounts.map((chosen) => chosen.id).join(','));
				accounts.forEach(function(chosen) {
					const isYou = !!data.you && String(chosen.id) === String(data.you.id);
					const name = isYou ? String(dialog.data('text-you-name')).replace('%s', chosen.name) : chosen.name;
					holders.append(cbj('<span class="cb-sa-chip">').append(cbj('<span class="cb-sa-avatar" aria-hidden="true">').text(module.initials(chosen.name))).append(document.createTextNode(name)));
				});
				// The picker opens on these people next time
				row.data('holders', accounts.map((chosen) => ({id: String(chosen.id), name: chosen.name, email: chosen.email ?? '', isYou: !!data.you && String(chosen.id) === String(data.you.id)})));
			}
			else {
				row.find('.cb-sa-role-value').val(kind);
				row.find('.cb-sa-role-other').val('');
				row.data('holders', []);
				const label = dialog.find(`.cb-sa-picker-kind[value="${kind}"]`).closest('.cb-sa-option').find('.form-check-label').text();
				if (kind === 'keep') {
					String(row.data('keep-label')).split(', ').forEach(function(name) {
						holders.append(cbj('<span class="cb-sa-chip">').append(cbj('<span class="cb-sa-avatar" aria-hidden="true">').text(module.initials(name))).append(document.createTextNode(name)));
					});
				}
				else {
					holders.append(cbj('<span class="badge cb-sa-role-choice">').addClass(kind === 'later' ? 'text-bg-warning' : 'text-bg-secondary').text(label));
				}
			}

			// The step's form has changes now (leaving asks first); the row's error, if any, is answered
			row.removeClass('has-error').find('.cb-sa-field-error').empty();
			row.find('.cb-sa-role-value').trigger('change');
			page.data('dirty', true);

			bootstrap.Modal.getInstance(dialog.get(0))?.hide();
			row.get(0).dispatchEvent(new CustomEvent('cbx:setup-role-chosen', {bubbles: true, detail: {field: row.data('field'), kind: kind, account: account, accounts: accounts}}));
		},

		/**
		 * @param {string} name
		 * @returns {string} "AB" for "Anna Berger"
		 */
		initials: function(name) {
			return String(name || '').trim().split(/\s+/).slice(0, 2).map((word) => word.charAt(0).toUpperCase()).join('');
		},

	};

	return module;

});
