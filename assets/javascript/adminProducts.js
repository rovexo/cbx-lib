/**
 * @module configbox/adminProducts
 */
define(['cbj', 'configbox/server', 'kenedo', 'bootstrap'], function(cbj, server, kenedo, bootstrap) {

	"use strict";

	/**
	 * The products list's Remove button.
	 *
	 * Deleting a product deletes its pages, their questions, those questions' answers, its detail
	 * panes and its calculations - and none of that can be put back. So this replaces the plain list
	 * delete with a two-step confirmation: ask the server what would go, show it, and only run the
	 * delete once the operator has typed the confirmation word out.
	 *
	 * NO TEXT IN THIS FILE. Every word on the dialog comes from the preview response, because the
	 * translations live server-side - see ConfigboxControllerAdminproducts::getDeleteDialogCopy.
	 * Everything the server sends is written with .text(), never .html(): product titles and
	 * calculation names are operator-entered content and would otherwise be markup.
	 *
	 * `bootstrap` IS AN INJECTED MODULE, never a global. The component ships its own Bootstrap and
	 * main.js maps it as an AMD path, so its UMD header takes the `define.amd` branch and never
	 * assigns `window.bootstrap` - reading the bare global gives "bootstrap.Modal is not a
	 * constructor". Every other modal here injects it the same way (kenedo.js, properties/rule.js,
	 * properties/calculation.js), and injecting it also guarantees this dialog shares ONE instance
	 * registry with them: `getInstance()` on a second copy of Bootstrap answers null.
	 *
	 * @exports configbox/adminProducts
	 */
	const module = {

		initListEach: function() {
			module.registerListTasks();
		},

		/**
		 * Registers the cascading delete as a list task, the same way adminCurrencies registers its
		 * own. `deleteCascade` is a task name of ours, not one of kenedo's - the products model puts
		 * it on the Remove button in place of the built-in `remove`.
		 *
		 * @see ConfigboxModelProducts::getListingTasks
		 */
		registerListTasks: function() {

			kenedo.registerListTaskHandler('deleteCascade', async function(list) {

				const ids = kenedo.getCheckedListItemIds(list).join(',');

				const preview = await server.request('adminproducts', 'deleteCascadePreview', {ids: ids});

				if (!preview.ok) {
					kenedo.showResponseMessages(list, preview.errors, preview.messages);
					return;
				}

				const confirmed = await module.askForConfirmation(preview.data);

				if (!confirmed) {
					return;
				}

				const response = await server.request('adminproducts', 'deleteCascade', {ids: ids});

				kenedo.reloadListWithMessages(list, response);

			});

		},

		/**
		 * Shows the dialog and resolves with whether the operator went through with it.
		 *
		 * Resolves false rather than rejecting on a cancel: not deleting is an ordinary outcome, and
		 * the caller has nothing to report about it.
		 *
		 * @param {Object} plan Payload of the deleteCascadePreview response
		 * @returns {Promise<boolean>}
		 */
		askForConfirmation: function(plan) {

			return new Promise(function(resolve) {

				const copy = plan.dialog;
				const blocked = plan.blockers.length > 0;

				const modal = module.getModal();
				const nativeModal = modal.get(0);
				const content = modal.find('.modal-content').empty();

				let confirmed = false;

				const header = cbj('<div class="modal-header"></div>')
					.append(cbj('<h5 class="modal-title"></h5>').text(copy.title))
					.appendTo(content);

				cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>')
					.attr('aria-label', copy.cancelLabel)
					.appendTo(header);

				const body = cbj('<div class="modal-body"></div>').appendTo(content);

				cbj('<p class="cb-delete-lead"></p>').text(copy.lead).appendTo(body);

				if (blocked) {

					cbj('<p></p>').text(copy.blockedLead).appendTo(body);

					const blockerList = cbj('<ul class="cb-delete-blockers"></ul>').appendTo(body);

					plan.blockers.forEach(function(blocker) {
						cbj('<li></li>').text(blocker).appendTo(blockerList);
					});

				}
				else {

					const itemList = cbj('<ul class="cb-delete-items"></ul>').appendTo(body);

					plan.dialog.items.forEach(function(item) {
						cbj('<li></li>').text(item).appendTo(itemList);
					});

					cbj('<p class="cb-delete-kept"></p>').text(copy.nothingElse).appendTo(body);
					cbj('<p class="cb-delete-kept"></p>').text(copy.carts).appendTo(body);
					cbj('<p class="cb-delete-irreversible"></p>').text(copy.irreversible).appendTo(body);

				}

				const footer = cbj('<div class="modal-footer"></div>').appendTo(content);

				const cancelButton = cbj('<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"></button>')
					.text(copy.cancelLabel);

				// A blocked plan gets no confirmation field and no delete button at all. Offering a
				// disabled one would read as "type the word and it will work", which is not true - the
				// operator has to go and change something else first.
				if (!blocked) {

					const prompt = cbj('<label class="cb-delete-prompt"></label>').text(copy.prompt).appendTo(body);

					const input = cbj('<input type="text" class="form-control cb-delete-confirmation" autocomplete="off" spellcheck="false">')
						.appendTo(prompt);

					const confirmButton = cbj('<button type="button" class="btn btn-danger"></button>')
						.text(copy.confirmLabel)
						.prop('disabled', true);

					// Case-insensitive and trimmed. The point of the exercise is that the operator read
					// the dialog and typed the word out, not that they matched its capitalisation.
					// Turkish has a dotted and a dotless i (İ/i, I/ı): lowercased in the page's language
					// and with both folded to a plain i, SİL, SIL, sil and sıl are the same word.
					const fold = function(text) {
						return String(text).trim().normalize('NFD').replace(/̇/g, '')
							.toLocaleLowerCase(document.documentElement.lang || undefined).replace(/ı/g, 'i');
					};
					const matches = function() {
						return fold(input.val()) === fold(copy.confirmWord);
					};

					input.on('input', function() {
						confirmButton.prop('disabled', !matches());
					});

					input.on('keydown', function(event) {
						if (event.key === 'Enter' && matches()) {
							event.preventDefault();
							confirmButton.trigger('click');
						}
					});

					confirmButton.on('click', function() {
						confirmed = true;
						bootstrap.Modal.getInstance(nativeModal).hide();
					});

					footer.append(cancelButton).append(confirmButton);

					// NATIVE listener, not cbj.one() — see the note on hidden.bs.modal below.
					nativeModal.addEventListener('shown.bs.modal', function onShown() {
						nativeModal.removeEventListener('shown.bs.modal', onShown);
						input.trigger('focus');
					});

				}
				else {
					footer.append(cancelButton);
				}

				// Resolving on hidden rather than on the button covers every way out of the dialog -
				// the close button, Escape, the backdrop - with one path, so a cancel can never leave
				// the caller waiting on a promise nothing will settle.
				//
				// addEventListener, NOT cbj.one(). Bootstrap 5 dropped jQuery and dispatches a NATIVE
				// event whose name literally contains dots; jQuery reads 'hidden.bs.modal' as the type
				// `hidden` in the namespaces `bs` and `modal` and so never matches it. The handler
				// simply never runs: the dialog closes, the promise never settles, and the delete is
				// never sent - with no error anywhere. The other modals in this codebase use the
				// native API for the same reason (see properties/rule.js, properties/calculation.js).
				nativeModal.addEventListener('hidden.bs.modal', function onHidden() {
					nativeModal.removeEventListener('hidden.bs.modal', onHidden);
					content.empty();
					resolve(confirmed);
				});

				new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'}).show();

			});

		},

		/**
		 * The dialog element. One per page, created on first use and reused after that.
		 * @returns {jQuery}
		 */
		getModal: function() {

			return kenedo.getReusableModal(
				'cb-product-delete-modal',
				'<div class="modal cb-modal cb-product-delete-modal" tabindex="-1" role="dialog"><div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content"></div></div></div>'
			);

		}

	};

	return module;

});
