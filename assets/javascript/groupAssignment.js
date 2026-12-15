/**
 * @module configbox/groupAssignment
 */
define(['cbj', 'configbox/server', 'kenedo', 'bootstrap'], function(cbj, server, kenedo, bootstrap) {

	"use strict";

	/**
	 * The bulk actions of the Companies and the All customers lists: select rows, then "Set customer
	 * group", "Add to website group" or "Remove from website group". Each opens a small dialog with
	 * the group to choose, runs the action on every selected row and reloads the list - with its
	 * filters and page - showing what changed and what was left alone, and why.
	 *
	 * The server does the work and decides what is allowed: ConfigboxGroupAssignment (helpers/
	 * groupassignment.php). What the dialogs offer and every word they show come from the list's own
	 * markup (.cb-bulk-bar > script.cb-bulk-config) - written with .text(), never as markup.
	 *
	 * The buttons (.cb-needs-selection) are disabled while no row is selected; the bar says how many
	 * are. kenedo.runListTask() enables a button again when its handler returns, so the state is
	 * worked out again after every run and after every refresh of a list (cbViewInjected).
	 *
	 * `bootstrap` is the injected module, never the global (see configbox/adminProducts).
	 *
	 * @exports configbox/groupAssignment
	 */
	const module = {

		bound: false,

		initEach: function() {

			module.updateAll();

			if (module.bound) {
				return;
			}

			module.bound = true;

			kenedo.registerListTaskHandler('bulkSetCustomerGroup', async (list) => {
				await module.run(list, 'customer', 'add');
			});

			kenedo.registerListTaskHandler('bulkAddWebsiteGroup', async (list) => {
				await module.run(list, 'website', 'add');
			});

			kenedo.registerListTaskHandler('bulkRemoveWebsiteGroup', async (list) => {
				await module.run(list, 'website', 'remove');
			});

			cbj(document).on('change', '.cb-list .cb-item-checkbox', function() {
				module.update(cbj(this).closest('.cb-list'));
			});

			// The heading's box sets the rows' boxes without a change event (kenedo.toggleCheckboxes).
			cbj(document).on('click', '.cb-list .cb-check-all', function() {
				const list = cbj(this).closest('.cb-list');
				window.setTimeout(() => module.update(list), 0);
			});

			cbj(document).on('cbViewInjected', function() {
				module.updateAll();
			});

			// For whoever drives the page (the E2E suite): the buttons answer from here on.
			document.documentElement.classList.add('cb-group-assignment-ready');
		},

		updateAll: function() {
			cbj('.cb-bulk-bar').each(function() {
				module.update(cbj(this).closest('.cb-list'));
			});
		},

		/**
		 * @param {jQuery} list
		 * @returns {Object|null}
		 */
		getConfig: function(list) {
			const script = list.find('.cb-bulk-bar .cb-bulk-config').first();
			if (script.length === 0) {
				return null;
			}
			try {
				return JSON.parse(script.text());
			}
			catch (e) {
				return null;
			}
		},

		/**
		 * The count above the list and the buttons' state.
		 * @param {jQuery} list
		 */
		update: function(list) {

			const config = module.getConfig(list);

			if (!config) {
				return;
			}

			const count = kenedo.getCheckedListItemIds(list).length;
			const texts = config.texts;
			let text = texts.selectedNone;

			if (count === 1) {
				text = texts.selectedOne;
			}
			else if (count > 1) {
				text = texts.selectedMany.replace('%s', String(count));
			}

			list.find('.cb-bulk-bar .cb-bulk-count').text(text);

			list.find('.cb-toolbar .cb-needs-selection').each(function() {
				const button = cbj(this);
				const busy = button.hasClass('cb-bulk-busy');
				button.prop('disabled', count === 0 || busy).toggleClass('disabled', count === 0 || busy);
				button.attr('aria-disabled', (count === 0 || busy) ? 'true' : 'false');
			});
		},

		/**
		 * @param {jQuery} list
		 * @param {String} action customer | website
		 * @param {String} mode   add | remove (website)
		 * @returns {Promise<void>}
		 */
		run: async function(list, action, mode) {

			const config = module.getConfig(list);
			const ids = kenedo.getCheckedListItemIds(list);

			if (!config || ids.length === 0) {
				module.update(list);
				return;
			}

			await module.openDialog(list, config, ids, action, mode);

			module.update(list);
		},

		/**
		 * The dialog: the group to choose, the button that applies it (busy while the server works),
		 * Cancel. Resolves when the dialog is gone.
		 *
		 * @param {jQuery} list
		 * @param {Object} config
		 * @param {String[]} ids
		 * @param {String} action
		 * @param {String} mode
		 * @returns {Promise<void>}
		 */
		openDialog: function(list, config, ids, action, mode) {

			return new Promise((resolve) => {

				const texts = config.texts;
				const modal = module.getModal();
				const nativeModal = modal.get(0);
				const content = modal.find('.modal-content').empty();
				const isCustomer = (action === 'customer');
				const title = isCustomer ? texts.customerTitle : (mode === 'remove' ? texts.websiteRemoveTitle : texts.websiteAddTitle);
				const countText = (ids.length === 1) ? texts.selectedOne : texts.selectedMany.replace('%s', String(ids.length));

				modal.attr('data-action', action).attr('data-mode', mode);

				const header = cbj('<div class="modal-header"></div>').appendTo(content);
				cbj('<h5 class="modal-title"></h5>').text(title).appendTo(header);
				cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.cancel).appendTo(header);

				// p-3: the back office's .cb-content .modal-body has no padding of its own.
				const body = cbj('<div class="modal-body p-3"></div>').appendTo(content);
				cbj('<p class="cb-bulk-intro"></p>').text(isCustomer ? texts.customerIntro : texts.websiteIntro).appendTo(body);

				const selectId = 'cb-bulk-group-select';
				cbj('<label class="form-label"></label>').attr('for', selectId).text(isCustomer ? texts.customerLabel : texts.websiteLabel).appendTo(body);

				const select = cbj('<select class="form-select cb-bulk-group-select"></select>').attr('id', selectId).appendTo(body);
				cbj('<option value=""></option>').text(texts.choose).appendTo(select);

				if (isCustomer) {
					config.customerGroups.forEach((group) => {
						cbj('<option></option>').attr('value', String(group.id)).text(group.title).appendTo(select);
					});
				}
				else {
					const setup = config.websiteGroups.filter((group) => group.setupRole !== '');
					const other = config.websiteGroups.filter((group) => group.setupRole === '');
					const addGroups = (groups, label) => {
						if (groups.length === 0) {
							return;
						}
						const optgroup = cbj('<optgroup></optgroup>').attr('label', label).appendTo(select);
						groups.forEach((group) => {
							// The tree's depth as indentation, as the host's own user group lists show it.
							const indent = (group.setupRole === '' && group.depth > 1) ? ' '.repeat(group.depth - 1) : '';
							const option = cbj('<option></option>').attr('value', String(group.id))
								.text(indent + group.title + (group.backOffice && !group.available ? ' (' + texts.superUsersOnly + ')' : ''));
							if (!group.available) {
								option.prop('disabled', true);
							}
							option.appendTo(optgroup);
						});
					};
					addGroups(setup, texts.setupGroups);
					addGroups(other, texts.otherGroups);

					if (mode === 'remove') {
						cbj('<div class="form-text"></div>').text(texts.websiteRemoveNote).appendTo(body);
					}
				}

				const problem = cbj('<div class="alert alert-danger py-2 px-3 mt-3 mb-0 cb-bulk-problem" role="alert" hidden></div>').appendTo(body);

				const footer = cbj('<div class="modal-footer"></div>').appendTo(content);
				cbj('<button type="button" class="btn btn-secondary" data-bs-dismiss="modal"></button>').text(texts.cancel).appendTo(footer);

				const apply = cbj('<button type="button" class="btn btn-primary cb-bulk-apply" disabled></button>')
					.append('<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>')
					.append(cbj('<span class="cb-bulk-apply-label"></span>').text(texts.apply.replace('%s', countText)))
					.appendTo(footer);

				select.on('change', () => {
					apply.prop('disabled', select.val() === '');
				});

				let response = null;

				apply.on('click', async () => {

					if (select.val() === '' || apply.hasClass('cb-busy')) {
						return;
					}

					apply.addClass('cb-busy').prop('disabled', true).attr('aria-busy', 'true');
					apply.find('.spinner-border').removeClass('d-none');
					apply.find('.cb-bulk-apply-label').text(texts.working);
					select.prop('disabled', true);
					problem.prop('hidden', true).empty();

					const task = isCustomer ? 'bulkSetCustomerGroup' : 'bulkChangeWebsiteGroup';
					const data = {ids: ids.join(','), group_id: select.val()};

					if (!isCustomer) {
						data.mode = mode;
					}

					let answer;

					try {
						answer = await server.request(kenedo.getListParameter(list, 'controller'), task, data);
					}
					catch (e) {
						answer = {ok: false, errors: [String(e.message || e)], messages: [], data: {}};
					}

					apply.removeClass('cb-busy').attr('aria-busy', 'false');
					apply.find('.spinner-border').addClass('d-none');
					apply.find('.cb-bulk-apply-label').text(texts.apply.replace('%s', countText));
					select.prop('disabled', false);

					if (!answer.ok) {
						// A refusal of the whole action stays in the dialog: nothing was changed.
						problem.text(answer.errors.join(' ')).prop('hidden', false);
						apply.prop('disabled', false);
						return;
					}

					response = answer;
					bootstrap.Modal.getInstance(nativeModal).hide();
				});

				nativeModal.addEventListener('shown.bs.modal', function onShown() {
					nativeModal.removeEventListener('shown.bs.modal', onShown);
					select.trigger('focus');
				});

				// Native listener: Bootstrap 5's event names contain dots, jQuery never matches them.
				nativeModal.addEventListener('hidden.bs.modal', function onHidden() {
					nativeModal.removeEventListener('hidden.bs.modal', onHidden);
					content.empty();

					if (response) {
						kenedo.reloadListWithMessages(list, module.describe(response));
					}

					resolve();
				});

				new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'}).show();
			});
		},

		/**
		 * What the list shows after the action: the summary, then each record left alone with its
		 * reason, then the notes. In the list's message box, as text.
		 *
		 * @param {CbResponse} response
		 * @returns {{errors: String[], messages: String[]}}
		 */
		describe: function(response) {

			const data = response.data || {};
			const lines = [];

			(response.messages || []).forEach((message) => lines.push(module.escape(message)));
			(data.skipped || []).forEach((item) => lines.push(module.escape(item.name + ': ' + item.reason)));
			(data.notes || []).forEach((note) => lines.push(module.escape(note)));

			return {errors: [], messages: lines};
		},

		/**
		 * kenedo.showResponseMessages() writes its lines as markup; names are what people typed.
		 * @param {String} text
		 * @returns {String}
		 */
		escape: function(text) {
			return cbj('<div></div>').text(String(text)).html();
		},

		/**
		 * @returns {jQuery}
		 */
		getModal: function() {
			return kenedo.getReusableModal(
				'cb-bulk-group-modal',
				'<div class="modal cb-modal cb-bulk-group-modal" tabindex="-1" role="dialog"><div class="modal-dialog modal-dialog-centered" role="document" style="--bs-modal-width: 36rem"><div class="modal-content"></div></div></div>'
			);
		}

	};

	return module;

});
