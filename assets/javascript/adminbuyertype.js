/* global define */

/**
 * @module configbox/adminbuyertype
 *
 * "Bought as" on a back-office order (views/adminbuyertype): "Correct" opens the correction in place (aria-expanded,
 * the chevron turns), "Cancel" folds it again. "Save the correction" needs a reason; it is busy ("Saving...") while
 * adminbuyertype/correct runs, and the answer's panel replaces the old one. The fresh panel fires
 * `cbBuyerTypeCorrected` (bubbling, detail {buyerType}). Delegated from the document, so a panel put in by XHR works.
 */
define(['configbox/server'], function(server) {

	"use strict";

	const PANEL = '.cb-buyer-type-panel';

	const module = {

		bound: false,

		/**
		 * The init call of the order view (ConfigboxViewSalesOrder::getJsInitCallsOnce()).
		 */
		initOnce: function() {

			if (module.bound) {
				return;
			}
			module.bound = true;

			document.addEventListener('click', function(event) {

				const toggle = event.target.closest('[data-cb-buyer-correct-toggle]');
				if (toggle) {
					module.setOpen(toggle.closest(PANEL), toggle.getAttribute('aria-expanded') !== 'true');
					return;
				}

				const cancel = event.target.closest('[data-cb-buyer-correct-cancel]');
				if (cancel) {
					const panel = cancel.closest(PANEL);
					module.setOpen(panel, false);
					panel.querySelector('[data-cb-buyer-correct-toggle]')?.focus();
					return;
				}

				const save = event.target.closest('[data-cb-buyer-correct-save]');
				if (save) {
					module.save(save);
				}
			});
		},

		/**
		 * @param {Element} panel
		 * @param {boolean} open
		 */
		setOpen: function(panel, open) {
			const toggle = panel?.querySelector('[data-cb-buyer-correct-toggle]');
			const form = panel?.querySelector('[data-cb-buyer-correct-form]');
			if (!toggle || !form) {
				return;
			}
			form.hidden = !open;
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open) {
				form.querySelector('input[type="radio"]:checked, input[type="radio"]')?.focus();
			}
		},

		/**
		 * @param {HTMLButtonElement} button "Save the correction"
		 * @returns {Promise<void>}
		 */
		save: async function(button) {

			if (button.classList.contains('cb-busy')) {
				return;
			}

			const panel = button.closest(PANEL);
			const form = button.closest('[data-cb-buyer-correct-form]');
			const reason = form.querySelector('.cb-buyer-type-correct-reason');
			const reasonError = form.querySelector('.cb-buyer-type-correct-reason-error');
			const result = panel.querySelector('.cb-buyer-type-correct-result');

			const missing = reason.value.trim() === '';
			reason.classList.toggle('is-invalid', missing);
			reason.setAttribute('aria-invalid', missing ? 'true' : 'false');
			reasonError.textContent = missing ? (reason.dataset.messageMissing ?? '') : '';
			if (missing) {
				reason.focus();
				return;
			}

			const params = Object.assign({}, JSON.parse(form.dataset.params ?? '{}'), {
				buyer_type: form.querySelector('input[type="radio"]:checked')?.value ?? '',
				reason: reason.value.trim(),
			});

			module.setBusy(button, true);
			result.classList.remove('text-success-emphasis', 'text-danger-emphasis');
			result.textContent = '';

			try {
				const response = await server.request('adminbuyertype', 'correct', params);
				const answer = response.data ?? {};
				if (response.ok && typeof answer.html === 'string' && answer.html !== '') {
					const holder = document.createElement('div');
					holder.innerHTML = answer.html.trim();
					const fresh = holder.firstElementChild;
					panel.replaceWith(fresh);
					const freshResult = fresh.querySelector('.cb-buyer-type-correct-result');
					freshResult.classList.add('text-success-emphasis');
					freshResult.textContent = answer.message ?? '';
					fresh.dispatchEvent(new CustomEvent('cbBuyerTypeCorrected', { bubbles: true, detail: { buyerType: answer.buyerType ?? '' } }));
					return;
				}
				result.classList.add('text-danger-emphasis');
				result.textContent = answer.message ?? (response.errors?.[0] ?? '');
			}
			catch (error) {
				result.classList.add('text-danger-emphasis');
				result.textContent = error.message;
			}

			module.setBusy(button, false);
		},

		/**
		 * The button's two server-rendered labels: "Save the correction" while idle, the spinner with "Saving..." only
		 * while the request runs.
		 *
		 * @param {HTMLButtonElement} button
		 * @param {boolean} busy
		 */
		setBusy: function(button, busy) {
			button.classList.toggle('cb-busy', busy);
			button.disabled = busy;
			button.toggleAttribute('aria-busy', busy);
			const idle = button.querySelector('.cb-idle');
			const busyLabel = button.querySelector('.cb-busy-label');
			if (idle) {
				idle.hidden = busy;
			}
			if (busyLabel) {
				busyLabel.hidden = !busy;
			}
		},
	};

	return module;

});
