/**
 * @module configbox/setupAssistant
 *
 * The setup assistant's page (view adminsetupassistant): one step per page. Save and continue stores
 * the step and goes to the next page; a step whose checklist items are still open after saving stays,
 * and says what is missing. Skip, the action buttons (the dashboard's own tasks) and Check again
 * reload or move on once the server answered. A step with roles posts the people chosen with its
 * fields (roles[], roles_other[]); "Decide later" leaves the step skipped.
 *
 * Without leaving the page:
 *  - the groups step puts ticked accounts that are in no group into a website group (and optionally
 *    a customer group) - assignAccounts; the rows go, the step's state follows. "Manage customer
 *    groups" opens the customer groups list in a dialog; the list to choose from is fetched again
 *    when the dialog closes.
 *  - the sales partners step opens a partner's record in a dialog, and its one button lets every
 *    flagged partner it can fix be priced automatically, after a confirm that lists them.
 *  - the payment and shipping step opens the real payment and shipping method lists in a dialog
 *    (.cb-sa-list-dialog, data-list-controller): New and Edit open Kenedo's own form over it; closing
 *    the dialog shows the step again, with the methods as they are now.
 * Links to other screens open in a new tab.
 *
 * `bootstrap` is the injected module, never the global; its events are native (addEventListener).
 *
 * @see ConfigboxControllerAdminsetupassistant
 */
define(['cbj', 'configbox/server', 'kenedo', 'bootstrap'], function(cbj, server, kenedo, bootstrap) {
	'use strict';

	/**
	 * @exports configbox/setupAssistant
	 */
	const module = {

		/**
		 * @param {jQuery} view The injected view
		 */
		initEach: function(view) {

			const root = cbj(view).is('.view-adminsetupassistant') ? cbj(view) : cbj(view).find('.view-adminsetupassistant');

			root.not('.cb-sa-initialized').addClass('cb-sa-initialized').each(function() {

				const page = cbj(this);

				page.on('click', '.cb-sa-next', function() {
					module.next(page, cbj(this));
				});

				page.on('click', '.cb-sa-skip', function() {
					module.send(page, cbj(this), 'skipStep', {step: page.data('step')}, true);
				});

				page.on('click', '.cb-sa-run-task', function() {
					module.runTask(page, cbj(this));
				});

				page.on('click', '.cb-sa-check-again', function() {
					module.setBusy(cbj(this), true);
					window.location.reload();
				});

				page.on('click', '.cb-sa-copy', function() {
					module.copy(page, cbj(this));
				});

				// AI assistant step: the key of the chosen model's provider.
				page.on('change', '.cb-sa-field :input', function() {
					module.showDependentFields(page, cbj(this).closest('.cb-sa-field').data('property'));
				});

				// A role's "Somebody else": choosing an account in its list chooses the option.
				page.on('change', '.cb-sa-choice-select', function() {
					cbj(this).closest('.cb-sa-choice--other').find('input[type="radio"]').prop('checked', true);
				});

				// A role's kinds of request with people of their own: folded until asked for.
				page.on('click', '.cb-sa-role-kinds-toggle', function() {
					const button = cbj(this);
					const open = button.attr('aria-expanded') !== 'true';
					button.attr('aria-expanded', open ? 'true' : 'false');
					cbj(document.getElementById(button.attr('aria-controls'))).prop('hidden', !open);
				});

				// Groups step: the accounts in no group.
				page.on('change', '.cb-sa-account-pick', function() {
					module.updateSelection(page);
				});

				page.on('change', '.cb-sa-accounts-all', function() {
					page.find('.cb-sa-account-pick').prop('checked', this.checked);
					module.updateSelection(page);
				});

				page.on('change', '.cb-sa-assign-website, .cb-sa-assign-customer', function() {
					cbj(this).removeClass('is-invalid').closest('.cb-sa-assign-field').find('.cb-sa-assign-error').text('');
				});

				page.on('click', '.cb-sa-assign-run', function() {
					module.assign(page, cbj(this));
				});

				page.on('click', '.cb-sa-manage-groups', function() {
					module.openCustomerGroups(page);
				});

				// Payment and shipping: a back-office list in a dialog.
				page.on('click', '.cb-sa-list-dialog', function() {
					module.openListDialog(page, cbj(this));
				});

				// Sales partners step.
				page.on('click', '.cb-sa-partner-edit', function() {
					module.editPartner(page, cbj(this).data('partner-id'));
				});

				page.on('click', '.cb-sa-partner-fix', function() {
					module.confirmPartnerFix(page, cbj(this));
				});

				module.updateSelection(page);

				// Land on the step's heading, so a keyboard or screen reader user starts at the step.
				if (window.location.search.indexOf('step=') !== -1) {
					page.find('#cb-sa-step-title').trigger('focus');
				}

				page.addClass('cb-sa-ready');
			});

		},

		/**
		 * Shows the fields that depend on a field's value (data-shown-for, data-shown-for-values) and
		 * hides the others. What was typed into a hidden one stays, but is not stored (next()).
		 *
		 * @param {jQuery} page
		 * @param {string} name The field that changed
		 */
		showDependentFields: function(page, name) {

			const dependents = page.find('.cb-sa-field').filter(function() {
				return this.dataset.shownFor === name;
			});

			if (!dependents.length) {
				return;
			}

			const value = String(page.find('.cb-sa-field').filter(function() {
				return this.dataset.property === name;
			}).find(':input[name="' + name + '"]').val() ?? '');

			dependents.each(function() {
				this.hidden = !JSON.parse(this.dataset.shownForValues).includes(value);
			});

			// What is missing was said about the stored choice ("the key for Anthropic is empty"): the next
			// save says it again about this one.
			page.find('.cb-sa-open').prop('hidden', true);
		},

		/**
		 * @param {jQuery} button
		 * @param {boolean} busy
		 */
		setBusy: function(button, busy) {
			button.toggleClass('is-busy', busy).prop('disabled', busy).attr('aria-busy', busy ? 'true' : null);
		},

		/**
		 * @param {jQuery} page
		 * @param {string} message
		 */
		showError: function(page, message) {
			page.find('.cb-sa-error').text(message || page.data('text-failed')).prop('hidden', false);
		},

		/**
		 * @param {jQuery} page
		 */
		clearErrors: function(page) {
			page.find('.cb-sa-error').text('').prop('hidden', true);
			page.find('.cb-sa-field-error').text('');
			page.find('.cb-sa-field').removeClass('has-error');
		},

		/**
		 * The primary button: store what the step has, then go on.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		next: function(page, button) {

			const action = button.data('action');
			const step = page.data('step');

			if (action === 'storeFeatures') {
				const features = page.find('input[name="features[]"]:checked').map(function() { return this.value; }).get();
				module.send(page, button, 'storeFeatures', {features: features}, true);
				return;
			}

			if (action === 'storeStep') {
				// The step's fields as the Settings form posts them (names with brackets included), and
				// the people chosen for its roles. A field hidden by another one's value is not stored.
				const fields = page.find('.cb-sa-fields, .cb-sa-role').find(':input').filter(function() {
					return cbj(this).closest('.cb-sa-field[hidden]').length === 0;
				}).serialize();
				module.send(page, button, 'storeStep', 'step=' + encodeURIComponent(step) + (fields ? '&' + fields : ''), false);
				return;
			}

			module.send(page, button, action, {step: step}, true);
		},

		/**
		 * Posts a task of the assistant.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 * @param {string} task
		 * @param {Object|string} data An object, or a ready query string (field names with brackets)
		 * @param {boolean} alwaysGoOn Go to the next page even while the step's items are still open
		 */
		send: async function(page, button, task, data, alwaysGoOn) {

			if (button.hasClass('is-busy')) {
				return;
			}

			module.clearErrors(page);
			module.setBusy(button, true);

			const base = {
				option: 'com_configbox',
				controller: 'adminsetupassistant',
				task: task,
				output_mode: 'view_only',
				lang: server.config.languageCode,
				cb_form_token: page.data('form-token')
			};

			let response;

			try {
				const body = (typeof data === 'string') ? cbj.param(base) + '&' + data : cbj.param(cbj.extend(base, data));
				response = await server.requestUrl(server.endpointUrl('adminsetupassistant', task), body);
			}
			catch (error) {
				module.setBusy(button, false);
				module.showError(page, '');
				return;
			}

			if (!response.ok) {
				module.setBusy(button, false);
				module.showValidation(page, response);
				return;
			}

			const answer = response.data ?? {};

			if (!alwaysGoOn && answer.state === 'todo') {
				module.setBusy(button, false);
				module.showStillOpen(page, answer);
				return;
			}

			if (answer.nextUrl) {
				window.location.assign(answer.nextUrl);
				return;
			}

			window.location.reload();
		},

		/**
		 * Field-level issues next to their fields, everything else above the buttons.
		 *
		 * @param {jQuery} page
		 * @param {CbResponse} response
		 */
		showValidation: function(page, response) {

			const issues = response.validationIssues ?? [];
			const loose = [];

			issues.forEach(function(issue) {
				const field = page.find('.cb-sa-field[data-property="' + issue.field + '"]');
				if (field.length) {
					field.addClass('has-error').find('.cb-sa-field-error').text(issue.message);
				}
				else {
					loose.push(issue.message);
				}
			});

			if (loose.length || !issues.length) {
				const errors = response.errors ?? [];
				module.showError(page, loose.length ? loose.join(' ') : errors.join(' '));
			}
		},

		/**
		 * Saved, but the step's checklist items are still open: say so where the step's state is shown.
		 *
		 * @param {jQuery} page
		 * @param {Object} answer state, stateLabel, items
		 */
		showStillOpen: function(page, answer) {

			module.applyState(page, answer);
			page.find('.cb-sa-open-lead-text').text(page.data('text-saved-open'));
			page.find('#cb-sa-step-title').trigger('focus');
		},

		/**
		 * @param {jQuery} page
		 * @returns {Object} The page's texts (data-texts)
		 */
		texts: function(page) {
			return page.data('texts') || {};
		},

		/**
		 * Shows where the step stands now, as the server said: its badge, its place in the progress
		 * list, and what is still missing (the box goes when nothing is).
		 *
		 * @param {jQuery} page
		 * @param {Object} answer state, stateLabel, items, plan (sales partners step)
		 */
		applyState: function(page, answer) {

			const icons = {done: 'fa-check-circle', todo: 'fa-exclamation-circle', skipped: 'fa-forward', review: 'fa-circle'};
			const state = answer.state || 'review';
			const badge = 'cb-sa-badge cb-sa-badge--' + state;

			const header = page.find('.cb-sa-step-state');
			header.attr('class', 'cb-sa-step-state ' + badge);
			header.find('.fa').attr('class', 'fa ' + (icons[state] || 'fa-circle'));
			header.find('.cb-sa-step-state-text').text(answer.stateLabel);

			const progress = page.find('.cb-sa-steps-item[data-step-key="' + page.data('step') + '"]');
			progress.attr('data-step-state', state);
			const progressBadge = progress.find('.cb-sa-steps-state');
			progressBadge.attr('class', 'cb-sa-steps-state ' + badge).empty()
				.append(cbj('<span aria-hidden="true">').addClass('fa ' + (icons[state] || 'fa-circle')))
				.append(document.createTextNode(' ' + answer.stateLabel));

			module.renderOpenItems(page, answer.items ?? [], answer.plan ?? []);
		},

		/**
		 * The box of what is still missing, built again from the step's items.
		 *
		 * @param {jQuery} page
		 * @param {Object[]} items
		 * @param {Object[]} plan The sales partners fix's plan (that step only)
		 */
		renderOpenItems: function(page, items, plan) {

			const texts = module.texts(page);
			const box = page.find('.cb-sa-open');
			const list = box.find('.cb-sa-open-list').empty();
			const accountsShown = page.find('.cb-sa-account').length > 0;

			items.forEach(function(item) {

				const isAccounts = (item.key === 'groups-backfill' && accountsShown);
				const isPartners = (item.key === 'partner-order-pricing' && plan.length > 0);
				const entry = cbj('<li>').attr('data-setup-check', item.key);

				entry.append(cbj('<strong>').text(item.title)).append(' ');
				entry.append(cbj('<span class="cb-sa-open-problem">').text(isAccounts ? texts.assignSeeBelow : item.problem));

				if (isPartners) {
					entry.append(module.renderPartners(page, item, plan));
				}
				else if (!isAccounts && (item.problemItems ?? []).length) {
					const sub = cbj('<ul>');
					item.problemItems.forEach(function(problemItem) {
						const line = cbj('<li>');
						if (problemItem.label) {
							line.append(cbj('<strong>').text(problemItem.label)).append(' - ');
						}
						sub.append(line.append(document.createTextNode(problemItem.text)));
					});
					entry.append(sub);
				}

				// In a new tab: the assistant stays where it is. Not for what the page settles itself.
				const isInline = (page.data('inline-items') || []).indexOf(item.key) !== -1;
				if (item.fixLink && !isAccounts && !isInline) {
					const link = cbj('<a class="cb-sa-open-link" target="_blank" rel="noopener">').attr('href', item.fixLink).text(item.fixLabel);
					link.append(cbj('<span class="visually-hidden">').text(' ' + (texts.newTab || page.data('text-new-tab'))));
					entry.append(' ').append(link);
				}

				list.append(entry);
			});

			box.prop('hidden', items.length === 0);
		},

		/**
		 * The flagged sales partners - each opens its record in a dialog - and the fix button.
		 *
		 * @param {jQuery} page
		 * @param {Object} item The checklist item (its problemItems say why, in the plan's order)
		 * @param {Object[]} plan
		 * @returns {jQuery[]}
		 */
		renderPartners: function(page, item, plan) {

			const texts = module.texts(page);
			const sub = cbj('<ul class="cb-sa-partners">');

			plan.forEach(function(entry, index) {
				const why = (item.problemItems ?? [])[index]?.text ?? '';
				const line = cbj('<li>').attr('data-partner-id', entry.id);
				line.append(cbj('<button type="button" class="btn btn-link cb-sa-partner-edit">').attr('data-partner-id', entry.id).text(entry.name));
				if (why) {
					line.append(' ').append(cbj('<span class="cb-sa-partner-why">').text('- ' + why));
				}
				sub.append(line);
			});

			const out = [sub];

			if (plan.some((entry) => entry.fixable) && page.find('.cb-sa-next').length) {
				out.push(cbj('<button type="button" class="btn btn-outline-primary btn-sm cb-sa-partner-fix">')
					.append('<span class="fa fa-wrench" aria-hidden="true"></span> ')
					.append(document.createTextNode(texts.fixButton || '')));
			}

			return out;
		},

		/**
		 * Asks the server where the step stands, and shows it (after a dialog that may have changed it).
		 *
		 * @param {jQuery} page
		 */
		refreshState: async function(page) {

			let response;

			try {
				response = await server.request('adminsetupassistant', 'getStepState', {step: page.data('step')});
			}
			catch (error) {
				return;
			}

			if (response.ok) {
				module.applyState(page, response.data ?? {});
			}
		},

		// ============================================================================================
		// Groups step - the accounts in no group
		// ============================================================================================

		/**
		 * @param {jQuery} page
		 * @returns {String[]} The ticked accounts
		 */
		getPicked: function(page) {
			return page.find('.cb-sa-account-pick:checked').map(function() { return this.value; }).get();
		},

		/**
		 * The button says how many accounts it puts into the group; "Tick all" follows the rows.
		 *
		 * @param {jQuery} page
		 */
		updateSelection: function(page) {

			const button = page.find('.cb-sa-assign-run');

			if (!button.length) {
				return;
			}

			const texts = module.texts(page);
			const picked = module.getPicked(page).length;
			const all = page.find('.cb-sa-account-pick').length;
			const toggle = page.find('.cb-sa-accounts-all');

			toggle.prop('checked', all > 0 && picked === all).prop('indeterminate', picked > 0 && picked < all);
			page.find('.cb-sa-account').each(function() {
				cbj(this).toggleClass('is-picked', cbj(this).find('.cb-sa-account-pick').prop('checked'));
			});

			let label = texts.assignNone;
			if (picked === 1) {
				label = texts.assignOne;
			}
			else if (picked > 1) {
				label = (texts.assignMany || '').replace('%d', String(picked));
			}

			button.find('.cb-sa-idle').text(label);

			if (!button.hasClass('is-busy')) {
				button.prop('disabled', picked === 0);
			}

			if (picked > 0) {
				page.find('[data-field-error="ids"]').text('');
			}
		},

		/**
		 * Puts the ticked accounts into the chosen group(s). Checked here first, then by the server;
		 * the rows of the accounts placed go, the rest stay ticked with the reason shown.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		assign: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const texts = module.texts(page);
			const ids = module.getPicked(page);
			const website = page.find('.cb-sa-assign-website');
			const customer = page.find('.cb-sa-assign-customer');
			const result = page.find('.cb-sa-assign-result');

			module.clearAssignErrors(page);
			result.prop('hidden', true).empty();

			const issues = [];
			if (!ids.length) {
				issues.push({field: 'ids', message: texts.noneSelected});
			}
			if (website.val() === '') {
				issues.push({field: 'website_group_id', message: texts.chooseGroup});
			}
			if (issues.length) {
				module.showAssignIssues(page, issues);
				return;
			}

			module.setBusy(button, true);
			website.prop('disabled', true);
			customer.prop('disabled', true);
			page.find('.cb-sa-account-pick, .cb-sa-accounts-all').prop('disabled', true);

			let response;

			try {
				response = await server.request('adminsetupassistant', 'assignAccounts', {
					ids: ids.join(','),
					website_group_id: website.val(),
					customer_group_id: customer.val(),
					cb_form_token: page.data('form-token')
				});
			}
			catch (error) {
				response = {ok: false, errors: [], validationIssues: []};
			}

			module.setBusy(button, false);
			website.prop('disabled', false);
			customer.prop('disabled', false);
			page.find('.cb-sa-account-pick, .cb-sa-accounts-all').prop('disabled', false);

			if (!response.ok) {
				if ((response.validationIssues ?? []).length) {
					module.showAssignIssues(page, response.validationIssues);
				}
				else {
					module.showAssignResult(page, 'danger', [(response.errors ?? []).join(' ') || page.data('text-failed')]);
				}
				module.updateSelection(page);
				return;
			}

			const answer = response.data ?? {};
			const placed = (answer.placed ?? []).map(String);

			page.find('.cb-sa-account').each(function() {
				const row = cbj(this);
				if (placed.indexOf(String(row.data('account-id'))) !== -1) {
					row.remove();
				}
			});

			const lines = [answer.message];
			(answer.skipped ?? []).forEach((item) => lines.push(item.name + ': ' + item.reason));
			(answer.notes ?? []).forEach((note) => lines.push(note));

			const left = page.find('.cb-sa-account').length;
			page.find('.cb-sa-accounts-count').text(String(left));

			if (left === 0) {
				lines.push(texts.allPlaced);
				page.find('.cb-sa-accounts-scroll, .cb-sa-assign, .cb-sa-accounts-intro').remove();
			}

			module.showAssignResult(page, (answer.skipped ?? []).length ? 'warning' : 'success', lines);
			module.applyState(page, answer);
			module.updateSelection(page);
		},

		/**
		 * @param {jQuery} page
		 */
		clearAssignErrors: function(page) {
			page.find('.cb-sa-assign .is-invalid').removeClass('is-invalid');
			page.find('.cb-sa-assign-error').text('');
		},

		/**
		 * Each issue under its field; the ticks' issue under the bar.
		 *
		 * @param {jQuery} page
		 * @param {Object[]} issues field, message
		 */
		showAssignIssues: function(page, issues) {
			issues.forEach(function(issue) {
				const field = page.find('.cb-sa-assign-field[data-field="' + issue.field + '"]');
				if (field.length) {
					field.find('.form-select').addClass('is-invalid');
					field.find('.cb-sa-assign-error').text(issue.message);
				}
				else {
					page.find('[data-field-error="ids"]').text(issue.message);
				}
			});
			page.find('.cb-sa-assign .is-invalid').first().trigger('focus');
		},

		/**
		 * @param {jQuery} page
		 * @param {String} kind success | warning | danger
		 * @param {String[]} lines
		 */
		showAssignResult: function(page, kind, lines) {
			const box = page.find('.cb-sa-assign-result').empty().attr('class', 'cb-sa-assign-result alert alert-' + kind);
			const list = cbj('<ul class="mb-0">');
			lines.filter(Boolean).forEach((line) => list.append(cbj('<li>').text(line)));
			box.append(list).prop('hidden', false);
		},

		/**
		 * The customer groups list in a dialog. Its own add and edit forms open in a second dialog over
		 * it (the list sits in an .intra-list, Kenedo's pattern); their validation shows there. When the
		 * dialog closes, the customer groups to choose from are fetched again.
		 *
		 * @param {jQuery} page
		 */
		openCustomerGroups: function(page) {

			const texts = module.texts(page);
			const modal = kenedo.getReusableModal(
				'cb-sa-customer-groups-modal',
				'<div class="modal cb-modal cb-sa-customer-groups-modal" tabindex="-1" role="dialog" aria-labelledby="cb-sa-customer-groups-title"><div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content"></div></div></div>'
			);
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();

			const header = cbj('<div class="modal-header"></div>').appendTo(content);
			cbj('<h5 class="modal-title" id="cb-sa-customer-groups-title"></h5>').text(texts.customerGroupsTitle).appendTo(header);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.close).appendTo(header);

			const body = cbj('<div class="modal-body p-3"></div>').appendTo(content);
			cbj('<p class="form-text mt-0"></p>').text(texts.customerGroupsIntro).appendTo(body);
			const target = cbj('<div class="intra-list cb-sa-customer-groups-list"><div class="cb-sa-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ' + cbj('<span>').text(texts.working).html() + '</div></div>').appendTo(body);

			const footer = cbj('<div class="modal-footer"></div>').appendTo(content);
			cbj('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"></button>').text(texts.close).appendTo(footer);

			if (!modal.data('cb-sa-watches')) {
				modal.data('cb-sa-watches', true);
				// Native listener: Bootstrap 5's event names contain dots, jQuery never matches them.
				nativeModal.addEventListener('hidden.bs.modal', function() {
					const current = modal.data('cb-sa-page');
					modal.find('.modal-content').empty();
					if (current) {
						module.reloadCustomerGroups(current);
					}
				});
			}

			modal.data('cb-sa-page', page);

			(bootstrap.Modal.getInstance(nativeModal) || new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'})).show();

			server.injectHtml(target, 'admincustomergroups', 'display', {}, function() {
				target.find('.cb-sa-loading').remove();
			});
		},

		/**
		 * A back-office list (payment methods, shipping methods) in a dialog, as the customer groups'.
		 * Its New and Edit open Kenedo's form in a second dialog over it, with the form's own checks.
		 * Closing it reloads the step: what it lists and where it stands follow what was changed.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button data-list-controller, data-dialog-title, data-dialog-intro
		 */
		openListDialog: function(page, button) {

			if (!button.data('list-controller')) {
				return;
			}

			const texts = module.texts(page);
			const modal = kenedo.getReusableModal(
				'cb-sa-list-modal',
				'<div class="modal cb-modal cb-sa-list-modal" tabindex="-1" role="dialog" aria-labelledby="cb-sa-list-title"><div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><div class="modal-content"></div></div></div>'
			);
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();

			const header = cbj('<div class="modal-header"></div>').appendTo(content);
			cbj('<h5 class="modal-title" id="cb-sa-list-title"></h5>').text(button.data('dialog-title')).appendTo(header);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.close).appendTo(header);

			const body = cbj('<div class="modal-body p-3"></div>').appendTo(content);
			cbj('<p class="form-text mt-0 cb-sa-list-intro"></p>').text(button.data('dialog-intro')).appendTo(body);
			const target = cbj('<div class="intra-list cb-sa-list-body"><div class="cb-sa-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ' + cbj('<span>').text(texts.working).html() + '</div></div>').appendTo(body);
			target.attr('data-list-controller', button.data('list-controller'));

			const footer = cbj('<div class="modal-footer"></div>').appendTo(content);
			cbj('<button type="button" class="btn btn-primary" data-bs-dismiss="modal"></button>').text(texts.listDialogClose || texts.close).appendTo(footer);

			if (!modal.data('cb-sa-watches')) {
				modal.data('cb-sa-watches', true);
				// Native listener: Bootstrap 5's event names contain dots, jQuery never matches them.
				nativeModal.addEventListener('hidden.bs.modal', function() {
					modal.find('.modal-content').empty();
					const current = modal.data('cb-sa-page');
					if (current && document.body.contains(current.get(0))) {
						current.addClass('cb-sa-reloading');
						window.location.reload();
					}
				});
			}

			modal.data('cb-sa-page', page);

			(bootstrap.Modal.getInstance(nativeModal) || new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'})).show();

			server.injectHtml(target, button.data('list-controller'), 'display', {}, function() {
				target.find('.cb-sa-loading').remove();
				target.addClass('cb-sa-list-loaded');
			});
		},

		/**
		 * The customer groups to choose from, fetched again (after the dialog). What was chosen stays
		 * chosen while it is still there.
		 *
		 * @param {jQuery} page
		 */
		reloadCustomerGroups: async function(page) {

			const select = page.find('.cb-sa-assign-customer');

			if (!select.length) {
				return;
			}

			let response;

			try {
				response = await server.request('adminsetupassistant', 'getCustomerGroups', {});
			}
			catch (error) {
				return;
			}

			if (!response.ok) {
				return;
			}

			const chosen = select.val();
			const keep = select.find('option[value=""]').first().clone();

			select.empty().append(keep);
			(response.data?.groups ?? []).forEach(function(group) {
				cbj('<option>').attr('value', String(group.id)).text(group.title).appendTo(select);
			});

			select.val(select.find('option[value="' + chosen + '"]').length ? chosen : '');
			select.attr('data-groups-loaded', String(Date.now()));
		},

		// ============================================================================================
		// Sales partners step
		// ============================================================================================

		/**
		 * A partner's record in a dialog (as the sales partner map opens it); the step's state is asked
		 * for again when it closes - a change there may have settled the item.
		 *
		 * @param {jQuery} page
		 * @param {Number} id
		 */
		editPartner: function(page, id) {

			kenedo.openDetailsFormModal(null, null, 'companies', 'edit', id);

			const modal = document.querySelector('.intra-list-modal');

			if (!modal || modal.dataset.saWatches) {
				return;
			}

			modal.dataset.saWatches = '1';
			modal.addEventListener('hidden.bs.modal', function() {
				if (document.body.contains(page.get(0))) {
					module.refreshState(page);
				}
			});
		},

		/**
		 * The confirm of the fix: which partners change, and how; which cannot be changed here, and
		 * why. Confirming sends the ones listed to change.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} trigger
		 */
		confirmPartnerFix: async function(page, trigger) {

			if (trigger.hasClass('is-busy')) {
				return;
			}

			const texts = module.texts(page);

			// The plan as it is now (somebody may have changed a partner in the meantime).
			module.setBusy(trigger, true);
			let state;
			try {
				state = await server.request('adminsetupassistant', 'getStepState', {step: page.data('step')});
			}
			catch (error) {
				state = null;
			}
			module.setBusy(trigger, false);

			if (!state?.ok) {
				module.showError(page, '');
				return;
			}

			const plan = state.data?.plan ?? [];
			const fixable = plan.filter((entry) => entry.fixable);
			const left = plan.filter((entry) => !entry.fixable);

			const modal = kenedo.getReusableModal(
				'cb-sa-partner-fix-modal',
				'<div class="modal cb-modal cb-sa-partner-fix-modal" tabindex="-1" role="dialog" aria-labelledby="cb-sa-partner-fix-title"><div class="modal-dialog modal-dialog-centered" role="document" style="--bs-modal-width: calc(38 * var(--cbx-rem, 1rem))"><div class="modal-content"></div></div></div>'
			);
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();

			const header = cbj('<div class="modal-header"></div>').appendTo(content);
			cbj('<h5 class="modal-title" id="cb-sa-partner-fix-title"></h5>').text(texts.fixTitle).appendTo(header);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.cancel).appendTo(header);

			const body = cbj('<div class="modal-body p-3"></div>').appendTo(content);
			cbj('<p></p>').text(texts.fixIntro).appendTo(body);

			if (fixable.length) {
				cbj('<p class="fw-semibold mb-1"></p>').text(texts.fixWillChange).appendTo(body);
				const list = cbj('<ul class="cb-sa-fix-list cb-sa-fix-list--change"></ul>').appendTo(body);
				fixable.forEach(function(entry) {
					cbj('<li>').attr('data-partner-id', entry.id)
						.append(cbj('<strong>').text(entry.name)).append(' - ')
						.append(document.createTextNode(texts.fixChange.replace('%1$s', entry.from).replace('%2$s', entry.to)))
						.appendTo(list);
				});
			}
			else {
				cbj('<p></p>').text(texts.fixNothing).appendTo(body);
			}

			if (left.length) {
				cbj('<p class="fw-semibold mb-1"></p>').text(texts.fixNotChanged).appendTo(body);
				const list = cbj('<ul class="cb-sa-fix-list cb-sa-fix-list--left"></ul>').appendTo(body);
				left.forEach(function(entry) {
					cbj('<li>').attr('data-partner-id', entry.id).append(cbj('<strong>').text(entry.name)).append(' - ').append(document.createTextNode(entry.reason)).appendTo(list);
				});
			}

			const problem = cbj('<div class="alert alert-danger py-2 px-3 mt-3 mb-0" role="alert" hidden></div>').appendTo(body);

			const footer = cbj('<div class="modal-footer"></div>').appendTo(content);
			cbj('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"></button>').text(texts.cancel).appendTo(footer);

			let apply = null;

			if (fixable.length) {
				const label = (fixable.length === 1) ? texts.fixApplyOne : texts.fixApplyMany.replace('%d', String(fixable.length));
				apply = cbj('<button type="button" class="btn btn-primary cb-sa-partner-fix-apply"></button>')
					.append(cbj('<span class="cb-sa-idle"></span>').text(label))
					.append(cbj('<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> </span>').append(document.createTextNode(texts.working)))
					.appendTo(footer);

				apply.on('click', async function() {

					if (apply.hasClass('is-busy')) {
						return;
					}

					module.setBusy(apply, true);
					problem.prop('hidden', true).text('');

					let response;
					try {
						response = await server.request('adminsetupassistant', 'fixPartnerPricing', {
							ids: fixable.map((entry) => entry.id).join(','),
							cb_form_token: page.data('form-token')
						});
					}
					catch (error) {
						response = {ok: false, errors: []};
					}

					module.setBusy(apply, false);

					if (!response.ok) {
						problem.text((response.errors ?? []).join(' ') || page.data('text-failed')).prop('hidden', false);
						return;
					}

					modal.data('cb-sa-answer', response.data ?? {});
					bootstrap.Modal.getInstance(nativeModal).hide();
				});
			}

			modal.removeData('cb-sa-answer');

			nativeModal.addEventListener('hidden.bs.modal', function onHidden() {
				nativeModal.removeEventListener('hidden.bs.modal', onHidden);
				const answer = modal.data('cb-sa-answer');
				content.empty();
				if (answer) {
					const lines = [answer.message];
					(answer.skipped ?? []).forEach((item) => lines.push(item.name + ': ' + item.reason));
					module.showPartnerResult(page, lines, (answer.skipped ?? []).length ? 'warning' : 'success');
					module.applyState(page, answer);
				}
				trigger.trigger('focus');
			});

			(bootstrap.Modal.getInstance(nativeModal) || new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'})).show();
		},

		/**
		 * @param {jQuery} page
		 * @param {String[]} lines
		 * @param {String} kind success | warning
		 */
		showPartnerResult: function(page, lines, kind) {
			let box = page.find('.cb-sa-partner-result');
			if (!box.length) {
				box = cbj('<div class="cb-sa-partner-result" role="status" aria-live="polite"></div>').insertAfter(page.find('.cb-sa-open'));
			}
			const list = cbj('<ul class="mb-0">');
			lines.filter(Boolean).forEach((line) => list.append(cbj('<li>').text(line)));
			box.attr('class', 'cb-sa-partner-result alert alert-' + kind).empty().append(list);
		},

		/**
		 * An action step: run the dashboard's task, note the step as done, show the step again.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		runTask: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			module.clearErrors(page);
			module.setBusy(button, true);

			const token = page.data('form-token');
			let response;

			try {
				response = await server.request('admindashboard', button.data('task'), {cb_form_token: token});
				if (response.ok) {
					response = await server.request('adminsetupassistant', 'confirmStep', {step: page.data('step'), cb_form_token: token});
				}
			}
			catch (error) {
				response = null;
			}

			if (response?.ok) {
				window.location.reload();
				return;
			}

			module.setBusy(button, false);
			module.showError(page, (response?.errors ?? []).join(' '));
		},

		/**
		 * Copies a scheduler line.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		copy: async function(page, button) {

			const target = document.getElementById(button.data('copy-target'));

			if (!target) {
				return;
			}

			const text = target.textContent;

			try {
				await navigator.clipboard.writeText(text);
			}
			catch (error) {
				// No clipboard access (an http page, a browser that refuses): select the line instead.
				const range = document.createRange();
				range.selectNodeContents(target);
				const selection = window.getSelection();
				selection.removeAllRanges();
				selection.addRange(range);
				return;
			}

			const label = button.find('.cb-sa-copy-text');
			const before = label.text();
			label.text(page.data('text-copied'));
			window.setTimeout(function() {
				label.text(before);
			}, 2000);
		}

	};

	return module;

});
