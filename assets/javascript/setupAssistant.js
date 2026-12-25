/**
 * @module configbox/setupAssistant
 *
 * The setup assistant's page (view adminsetupassistant): one step at a time, with the phases on top and the steps on
 * the left. Everything happens on the page:
 *
 *  - Save and continue stores the step by XHR. While it works, Back and Set up later are disabled and the button says
 *    "Saving…"; then "Saved" stands beside it, a toast says so, and the next step is loaded into the page
 *    (kenedo.loadSubview: the address changes, Back in the browser goes back). A step still missing something after
 *    saving stays, says "Saved. Something is still missing." (or, where the step shows what is missing itself, "Saved.
 *    Still needed before you go on – " with the checklist item's own sentence), and its button goes on.
 *  - A refused save puts each message under its field (the label turns red) and a summary at the top that links to
 *    the fields ("1 thing to fix before saving").
 *  - Leaving a step with changes not saved asks first (Stay / Leave without saving / Save and leave).
 *  - Links to other back-office screens (a checklist item's fix) open in a side panel beside the step
 *    (.cb-sa-panel-link); guide links open in the help drawer. "Open the builder" keeps its new tab.
 *  - "Ask the assistant" opens the back office's assistant panel with a question about the step
 *    (configbox/adminassistant::offerMessage) - the panel itself is not part of this page.
 *
 * Events, dispatched on the view element (they bubble):
 *  - cbx:setup-step-saved     detail {step, state} - a step was stored (also "Set up later")
 *  - cbx:setup-step-shown     detail {step}         - a step is on the page (full load or XHR)
 *  - cbx:setup-step-refused   detail {step, issues} - a save was refused
 *
 * Without leaving the page, from before:
 *  - the accounts step puts ticked accounts that are in no group into a website group (assignAccounts).
 *  - the sales partners step opens a partner's record in a dialog and fixes their pricing in one go.
 *  - Payment and shipping opens the real payment and shipping method lists in a dialog (.cb-sa-list-dialog).
 *
 * `bootstrap` is the injected module, never the global; its events are native (addEventListener).
 *
 * @see ConfigboxControllerAdminsetupassistant
 */
define(['cbj', 'configbox/server', 'kenedo', 'bootstrap', 'configbox/adminComplianceSwitches', 'configbox/disclosure'], function(cbj, server, kenedo, bootstrap, complianceSwitches, disclosure) {
	'use strict';

	/** A toast to show once the next step is on the page (set before it is loaded). */
	let pendingToast = '';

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

				// What was changed and not saved yet - asked about before leaving the step.
				page.on('input change', '.cb-sa-body :input', function() {
					page.data('dirty', true);
				});

				// Links to steps, the phases, Back, Close, the welcome's and the overview's buttons: by XHR, after
				// asking when something is not saved.
				page.on('click', 'a.cb-sa-back, a.cb-sa-close, a.cb-sa-start, a.cb-sa-goto-step, .cb-sa-steps-link, .cb-sa-phase-link, .cb-sa-overview a.btn, .cb-sa-summary a, .cb-sa-upgrade-list a, a.cb-sa-next-readonly', function(event) {
					if (event.metaKey || event.ctrlKey || event.shiftKey) {
						return;
					}
					event.preventDefault();
					module.leave(page, this.href);
				});

				page.on('click', '.cb-sa-leave-discard', function() {
					module.closeLeaveDialog(page);
					module.go(page, page.data('leave-url'));
				});

				page.on('click', '.cb-sa-leave-save', function() {
					module.closeLeaveDialog(page);
					page.data('after-save-url', page.data('leave-url'));
					page.find('.cb-sa-next').trigger('click');
				});

				// The summary of a refused save, and a missing thing's "Fill it in": to the field.
				page.on('click', '.cb-sa-validation-list a, .cb-sa-open-field', function(event) {
					event.preventDefault();
					module.focusField(page, this.dataset.field);
				});

				// Narrow screens: the list of steps opens from its button.
				page.on('click', '.cb-sa-progress-toggle', function() {
					const progress = cbj(this).closest('.cb-sa-progress');
					const open = !progress.hasClass('is-open');
					progress.toggleClass('is-open', open);
					this.setAttribute('aria-expanded', open ? 'true' : 'false');
				});

				// Ask the assistant: the back office's assistant panel, with a question about the step.
				page.on('click', '.cb-sa-ask', function() {
					const question = this.dataset.ask || '';
					cbrequire(['configbox/adminassistant'], function(assistant) {
						assistant.offerMessage(question);
					});
				});

				// A back-office screen beside the step.
				page.on('click', '.cb-sa-panel-link', function(event) {
					if (event.metaKey || event.ctrlKey || event.shiftKey) {
						return;
					}
					event.preventDefault();
					module.openPanel(page, this.href, this.dataset.panelTitle || this.textContent);
				});

				// Your AI helper: the key checked without saving, the provider's note, Replace.
				page.on('click', '.cb-sa-ai-check', function() {
					module.checkAiKey(page, cbj(this));
				});

				page.on('change', 'input[name="ai_provider"]', function() {
					const provider = this.value;
					page.find('.cb-sa-ai-note-for').each(function() {
						this.hidden = (this.dataset.provider !== provider);
					});
					page.find('.cb-sa-ai-result').empty();
				});

				page.on('click', '.cb-sa-licence-replace:not(.cb-disclosure)', function() {
					const field = page.find('#cb-sa-licence-key-field');
					const open = field.prop('hidden');
					field.prop('hidden', !open);
					this.setAttribute('aria-expanded', open ? 'true' : 'false');
					if (open) {
						field.find('input').trigger('focus');
					}
				});

				// Languages, currencies and prices: currency rows.
				page.on('click', '.cb-sa-currency-add', function() {
					module.addCurrencyRow(page);
				});

				page.on('click', '.cb-sa-currency-remove', function() {
					cbj(this).closest('tr').remove();
					page.data('dirty', true);
					page.find('.cb-sa-currencies').toggleClass('is-empty', page.find('.cb-sa-currency-row').length === 0);
				});

				// Who handles what: a role's "Change" opens the people picker over the step.
				page.on('click', '.cb-sa-role-change', function() {
					const button = this;
					cbrequire(['configbox/setupRolePicker'], function(picker) {
						picker.open(page, button);
					});
				});

				// The legal step: write or edit a legal text in the dialog over the step.
				page.on('click', '.cb-sa-legal-edit', function() {
					const opener = this;
					cbrequire(['configbox/setupLegalTexts'], function(legalTexts) {
						legalTexts.open(page, opener.dataset.legalText, opener);
					});
				});

				// A legal text saved from a step's list of what is missing (the privacy step's "no privacy policy"):
				// the step says again what is still missing.
				this.addEventListener('cbx:legal-text-saved', function() {
					module.refreshState(page);
				});

				// "Write them" in the step's list of what is missing: the first legal text not written yet.
				page.on('click', '.cb-sa-legal-first', function() {
					const first = page.find('.cb-sa-legal-row[data-state="missing"] .cb-sa-legal-edit').get(0);
					first?.click();
				});

				// "Add them": the store's address and VAT ID in a dialog over the step, saved where "Your business" keeps them.
				page.on('click', '.cb-sa-address-open', function() {
					const dialog = page.find('.cb-sa-address-dialog');
					dialog.find('.cb-sa-address-field').removeClass('has-error').find('.cb-sa-field-error').empty();
					dialog.find('.cb-sa-address-error').prop('hidden', true).empty();
					bootstrap.Modal.getOrCreateInstance(dialog.get(0)).show();
				});

				page.on('click', '.cb-sa-address-save', function() {
					module.storeAddress(page, cbj(this));
				});

				// The privacy step: ask again whether the private folders can be opened from the web.
				page.on('click', '.cb-sa-folders-check', async function() {
					const button = cbj(this);
					if (button.hasClass('is-busy')) {
						return;
					}
					module.setBusy(button, true);
					let response;
					try {
						response = await server.request('adminsetupassistant', 'checkPrivateFolders', {cb_form_token: page.data('form-token')});
					}
					catch (error) {
						response = {ok: false, errors: []};
					}
					if (!response.ok) {
						module.setBusy(button, false);
						module.showError(page, (response.errors ?? []).join(' '));
						return;
					}
					const box = button.closest('.cb-sa-folders-box');
					const fresh = cbj(response.data.html);
					box.replaceWith(fresh);
					// Still open: keep the help open, so the result is seen where the button was
					if (response.data.state !== 'protected') {
						fresh.find('.cb-sa-folders-help').prop('hidden', false);
						fresh.find('.cb-sa-folders-how').attr('aria-expanded', 'true');
					}
				});

				// The end screen: add the sample product, then open it.
				page.on('click', '.cb-sa-add-sample', function() {
					module.addSampleProduct(page, cbj(this));
				});

				// The upgrader's welcome: ask again in a few days.
				page.on('click', '.cb-sa-remind-later', function() {
					module.send(page, cbj(this), 'remindLater', {}, true);
				});

				// The country step, and a step's switch the law requires (the cookie consent on Data protection):
				// the warning shows while it is switched off.
				page.on('change', '.cb-compliance-switch, .cb-sa-switch .form-check-input', function() {
					cbj(this).closest('.cb-compliance-row, .cb-sa-switch').find('[data-cb-sa-required-off]').prop('hidden', this.checked);
				});

				// The country step: a changed answer brings the list for it (the page asked again, its list swapped in).
				page.on('change', '.cb-sa-compliance-answer, .cb-sa-country-select', function() {
					module.refreshCompliance(page);
				});

				page.on('click', '.cb-sa-skip', function() {
					module.send(page, cbj(this), 'skipStep', {step: page.data('step')}, true);
				});

				page.on('click', '.cb-sa-run-task', function() {
					module.runTask(page, cbj(this));
				});

				page.on('click', '.cb-sa-check-again', function() {
					module.setBusy(cbj(this), true);
					module.go(page, window.location.href);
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

				// The private folders: "How to protect them" opens the help under the line; the jobs' "How to add them"
				page.on('click', '.cb-sa-folders-how, .cb-sa-jobs-howto-toggle', function() {
					const button = cbj(this);
					const open = button.attr('aria-expanded') !== 'true';
					button.attr('aria-expanded', open ? 'true' : 'false');
					cbj(document.getElementById(button.attr('aria-controls'))).prop('hidden', !open);
				});

				// A role's kinds of request with people of their own: folded until asked for.
				page.on('click', '.cb-sa-role-kinds-toggle:not(.cb-disclosure)', function() {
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

				// An AI provider's key (part field_key): Replace opens the input; the key is checked when the field is
				// left with something typed, and with the button - never on every keystroke.
				page.on('click', '.cb-sa-key-replace', function() {
					const key = cbj(this).closest('.cb-sa-key');
					key.removeClass('is-stored').find('.cb-sa-key-stored').prop('hidden', true);
					key.find('.cb-sa-key-entry').prop('hidden', false);
					key.find('.cb-sa-key-input').prop('disabled', false).trigger('focus');
				});

				page.on('change', '.cb-sa-key-input', function() {
					if (String(this.value).trim() !== '') {
						module.checkKey(page, cbj(this).closest('.cb-sa-key'));
					}
				});

				page.on('click', '.cb-sa-key-check', function() {
					module.checkKey(page, cbj(this).closest('.cb-sa-key'));
				});

				// A dialog of the step (groups_dialog, customergroup_dialog and the like): opened by a button naming it
				// (data-dialog), sent by its .cb-sa-dialog-submit (data-task of this controller).
				page.on('click', '.cb-sa-dialog-open', function() {
					const dialog = page.find('#' + this.dataset.dialog);
					if (dialog.length) {
						module.resetDialog(dialog);
						// A list that searches as you type (the buyer's account)
						const remote = dialog.find('select[data-picker-search-url]:not(.tomselected)');
						if (remote.length) {
							cbrequire(['configbox/tomselect'], function(tomselect) {
								remote.each(function() {
									tomselect.enhance(this);
								});
							});
						}
						bootstrap.Modal.getOrCreateInstance(dialog.get(0)).show();
					}
				});

				page.on('click', '.cb-sa-dialog-submit', function() {
					module.submitDialog(page, cbj(this));
				});

				// A dialog field shown for one choice of a radio group (data-shown-when = the value)
				page.on('change', '.cb-sa-dialog input[type="radio"]', function() {
					const dialog = cbj(this).closest('.cb-sa-dialog');
					const value = this.value;
					dialog.find('[data-shown-when]').each(function() {
						this.hidden = (this.dataset.shownWhen !== value) && dialog.find('input[type="radio"][value="' + this.dataset.shownWhen + '"]:checked').length === 0;
					});
				});

				// The new customer group is chosen for the accounts in no group right away
				page.on('cbx:setup-dialog-done', '.cb-sa-customergroup-dialog', function(event) {
					const group = event.detail?.data ?? event.originalEvent?.detail?.data;
					const select = page.find('.cb-sa-assign-customer');
					if (group?.id && select.length) {
						select.append(cbj('<option>').val(group.id).text(group.title)).val(String(group.id)).trigger('change');
					}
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

				// A list of more than 10 choices can be searched (the model of the AI assistant, countries and the like)
				const longLists = page.find('.cb-sa-field select:not([multiple]):not(.tomselected)').filter(function() {
					return this.options.length > 10;
				});
				if (longLists.length) {
					cbrequire(['configbox/tomselect'], function(tomselect) {
						longLists.each(function() {
							if (!this.classList.contains('tomselected')) {
								tomselect.enhance(this);
							}
						});
					});
				}

				// Land on the step's heading, so a keyboard or screen reader user starts at the step.
				if (window.location.search.indexOf('step=') !== -1) {
					page.find('#cb-sa-step-title').trigger('focus');
				}

				// The step before was saved: say so, and let this one come in.
				if (pendingToast !== '') {
					module.toast(page, pendingToast);
					page.find('.cb-sa-step').addClass('cb-sa-step--enter');
					pendingToast = '';
				}

				page.addClass('cb-sa-ready');

				if (page.data('step')) {
					module.dispatch(page, 'cbx:setup-step-shown', {step: page.data('step')});
				}
			});

		},

		/**
		 * Shows the fields that depend on a field's value (data-shown-for, data-shown-for-values) and
		 * hides the others. What was typed into a hidden one stays, but is not stored (next()). A step's
		 * own notes take part with the class cb-sa-shown-for (the invoices step: a line per e-invoice format).
		 * A store's part does the same with its own elements.
		 *
		 * @param {jQuery} page
		 * @param {string} name The field that changed
		 */
		showDependentFields: function(page, name) {

			const dependents = page.find('.cb-sa-field, .cb-sa-shown-for').filter(function() {
				return this.dataset.shownFor === name;
			});

			if (!dependents.length) {
				return;
			}

			// A radio's or a switch's value is the checked one's; a switch off falls back to its hidden 0
			const inputs = page.find('.cb-sa-field').filter(function() {
				return this.dataset.property === name;
			}).find(':input[name="' + name + '"]');
			let input = inputs.filter(':radio:checked, :checkbox:checked').last();
			if (!input.length) {
				input = inputs.not(':radio, :checkbox').first();
			}
			const value = String(input.val() ?? '');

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
			page.find('.cb-sa-validation').prop('hidden', true).find('.cb-sa-validation-list').empty();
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

			if (action === 'storeCompliance') {
				// The country, the answers, the switches (compliance_switches[<setting>]) and the tick; nameless
				// inputs (the visible switches) are left out by serialize()
				const fields = page.find('.cb-sa-compliance').find(':input').serialize();
				module.send(page, button, 'storeCompliance', fields, false);
				return;
			}

			if (action === 'goNext') {
				module.go(page, page.data('next-url'));
				return;
			}

			if (action === 'storeStep') {
				// The step's form as the Settings form posts it (names with brackets included), the people chosen for
				// its roles, and a step class's own fields. A field hidden by another one's value is not stored; the
				// fields of a closed section are.
				const fields = page.find('.cb-sa-body').find(':input').filter(function() {
					return cbj(this).closest('.cb-sa-field[hidden]').length === 0;
				}).serialize();
				module.send(page, button, 'storeStep', 'step=' + encodeURIComponent(step) + (fields ? '&' + fields : ''), false);
				return;
			}

			module.send(page, button, action, {step: step}, true);
		},

		/**
		 * The country step: asks for the page with the answers as they are now (compliance_preview=1) and swaps in
		 * "Where do you deliver?" (its labels depend on the country) and the list. The newest answer wins.
		 *
		 * @param {jQuery} page
		 */
		/**
		 * Saves the dialog "Your address and VAT ID" (task storeBusinessAddress); the step is shown again with the toast,
		 * so what depended on the address (the e-invoice note) is up to date. A refusal shows under its field.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		/**
		 * Asks the provider whether a key works (adminconfig.checkAiKey): the one typed in, else the stored one.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} key .cb-sa-key
		 */
		checkKey: async function(page, key) {

			const button = key.find('.cb-sa-key-check');
			if (button.hasClass('is-busy')) {
				return;
			}

			const input = key.find('.cb-sa-key-input');
			const typed = input.prop('disabled') ? '' : String(input.val() ?? '').trim();
			const data = {provider: key.data('provider')};
			if (typed !== '') {
				data.key = typed;
			}

			const result = key.find('.cb-sa-key-result').removeClass('is-ok is-refused').empty();
			key.removeClass('has-error').closest('.cb-sa-field').removeClass('has-error');
			input.removeAttr('aria-invalid');
			module.setBusy(button, true);

			let answer = {ok: false, message: page.data('text-failed') || ''};
			try {
				const response = await server.request('adminconfig', 'checkAiKey', data);
				answer = response.ok ? (response.data ?? answer) : {ok: false, message: (response.errors ?? []).join(' ') || answer.message};
			}
			catch (error) {
				// answer stays: could not be checked
			}

			module.setBusy(button, false);

			const ok = answer.ok === true;
			result.addClass(ok ? 'is-ok' : 'is-refused')
				.append(cbj('<span class="fa" aria-hidden="true"></span>').addClass(ok ? 'fa-check' : 'fa-exclamation-triangle'))
				.append(document.createTextNode(' ' + (ok ? key.data('text-works') : answer.message)));
			if (!ok) {
				// The field's label turns red with it
				key.addClass('has-error').closest('.cb-sa-field').addClass('has-error');
				input.attr('aria-invalid', 'true');
			}

			key.get(0).dispatchEvent(new CustomEvent('cbx:setup-key-checked', {bubbles: true, detail: {provider: data.provider, ok: ok, message: answer.message}}));
		},

		/**
		 * @param {jQuery} dialog A step dialog (.cb-sa-dialog): its errors gone, its first field focused once shown
		 */
		resetDialog: function(dialog) {
			dialog.find('.cb-sa-dialog-field').removeClass('has-error').find('.cb-sa-field-error').empty();
			dialog.find(':input').removeAttr('aria-invalid');
			dialog.find('.cb-sa-dialog-error').prop('hidden', true).empty();
			dialog.get(0).addEventListener('shown.bs.modal', function() {
				dialog.find('.modal-body :input:visible').first().trigger('focus');
			}, {once: true});
		},

		/**
		 * Sends a step dialog: every named input in it goes to the task the button names (data-task, this
		 * controller); a refused field gets its message beside it, anything else the box at the bottom. Done, the
		 * dialog closes and fires cbx:setup-dialog-done (detail {task, data}); with data-confirm-step the step is
		 * checked again (confirmStep) and shown anew, and the answer's message comes as a toast.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		submitDialog: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const dialog = button.closest('.cb-sa-dialog');
			const data = {cb_form_token: page.data('form-token'), step: page.data('step')};
			dialog.find(':input[name]').each(function() {
				if ((this.type === 'radio' || this.type === 'checkbox') && !this.checked) {
					return;
				}
				data[this.name] = this.value;
			});

			module.resetDialog(dialog);
			module.setBusy(button, true);

			let response;
			try {
				response = await server.request('adminsetupassistant', button.data('task'), data);
				if (response.ok && button.data('confirm-step')) {
					const confirmed = await server.request('adminsetupassistant', 'confirmStep', {step: page.data('step'), cb_form_token: page.data('form-token')});
					response.reload = true;
					response.confirmed = confirmed.ok;
				}
			}
			catch (error) {
				response = {ok: false, errors: [], validationIssues: []};
			}

			module.setBusy(button, false);

			if (!response.ok) {
				const loose = [];
				let first = null;
				(response.validationIssues ?? []).forEach(function(issue) {
					const field = dialog.find('.cb-sa-dialog-field').filter(function() { return this.dataset.property === issue.field; });
					if (field.length) {
						field.addClass('has-error').find('.cb-sa-field-error').text(issue.message);
						field.find(':input').attr('aria-invalid', 'true');
						first = first ?? field.find(':input').first();
					}
					else {
						loose.push(issue.message);
					}
				});
				if (loose.length || !(response.validationIssues ?? []).length) {
					dialog.find('.cb-sa-dialog-error').text(loose.join(' ') || (response.errors ?? []).join(' ') || page.data('text-failed')).prop('hidden', false);
				}
				first?.trigger('focus');
				return;
			}

			bootstrap.Modal.getInstance(dialog.get(0))?.hide();
			dialog.get(0).dispatchEvent(new CustomEvent('cbx:setup-dialog-done', {bubbles: true, detail: {task: button.data('task'), data: response.data}}));

			if (response.reload) {
				pendingToast = response.data.message || '';
				module.go(page, window.location.href);
			}
			else if (response.data.message) {
				module.toast(page, response.data.message);
			}
		},

		storeAddress: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const dialog = button.closest('.cb-sa-address-dialog');
			const data = {cb_form_token: page.data('form-token')};
			dialog.find('.cb-sa-address-field :input').each(function() {
				data[this.name] = this.value;
			});

			// Checking a VAT ID with VIES takes a moment: say so
			button.find('.cb-sa-busy-text').text(data.shopuid ? button.data('cb-sa-busy-text') : (module.texts(page).saving || button.find('.cb-sa-busy-text').text()));
			dialog.find('.cb-sa-address-field').removeClass('has-error').find('.cb-sa-field-error').empty();
			dialog.find('.cb-sa-address-error').prop('hidden', true).empty();
			module.setBusy(button, true);

			let response;
			try {
				response = await server.request('adminsetupassistant', 'storeBusinessAddress', data);
			}
			catch (error) {
				response = {ok: false, errors: [], validationIssues: []};
			}

			module.setBusy(button, false);

			if (!response.ok) {
				const loose = [];
				(response.validationIssues ?? []).forEach(function(issue) {
					const field = dialog.find('.cb-sa-address-field').filter(function() { return this.dataset.property === issue.field; });
					if (field.length) {
						field.addClass('has-error').find('.cb-sa-field-error').text(issue.message);
						field.find(':input').attr('aria-invalid', 'true').trigger('focus');
					}
					else {
						loose.push(issue.message);
					}
				});
				if (loose.length || !(response.validationIssues ?? []).length) {
					dialog.find('.cb-sa-address-error').text(loose.join(' ') || (response.errors ?? []).join(' ') || page.data('text-failed')).prop('hidden', false);
				}
				return;
			}

			bootstrap.Modal.getInstance(dialog.get(0))?.hide();
			pendingToast = response.data.message || '';
			module.go(page, window.location.href);
		},

		/**
		 * "Add the sample" on the end screen (task addSampleProduct): busy while the product is imported, then the
		 * product's edit page; a refusal is said under the button.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		addSampleProduct: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const problem = button.closest('.cb-sa-next-card').find('.cb-sa-next-card-error');
			module.setBusy(button, true);
			problem.prop('hidden', true).text('');

			let response;
			try {
				response = await server.request('adminsetupassistant', 'addSampleProduct', {cb_form_token: page.data('form-token')});
			}
			catch (error) {
				response = {ok: false, errors: []};
			}

			if (!response.ok || !response.data?.editUrl) {
				module.setBusy(button, false);
				problem.text((response.errors ?? []).join(' ') || page.data('text-failed')).prop('hidden', false);
				return;
			}

			window.location.href = response.data.editUrl;
		},

		refreshCompliance: async function(page) {

			const root = page.find('.cb-sa-compliance');
			const result = root.find('.cb-sa-compliance-result');
			const url = new URL(root.data('preview-url'), window.location.href);
			const answers = root.find('.cb-sa-country-from input[name="country_id"], .cb-sa-compliance-answer').serializeArray();

			url.searchParams.set('compliance_preview', '1');
			answers.forEach((answer) => url.searchParams.append(answer.name, answer.value));

			const ticket = (module.complianceTicket || 0) + 1;
			module.complianceTicket = ticket;
			result.attr('aria-busy', 'true').addClass('is-loading');

			try {
				const response = await window.fetch(url.toString(), {credentials: 'same-origin'});
				const html = await response.text();
				if (ticket !== module.complianceTicket) {
					return;
				}
				const doc = new DOMParser().parseFromString(html, 'text/html');
				const newResult = doc.querySelector('.cb-sa-compliance-result');
				const newDelivery = doc.querySelector('.cb-sa-delivery-slot');
				if (newResult) {
					result.html(newResult.innerHTML);
				}
				if (newDelivery) {
					root.find('.cb-sa-delivery-slot').html(newDelivery.innerHTML);
				}
				complianceSwitches.initEach();
			}
			catch (error) {
				module.showError(page, '');
			}
			finally {
				if (ticket === module.complianceTicket) {
					result.removeAttr('aria-busy').removeClass('is-loading');
				}
			}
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
			// Saving a step that is checked with an outside service says so ("Checking with VIES…"): a field with
			// data-cb-sa-busy-text that has a value names what the button says while it waits.
			const checked = page.find('[data-cb-sa-busy-text]').filter(function() {
				return String(page.find('[name="' + this.dataset.cbSaBusyField + '"]').val() ?? '').trim() !== '';
			}).first();
			if (checked.length && button.hasClass('cb-sa-next')) {
				const busy = button.find('.cb-sa-busy');
				busy.contents().filter(function() { return this.nodeType === 3; }).remove();
				busy.append(document.createTextNode(' ' + checked.attr('data-cb-sa-busy-text')));
			}
			module.setBusy(button, true);
			// Back and Set up later wait while the step is saved.
			const nav = page.find('.cb-sa-nav').attr('aria-busy', 'true');
			nav.find('.cb-sa-skip').not(button).prop('disabled', true);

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
				module.releaseNav(page);
				module.showError(page, '');
				return;
			}

			if (!response.ok) {
				module.setBusy(button, false);
				module.releaseNav(page);
				module.showValidation(page, response);
				module.dispatch(page, 'cbx:setup-step-refused', {step: page.data('step'), issues: response.validationIssues ?? []});
				return;
			}

			const answer = response.data ?? {};
			page.data('dirty', false);

			if (answer.step) {
				module.dispatch(page, 'cbx:setup-step-saved', {step: answer.step, state: answer.state});
			}

			const afterSave = page.data('after-save-url');
			page.removeData('after-save-url');

			if (!alwaysGoOn && answer.state === 'todo' && !afterSave) {
				module.setBusy(button, false);
				module.releaseNav(page);
				module.showStillOpen(page, answer);
				return;
			}

			const nextUrl = afterSave || answer.nextUrl;

			if (!nextUrl) {
				window.location.reload();
				return;
			}

			// "Saved" beside the button, a tick in the list, the toast on the next step (not when finishing: the dashboard
			// comes next).
			if (button.hasClass('cb-sa-next') && task !== 'finish') {
				page.find('.cb-sa-saved').prop('hidden', false);
				page.find('.cb-sa-steps-item.is-current .cb-sa-steps-mark').attr('class', 'cb-sa-steps-mark cb-sa-steps-mark--done').html('<span class="fa fa-check"></span>');
				const title = page.find('#cb-sa-step-title').text().trim();
				pendingToast = answer.notice || (module.texts(page).savedToast || '%s').replace('%s', title);
			}

			module.go(page, nextUrl);
		},

		/**
		 * @param {jQuery} page
		 */
		releaseNav: function(page) {
			const nav = page.find('.cb-sa-nav').removeAttr('aria-busy');
			nav.find('.cb-sa-skip').prop('disabled', false);
		},

		/**
		 * Goes to another page of the assistant (or anywhere in the back office): into the admin's content area by
		 * XHR where the page is in one (kenedo.loadSubview: history, the view's scripts), a page load otherwise.
		 *
		 * @param {jQuery} page
		 * @param {string} url
		 */
		go: function(page, url) {

			if (!url) {
				return;
			}

			const isAssistant = url.indexOf('adminsetupassistant') !== -1;

			if (isAssistant && page.closest('.configbox-ajax-target').length) {
				// Another page of the assistant opens at its top (its header), not where the long step before was
				// scrolled to; the same page loaded again (after a dialog) stays where it is.
				const samePage = (url === window.location.href);
				kenedo.loadSubview(url, null, function() {
					if (!samePage) {
						module.scrollToTop();
					}
				});
				return;
			}

			window.location.assign(url);
		},

		/**
		 * Shows the top of the screen - the assistant's header - after another of its pages came in by XHR. Without it the
		 * window stays scrolled as the long step before was, and the new step opens with its header cut off.
		 */
		scrollToTop: function() {
			window.scrollTo({top: 0, behavior: 'auto'});
		},

		/**
		 * Leaves the step for a link - after asking when something on it was changed and not saved.
		 *
		 * @param {jQuery} page
		 * @param {string} url
		 */
		leave: function(page, url) {

			if (!page.data('dirty') || !page.find('.cb-sa-next').length) {
				module.go(page, url);
				return;
			}

			page.data('leave-url', url);
			const element = page.find('.cb-sa-leave-dialog').get(0);
			if (element) {
				bootstrap.Modal.getOrCreateInstance(element).show();
			}
		},

		/**
		 * @param {jQuery} page
		 */
		closeLeaveDialog: function(page) {
			const element = page.find('.cb-sa-leave-dialog').get(0);
			const instance = element ? bootstrap.Modal.getInstance(element) : null;
			if (instance) {
				instance.hide();
			}
		},

		/**
		 * Opens closed sections around a field and puts the focus into it.
		 *
		 * @param {jQuery} page
		 * @param {string} name
		 */
		focusField: function(page, name) {
			const field = page.find('.cb-sa-field').filter(function() { return this.dataset.property === name; }).first();
			const input = field.length ? field.find(':input:not([type="hidden"])').first() : page.find(':input[name="' + name + '"]').first();
			if (!input.length) {
				return;
			}
			disclosure.openAround(input.get(0));
			input.trigger('focus');
			input.get(0).scrollIntoView({block: 'center', behavior: 'smooth'});
		},

		/**
		 * A short message at the bottom of the page that goes by itself.
		 *
		 * @param {jQuery} page
		 * @param {string} text
		 */
		toast: function(page, text) {
			const region = page.find('.cb-sa-toast-region');
			const toast = cbj('<div class="cb-sa-toast" role="status">').append('<span class="fa fa-check" aria-hidden="true"></span> ').append(document.createTextNode(text));
			region.append(toast);
			window.setTimeout(function() {
				toast.addClass('is-leaving');
				window.setTimeout(function() { toast.remove(); }, 400);
			}, 3200);
		},

		/**
		 * @param {jQuery} page
		 * @param {string} name
		 * @param {Object} detail
		 */
		dispatch: function(page, name, detail) {
			const element = page.get(0);
			if (element) {
				element.dispatchEvent(new CustomEvent(name, {bubbles: true, detail: detail}));
			}
		},

		/**
		 * A back-office screen in a panel beside the step: the screen's view, loaded into a dialog docked at the right
		 * edge. It is a Bootstrap modal so that the screen's own forms behave as they do in Kenedo's dialogs: Save and
		 * close and Cancel close the panel (kenedo.closeForm). Closing it asks the server where the step stands now.
		 *
		 * @param {jQuery} page
		 * @param {string} url
		 * @param {string} title
		 */
		openPanel: function(page, url, title) {

			const texts = module.texts(page);
			const modal = kenedo.getReusableModal(
				'cb-sa-panel',
				'<div class="modal cb-modal cb-sa-panel" tabindex="-1" role="dialog" aria-labelledby="cb-sa-panel-title"><div class="modal-dialog modal-dialog-scrollable cb-sa-panel-dialog" role="document"><div class="modal-content"></div></div></div>'
			);
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();

			const header = cbj('<div class="modal-header"></div>').appendTo(content);
			cbj('<h2 class="modal-title fs-5" id="cb-sa-panel-title"></h2>').text(String(title).trim()).appendTo(header);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.close || '').appendTo(header);

			const body = cbj('<div class="modal-body"></div>').appendTo(content);
			cbj('<div class="cb-sa-panel-target"><div class="cb-sa-panel-loading"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span></div></div>').appendTo(body);

			if (!modal.data('cb-sa-watches')) {
				modal.data('cb-sa-watches', true);
				// What was changed there may settle what the step still misses. Native listener (dots in the name).
				nativeModal.addEventListener('hidden.bs.modal', function() {
					modal.find('.modal-content').empty();
					const current = cbj('.view-adminsetupassistant').first();
					if (current.length && current.data('step')) {
						module.refreshState(current);
					}
				});
			}

			(bootstrap.Modal.getInstance(nativeModal) || new bootstrap.Modal(nativeModal, {keyboard: true})).show();

			kenedo.loadSubview(url, '.cb-sa-panel .cb-sa-panel-target', null, true);
		},

		/**
		 * Your AI helper: tries the key with the provider (Settings' own check) without saving it.
		 *
		 * @param {jQuery} page
		 * @param {jQuery} button
		 */
		checkAiKey: async function(page, button) {

			if (button.hasClass('is-busy')) {
				return;
			}

			const provider = page.find('input[name="ai_provider"]:checked').val() || page.find('input[name="ai_provider"]').val() || '';
			const key = String(page.find('input[name="ai_key"]').val() || '');
			const result = page.find('.cb-sa-ai-result').empty().removeClass('is-ok is-refused');
			const field = button.closest('.cb-sa-field');

			field.removeClass('has-error').find('.cb-sa-field-error').text('');
			module.setBusy(button, true);
			page.find('.cb-sa-skip').prop('disabled', true);

			let response = null;
			try {
				response = await server.request('adminconfig', 'checkAiKey', {provider: provider, key: key, cb_form_token: page.data('form-token')});
			}
			catch (error) {
				response = null;
			}

			module.setBusy(button, false);
			page.find('.cb-sa-skip').prop('disabled', false);

			const answer = response?.data ?? {};
			if (response?.ok && answer.ok) {
				result.addClass('is-ok').append('<span class="fa fa-check-circle" aria-hidden="true"></span> ').append(document.createTextNode(answer.message || module.texts(page).keyWorks || ''));
				return;
			}

			field.addClass('has-error').find('.cb-sa-field-error').text(answer.message || (response?.errors ?? []).join(' ') || page.data('text-failed'));
		},

		/**
		 * Languages, currencies and prices: one more currency row, its list made searchable.
		 *
		 * @param {jQuery} page
		 */
		addCurrencyRow: function(page) {

			const template = page.find('.cb-sa-currency-row-template').get(0);
			if (!template) {
				return;
			}

			const row = cbj(template.content.firstElementChild.cloneNode(true));
			page.find('.cb-sa-currency-rows').append(row);
			page.find('.cb-sa-currencies').removeClass('is-empty');
			page.data('dirty', true);

			cbrequire(['configbox/tomselect'], function(tomselect) {
				row.find('select').each(function() {
					tomselect.enhance(this);
				});
				row.find('select').trigger('focus');
			});
		},

		/**
		 * Field-level issues next to their fields, everything else above the buttons.
		 *
		 * @param {jQuery} page
		 * @param {CbResponse} response
		 */
		showValidation: function(page, response) {

			// A required step's way on may say it differently once a save was refused (the licence: "Try again later")
			page.find('.cb-sa-later-link[data-label-refused]').each(function() {
				this.textContent = this.dataset.labelRefused;
			});

			const issues = response.validationIssues ?? [];
			const texts = module.texts(page);
			const loose = [];
			const summary = page.find('.cb-sa-validation');
			const list = summary.find('.cb-sa-validation-list').empty();
			let linked = 0;

			issues.forEach(function(issue) {
				const field = page.find('.cb-sa-field').filter(function() { return this.dataset.property === issue.field; });
				if (field.length) {
					field.addClass('has-error').find('.cb-sa-field-error').first()
						.empty().append('<span class="fa fa-exclamation-triangle" aria-hidden="true"></span> ').append(document.createTextNode(issue.message));
					disclosure.openAround(field.get(0));
					const label = issue.label || field.data('label') || issue.field;
					list.append(cbj('<li>').append(cbj('<a href="#">').attr('data-field', issue.field).text(label)).append(document.createTextNode(' – ' + issue.message)));
					linked++;
				}
				else {
					loose.push(issue.message);
				}
			});

			if (linked) {
				summary.find('.cb-sa-validation-count').text(linked === 1 ? (texts.fixOne || '') : (texts.fixMany || '%d').replace('%d', String(linked)));
				summary.prop('hidden', false).trigger('focus');
			}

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

			const texts = module.texts(page);
			const box = page.find('.cb-sa-open');
			// What is missing may be shown by the step itself and so left out of the box (the legal step's table of
			// texts): then the box says it in one line - "Saved. Still needed before you go on – Not written yet: …" -
			// instead of a bare "Saved" beside a step that does not go on.
			const needed = (answer.items ?? []).filter((item) => item.field || !(item.toThisStep || (item.fixLink ?? '').includes('controller=adminsetupassistant')));
			if (box.find('.cb-sa-open-list > li').length === 0 && needed.length) {
				const why = needed.map((item) => String(item.problem || item.title || '').trim()).filter((text) => text !== '').join(' ');
				page.find('.cb-sa-open-lead-text').text((texts.savedNeeds || '%s').replace('%s', why));
				box.prop('hidden', false);
			}
			else {
				page.find('.cb-sa-open-lead-text').text(texts.savedMissing || page.data('text-saved-open'));
			}
			page.find('.cb-sa-saved').prop('hidden', false);

			// The button goes on now - what is missing can be finished later.
			if (answer.nextUrl) {
				page.data('next-url', answer.nextUrl);
				page.find('.cb-sa-next').data('action', 'goNext').attr('data-action', 'goNext');
			}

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

			const state = answer.state || 'review';
			const badgeType = answer.badgeType || 'open';
			const label = answer.badge || answer.stateLabel || '';

			const header = page.find('.cb-sa-step-state');
			header.attr('class', 'badge cb-sa-step-state cb-sa-badge cb-sa-badge--' + badgeType).attr('data-state', state);
			header.find('.cb-sa-step-state-text').text(label);
			page.find('.cb-sa-step').attr('data-step-state', state);

			const item = page.find('.cb-sa-steps-item[data-step-key="' + page.data('step') + '"]');
			item.attr('data-step-state', state).attr('data-badge', badgeType);
			item.find('.cb-sa-steps-mark').attr('class', 'cb-sa-steps-mark cb-sa-steps-mark--' + badgeType).html(state === 'done' ? '<span class="fa fa-check"></span>' : '');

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

			// A reminder that leads to this very step ("Continue in the setup assistant") says nothing here
			items = items.filter((item) => item.field || !(item.toThisStep || (item.fixLink ?? '').includes('controller=adminsetupassistant')));
			// What the step shows in place of its own (parts groups, accounts, partners_fix, legaltexts) is not listed again
			items = items.filter((item) => !((item.key === 'groups-backfill' && page.find('.cb-sa-accounts').length)
				|| (item.fixTask === 'createPlatformGroups' && page.find('.cb-sa-groups').length)
				|| (item.key === 'partner-order-pricing' && page.find('.cb-sa-partners-fix').length)
				|| (item.key === 'legal-texts' && page.find('.cb-sa-legal-row').length)));

			items.forEach(function(item) {

				const isAccounts = (item.key === 'groups-backfill' && accountsShown);
				// The legal texts are written in the dialog over the step: "Write them" opens the first missing one
				const isLegal = (item.key === 'legal-texts' && page.find('.cb-sa-legal-edit').length > 0);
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
							line.append(cbj('<strong>').text(problemItem.label)).append(' – ');
						}
						sub.append(line.append(document.createTextNode(problemItem.text)));
					});
					entry.append(sub);
				}

				// Beside the step, in the side panel. Not for what the page settles itself.
				const isInline = (page.data('inline-items') || []).indexOf(item.key) !== -1;
				// Writing a legal text fixes it: the text opens in the editor dialog over the step (drawn by the shell)
				if (item.legalText && page.find('.cb-sa-legal-dialog').length) {
					const write = cbj('<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-legal-edit"><span class="fa fa-pencil-alt" aria-hidden="true"></span> </button>');
					entry.append(' ').append(write.attr('data-legal-text', item.legalText).append(document.createTextNode(texts.writeIt || '')));
				}
				else if (item.field) {
					entry.append(' ').append(cbj('<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-field">').attr('data-field', item.field).text(texts.fillIn || ''));
				}
				else if (isLegal) {
					entry.append(' ').append(cbj('<button type="button" class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-link cb-sa-legal-first">').text(item.fixLabel));
				}
				else if (item.fixLink && !isAccounts && !isInline) {
					entry.append(' ').append(cbj('<a class="btn btn-sm btn-outline-primary cb-sa-open-action cb-sa-open-link cb-sa-panel-link">').attr('href', item.fixLink).attr('data-panel-title', item.title).text(item.fixLabel));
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
						module.go(current, window.location.href);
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
				'<div class="modal cb-modal cb-sa-partner-fix-modal" tabindex="-1" role="dialog" aria-labelledby="cb-sa-partner-fix-title"><div class="modal-dialog modal-dialog-centered cb-sa-partner-fix-dialog" role="document"><div class="modal-content"></div></div></div>'
			);
			const nativeModal = modal.get(0);
			const content = modal.find('.modal-content').empty();

			const header = cbj('<div class="modal-header"></div>').appendTo(content);
			const title = (fixable.length === 1) ? texts.fixTitleOne : (fixable.length ? texts.fixTitleMany.replace('%d', String(fixable.length)) : texts.fixTitle);
			cbj('<h2 class="modal-title fs-5" id="cb-sa-partner-fix-title"></h2>').text(title).appendTo(header);
			cbj('<button type="button" class="btn-close" data-bs-dismiss="modal"></button>').attr('aria-label', texts.cancel).appendTo(header);

			const body = cbj('<div class="modal-body"></div>').appendTo(content);

			if (fixable.length) {
				// "Will be changed: Holzbau Mayr, Tischlerei Gruber – order pricing “Their partner prices”."
				const names = fixable.map((entry) => entry.name).join(', ');
				const to = fixable[0].to;
				cbj('<p class="cb-sa-fix-change"></p>')
					.append(cbj('<strong>').text(texts.fixWillChange)).append(' ')
					.append(document.createTextNode(texts.fixChangeAll.replace('%1$s', names).replace('%2$s', to)))
					.appendTo(body);
				cbj('<p class="cb-sa-fix-kept"></p>')
					.append(cbj('<strong>').text(texts.fixNotChanged)).append(' ')
					.append(document.createTextNode(texts.fixKept))
					.appendTo(body);
			}
			else {
				cbj('<p></p>').text(texts.fixNothing).appendTo(body);
			}

			if (left.length) {
				cbj('<p class="fw-semibold mb-1"></p>').text(texts.fixLeft).appendTo(body);
				const list = cbj('<ul class="cb-sa-fix-list cb-sa-fix-list--left"></ul>').appendTo(body);
				left.forEach(function(entry) {
					cbj('<li>').attr('data-partner-id', entry.id).append(cbj('<strong>').text(entry.name)).append(' – ').append(document.createTextNode(entry.reason)).appendTo(list);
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
					module.updatePartnersFix(page, answer.plan ?? []);
				}
				trigger.trigger('focus');
			});

			(bootstrap.Modal.getInstance(nativeModal) || new bootstrap.Modal(nativeModal, {keyboard: true, backdrop: 'static'})).show();
		},

		/**
		 * The box of partners who cannot order from the cart (part partners_fix), after the fix: only the partners the
		 * plan still holds; without any it goes, and without a fixable one its button goes.
		 *
		 * @param {jQuery} page
		 * @param {Object[]} plan id, name, fixable
		 */
		updatePartnersFix: function(page, plan) {
			const box = page.find('.cb-sa-partners-fix');
			if (!box.length) {
				return;
			}
			if (!plan.length) {
				box.remove();
				return;
			}
			const names = box.find('.cb-sa-partners-fix-names').empty();
			plan.forEach(function(entry, index) {
				if (index > 0) {
					names.append(', ');
				}
				names.append(cbj('<button type="button" class="btn btn-link cb-sa-partner-edit">').attr('data-partner-id', entry.id).text(entry.name));
			});
			const title = (plan.length === 1) ? String(box.data('text-one')) : String(box.data('text-many')).replace('%d', String(plan.length));
			box.find('.cb-sa-partners-fix-title').text(title);
			if (!plan.some((entry) => entry.fixable)) {
				box.find('.cb-sa-partner-fix').remove();
			}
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
			// Saving a step that is checked with an outside service says so ("Checking with VIES…"): a field with
			// data-cb-sa-busy-text that has a value names what the button says while it waits.
			const checked = page.find('[data-cb-sa-busy-text]').filter(function() {
				return String(page.find('[name="' + this.dataset.cbSaBusyField + '"]').val() ?? '').trim() !== '';
			}).first();
			if (checked.length && button.hasClass('cb-sa-next')) {
				const busy = button.find('.cb-sa-busy');
				busy.contents().filter(function() { return this.nodeType === 3; }).remove();
				busy.append(document.createTextNode(' ' + checked.attr('data-cb-sa-busy-text')));
			}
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
				module.go(page, window.location.href);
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

			const isInput = (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA');
			const text = isInput ? target.value : target.textContent;

			try {
				await navigator.clipboard.writeText(text);
			}
			catch (error) {
				// No clipboard access (an http page, a browser that refuses): select the line instead.
				if (isInput) {
					target.select();
					return;
				}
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
