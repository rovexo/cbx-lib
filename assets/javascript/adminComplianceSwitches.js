/* global define: false */
/**
 * @module configbox/adminComplianceSwitches
 *
 * The switches of Settings › Legal and tax (property template complianceswitch) and of the setup assistant's step
 * "Your country and the law" (part country_row) - rows .cb-compliance-row. Texts: data-compliance-texts. Each switch
 * is a checkbox without a name; the hidden input .cb-compliance-value next to it is what the form posts (0 or 1).
 *
 * The dialogs (a copy of the <template class="cb-compliance-dialog-template"> of compliancesummary):
 *   - turning a parent off while a dependent is on: one dialog naming the dependents, "Turn both off"
 *   - turning a dependent on while its parent is off: offers to turn the parent on too
 *   - turning off what the rules call required for the store's country: a warning and a tick ("I have checked with
 *     my adviser") before "Turn off anyway"; the feature goes into the hidden compliance_acknowledged, so the save
 *     records it (ConfigboxComplianceRules::recordChanges())
 * A dependent whose parent is off is greyed (aria-disabled), with the reason under it; a click offers the parent. The server refuses that state anyway
 * (ConfigboxModelConfig::validateData()).
 *
 * The Save buttons get .cb-task-busy and aria-busy while the settings are stored (the form is drawn again after).
 *
 * Event (bubbling, on the row): cbComplianceSwitchChanged, detail {feature, setting, on}.
 *
 * Works on a full page load and after the form is drawn again (initEach runs each time; bound once per element).
 */
define(['cbj', 'bootstrap', 'configbox/dialogHost'], function(cbj, bootstrap, dialogHost) {

	"use strict";

	const module = {

		initEach: function() {

			const summary = document.querySelector('[data-compliance-texts]');

			if (!summary) {
				return;
			}

			let texts = {};
			try {
				texts = JSON.parse(summary.dataset.complianceTexts || '{}');
			}
			catch (e) {
				texts = {};
			}
			module.texts = texts;

			for (const row of document.querySelectorAll('.cb-compliance-row[data-compliance-setting]')) {
				const box = row.querySelector('.cb-compliance-switch');
				if (!box || box.dataset.cbBound) {
					continue;
				}
				box.dataset.cbBound = '1';
				box.addEventListener('change', (event) => module.onSwitch(event, row));
			}

			module.refreshBlocked();
			module.initBusySave();
		},

		/**
		 * @param {string} setting
		 * @returns {HTMLElement|null} the row of that setting
		 */
		getRow: function(setting) {
			return document.querySelector('.cb-compliance-row[data-compliance-setting="' + setting + '"]');
		},

		/**
		 * @param {HTMLElement} row
		 * @returns {boolean}
		 */
		isOn: function(row) {
			const input = row ? row.querySelector('.cb-compliance-value') : null;
			return !!input && input.value === '1';
		},

		/**
		 * Sets a row's value, tells Kenedo's form (appliesWhen of the groups below) and the row's listeners.
		 *
		 * @param {HTMLElement} row
		 * @param {boolean} on
		 */
		setOn: function(row, on) {

			const input = row.querySelector('.cb-compliance-value');
			const box = row.querySelector('.cb-compliance-switch');
			const value = on ? '1' : '0';

			box.checked = on;
			box.value = value;

			if (input.value === value) {
				return;
			}

			input.value = value;
			// The form's change handling reads the value of the input that changed - the hidden one carries the setting
			cbj(input).trigger('change');

			row.dispatchEvent(new CustomEvent('cbComplianceSwitchChanged', {
				bubbles: true,
				detail: {feature: row.dataset.complianceFeature, setting: row.dataset.complianceSetting, on: on},
			}));

			module.refreshBlocked();
		},

		/**
		 * Dependents of a parent that is off: disabled, with the reason shown.
		 */
		refreshBlocked: function() {
			for (const row of document.querySelectorAll('.cb-compliance-row[data-compliance-parent-setting]')) {
				const parentSetting = row.dataset.complianceParentSetting;
				if (!parentSetting) {
					continue;
				}
				const parent = module.getRow(parentSetting);
				const blocked = parent ? !module.isOn(parent) : false;
				const box = row.querySelector('.cb-compliance-switch');
				const reason = row.querySelector('.cb-compliance-row-reason');
				row.classList.toggle('is-blocked', blocked);
				if (box) {
					// Not disabled: greyed with the reason, and a click offers to switch the parent on as well
					box.setAttribute('aria-disabled', blocked ? 'true' : 'false');
					const describedBy = [row.querySelector('.cb-compliance-row-text').id];
					if (blocked && reason) {
						describedBy.push(reason.id);
					}
					box.setAttribute('aria-describedby', describedBy.join(' '));
				}
				if (reason) {
					reason.hidden = !blocked;
				}
			}
		},

		/**
		 * @param {Event} event
		 * @param {HTMLElement} row
		 */
		onSwitch: async function(event, row) {

			const box = event.currentTarget;
			const wantsOn = box.checked;

			// Undo the click until decided; setOn() puts the outcome in place
			box.checked = !wantsOn;
			box.value = wantsOn ? '0' : '1';

			if (wantsOn) {
				const parentSetting = row.dataset.complianceParentSetting;
				const parent = parentSetting ? module.getRow(parentSetting) : null;
				if (parent && !module.isOn(parent)) {
					const yes = await module.ask({
						title: module.format(module.texts.childOnTitle, [row.dataset.complianceTitle, parent.dataset.complianceTitle]),
						text: module.format(module.texts.childOnText, [row.dataset.complianceTitle, parent.dataset.complianceTitle]),
						cancel: module.texts.cancel,
						confirm: module.texts.turnBothOn,
					});
					if (yes) {
						module.setOn(parent, true);
						module.setOn(row, true);
					}
					return;
				}
				module.setOn(row, true);
				return;
			}

			// Turning off: what goes with it, and whether the rules call it required for this store
			let dependents = {};
			try {
				dependents = JSON.parse(row.dataset.complianceDependents || '{}');
			}
			catch (e) {
				dependents = {};
			}
			const goingWith = Object.keys(dependents).map((key) => module.getRow(dependents[key].setting)).filter((dependent) => dependent && module.isOn(dependent));
			const required = row.dataset.complianceRequired === '1';
			const detail = row.dataset.complianceOffDetail || '';

			if (!required && goingWith.length === 0 && detail === '') {
				module.setOn(row, false);
				return;
			}

			const names = goingWith.map((dependent) => '“' + dependent.dataset.complianceTitle + '”');
			const yes = await module.ask({
				title: module.format(required ? module.texts.requiredTitle : module.texts.parentOffTitle, [row.dataset.complianceTitle]),
				warning: required ? (row.dataset.complianceRequiredText || '') : '',
				text: names.length ? module.format(module.texts.parentOffWith, [module.joinNames(names)]) : '',
				detail: detail,
				tick: required,
				cancel: module.texts.keepOn,
				confirm: required ? module.texts.turnOffAnyway : (names.length ? module.texts.turnBothOff : module.texts.turnOff),
				danger: required,
			});

			if (!yes) {
				return;
			}

			for (const dependent of goingWith) {
				module.setOn(dependent, false);
			}
			module.setOn(row, false);

			if (required) {
				const field = document.querySelector('.cb-compliance-acknowledged');
				if (field) {
					const list = field.value ? field.value.split(',') : [];
					list.push(row.dataset.complianceFeature);
					field.value = list.join(',');
				}
			}
		},

		/**
		 * @param {string[]} names
		 * @returns {string} "A", "A and B", "A, B and C"
		 */
		joinNames: function(names) {
			if (names.length < 2) {
				return names.join('');
			}
			return names.slice(0, -1).join(', ') + ' ' + (module.texts.and || 'and') + ' ' + names[names.length - 1];
		},

		/**
		 * printf-like: %s, %1$s, %2$s
		 *
		 * @param {string} text
		 * @param {string[]} values
		 * @returns {string}
		 */
		format: function(text, values) {
			let next = 0;
			return String(text || '').replace(/%(?:(\d+)\$)?s/g, (match, position) => {
				const index = position ? parseInt(position, 10) - 1 : next++;
				return (values[index] !== undefined) ? values[index] : '';
			});
		},

		/**
		 * Shows the dialog.
		 *
		 * @param {{title: string, text: string, warning: (string|undefined), detail: (string|undefined), tick: (boolean|undefined), cancel: string, confirm: string, danger: (boolean|undefined)}} spec
		 * @returns {Promise<boolean>} true when confirmed
		 */
		ask: function(spec) {

			const template = document.querySelector('.cb-compliance-dialog-template');

			if (!template) {
				return Promise.resolve(window.confirm(spec.title));
			}

			const host = template.content.firstElementChild.cloneNode(true);
			const modalElement = host.querySelector('.modal');
			const opener = document.activeElement;
			const confirmButton = host.querySelector('.cb-dialog-confirm');
			const tick = host.querySelector('.cb-compliance-dialog-tick');
			const tickBox = tick.querySelector('input');

			host.querySelector('.cb-compliance-dialog-title').textContent = spec.title;
			const setText = (selector, text) => {
				const element = host.querySelector(selector);
				element.textContent = text || '';
				element.hidden = !text;
			};
			setText('.cb-compliance-dialog-warning', spec.warning);
			setText('.cb-compliance-dialog-text', spec.text);
			setText('.cb-compliance-dialog-detail', spec.detail);
			host.querySelector('.cb-compliance-dialog-disclaimer').hidden = !spec.tick;
			host.querySelector('.cb-dialog-cancel').textContent = spec.cancel;
			confirmButton.textContent = spec.confirm;

			if (spec.danger) {
				confirmButton.classList.remove('btn-primary');
				confirmButton.classList.add('btn-outline-danger');
				host.querySelector('.cb-dialog-cancel').classList.remove('btn-outline-secondary');
				host.querySelector('.cb-dialog-cancel').classList.add('btn-primary');
			}

			tick.hidden = !spec.tick;
			confirmButton.disabled = !!spec.tick;
			tickBox.addEventListener('change', () => {
				confirmButton.disabled = !tickBox.checked;
			});

			dialogHost.add(host);

			return new Promise((resolve) => {

				let confirmed = false;
				const modal = new bootstrap.Modal(modalElement);

				confirmButton.addEventListener('click', () => {
					confirmed = true;
					modal.hide();
				});

				modalElement.addEventListener('shown.bs.modal', () => {
					host.querySelector('.cb-dialog-cancel').focus();
				});

				modalElement.addEventListener('hidden.bs.modal', () => {
					modal.dispose();
					host.remove();
					if (opener && document.contains(opener)) {
						opener.focus();
					}
					resolve(confirmed);
				});

				modal.show();
			});
		},

		/**
		 * The Save buttons show that the settings are being stored. The form is drawn again after the save, with
		 * buttons of its own; a refused save re-enables the button (kenedo.js) - then the state goes too.
		 */
		initBusySave: function() {

			for (const button of document.querySelectorAll('.view-adminconfig .trigger-kenedo-form-task')) {

				if (button.dataset.cbBusyBound || !['apply', 'store'].includes(button.dataset.task)) {
					continue;
				}
				button.dataset.cbBusyBound = '1';

				button.addEventListener('click', () => {
					if (button.classList.contains('disabled')) {
						return;
					}
					button.classList.add('cb-task-busy');
					button.setAttribute('aria-busy', 'true');
					const observer = new MutationObserver(() => {
						if (!button.classList.contains('disabled')) {
							button.classList.remove('cb-task-busy');
							button.removeAttribute('aria-busy');
							observer.disconnect();
						}
					});
					// Kenedo adds .disabled right after this click handler
					window.setTimeout(() => observer.observe(button, {attributes: true, attributeFilter: ['class']}), 0);
				});
			}
		},

	};

	return module;

});
