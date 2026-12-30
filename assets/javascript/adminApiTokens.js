/**
 * The API keys overview (views/adminapitokens): Revoke - for the ticked keys (the list task
 * `revokeKeys`) and for one key (the row's Revoke button).
 *
 * Both ask first: the server names the keys that still work (revokePreview), the dialog lists them
 * with their owners and takes an optional reason, and only then are they revoked (revokeKeys). The
 * owner reads that reason in their area.
 *
 * NO TEXT IN THIS FILE - every word comes with the preview, written with .text(). Bootstrap is the
 * injected AMD module (never window.bootstrap), and its events are native ones (addEventListener).
 *
 * @module configbox/adminApiTokens
 */
import cbj from 'cbj';
import server from 'configbox/server';
import kenedo from 'kenedo';
import bootstrap from 'bootstrap';

const module = {

	initListEach() {
		kenedo.registerListTaskHandler('revokeKeys', async (list) => {
			await module.revoke(list, kenedo.getCheckedListItemIds(list));
		});
	},

	initListOnce() {
		cbj(document).on('click', '.cb-api-key-revoke', module.onRowRevokeClicked);
		cbj(document).on('click', '.cb-server-key-replace', module.onReplaceClicked);
	},

	/** What a key may do: "everything" hides the rows but PHP code, a preset sets them. */
	initFormEach() {
		cbj('.cb-key-rights').not('.cb-key-rights--ready').each((index, element) => {
			const rights = cbj(element).addClass('cb-key-rights--ready');
			rights.on('change', '.cb-key-everything', (event) => {
				rights.attr('data-everything', event.currentTarget.value);
			});
			rights.on('click', '.cb-key-preset', (event) => {
				const wanted = String(cbj(event.currentTarget).data('permissions')).split(',');
				rights.find('.btn-group').each((i, group) => {
					const choices = cbj(group).find('input[type="radio"]');
					const match = choices.filter((n, choice) => choice.value !== '' && wanted.includes(choice.value));
					(match.length ? match : choices.filter('[value=""]')).prop('checked', true);
				});
				rights.find('input[type="checkbox"]').prop('checked', false);
			});
		});
	},

	/** Replacing the server key asks once more on the button itself. */
	async onReplaceClicked(event) {
		const button = cbj(event.currentTarget);
		const label = button.find('.cb-server-key-replace-label');
		if (!button.hasClass('btn-danger')) {
			button.removeClass('btn-outline-secondary').addClass('btn-danger');
			label.text(button.data('sure'));
			return;
		}
		button.prop('disabled', true).find('.spinner-border').removeClass('d-none');
		const response = await server.request('adminserverkeys', 'replace', {});
		if (response.ok) {
			window.location.reload();
			return;
		}
		button.prop('disabled', false).find('.spinner-border').addClass('d-none');
		button.closest('.cb-server-key').find('.cb-server-key-error').text(response.errors.join(' ')).prop('hidden', false);
	},

	/** @returns {string} The controller of the list a key is in: each list ends only its own keys */
	getController(list) {
		return String(list.find('.cb-list-data-controller').data('value') || 'adminapitokens');
	},

	async onRowRevokeClicked(event) {
		const button = cbj(event.currentTarget);
		if (button.prop('disabled')) {
			return;
		}
		button.prop('disabled', true);
		button.find('.spinner-border').removeClass('d-none');
		try {
			await module.revoke(button.closest('.cb-list'), [button.data('id')]);
		}
		finally {
			button.prop('disabled', false);
			button.find('.spinner-border').addClass('d-none');
		}
	},

	/**
	 * @param {jQuery} list
	 * @param {Array<number|string>} ids
	 */
	async revoke(list, ids) {

		const preview = await server.request(module.getController(list), 'revokePreview', {ids: ids.join(',')});

		if (!preview.ok) {
			kenedo.showResponseMessages(list, preview.errors, preview.messages);
			return;
		}

		const reason = await module.askForConfirmation(preview.data);

		if (reason === null) {
			return;
		}

		const response = await server.request(module.getController(list), 'revokeKeys', {
			ids: preview.data.keys.map((key) => key.id).join(','),
			reason,
		});

		kenedo.reloadListWithMessages(list, response);
	},

	/**
	 * Resolves with the reason typed (possibly '') when the operator revokes, null on any way out.
	 *
	 * @param {Object} plan revokePreview's data
	 * @returns {Promise<string|null>}
	 */
	askForConfirmation(plan) {

		return new Promise((resolve) => {

			const copy = plan.dialog;
			const modal = module.getModal();
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();
			let result = null;

			const header = cbj('<div class="modal-header"></div>')
				.append(cbj('<h5 class="modal-title"></h5>').text(copy.title))
				.appendTo(content);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', copy.cancelLabel).appendTo(header);

			const body = cbj('<div class="modal-body"></div>').appendTo(content);
			const footer = cbj('<div class="modal-footer"></div>').appendTo(content);
			const cancelButton = cbj('<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"></button>').text(copy.cancelLabel);

			if (plan.keys.length === 0) {
				cbj('<p class="mb-0 cb-api-key-revoke-nothing"></p>').text(copy.nothing).appendTo(body);
				footer.append(cancelButton);
			}
			else {
				cbj('<p></p>').text(copy.lead).appendTo(body);
				const keyList = cbj('<ul class="cb-api-key-revoke-list"></ul>').appendTo(body);
				plan.keys.forEach((key) => {
					const item = cbj('<li></li>')
						.append(cbj('<strong></strong>').text(key.name))
						.append(document.createTextNode(' - ' + key.owner))
						.appendTo(keyList);
					if (key.note) {
						cbj('<div class="small text-body-secondary cb-api-key-revoke-note"></div>').text(key.note).appendTo(item);
					}
				});
				if (copy.skipped) {
					cbj('<p class="small text-body-secondary"></p>').text(copy.skipped).appendTo(body);
				}
				cbj('<p class="small"></p>').text(copy.irreversible).appendTo(body);

				const label = cbj('<label class="form-label w-100 mb-0"></label>').text(copy.reasonLabel).appendTo(body);
				const reason = cbj('<textarea class="form-control mt-1 cb-api-key-revoke-reason" rows="2" maxlength="500"></textarea>').appendTo(label);

				const confirmButton = cbj('<button type="button" class="btn btn-danger cb-api-key-revoke-confirm"></button>').text(copy.confirmLabel);
				confirmButton.on('click', () => {
					result = String(reason.val() ?? '').trim();
					confirmButton.prop('disabled', true).text(copy.busyLabel);
					bootstrap.Modal.getInstance(nativeModal).hide();
				});

				footer.append(cancelButton).append(confirmButton);

				nativeModal.addEventListener('shown.bs.modal', function onShown() {
					nativeModal.removeEventListener('shown.bs.modal', onShown);
					reason.trigger('focus');
				});
			}

			// Every way out of the dialog ends here - the buttons, Escape, the close cross.
			nativeModal.addEventListener('hidden.bs.modal', function onHidden() {
				nativeModal.removeEventListener('hidden.bs.modal', onHidden);
				content.empty();
				resolve(result);
			});

			new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'}).show();
		});
	},

	/**
	 * @returns {jQuery}
	 */
	getModal() {
		return kenedo.getReusableModal(
			'cb-api-key-revoke-modal',
			'<div class="modal cb-modal cb-api-key-revoke-modal" tabindex="-1" role="dialog"><div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content"></div></div></div>'
		);
	},

};

export default module;
