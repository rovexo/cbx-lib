/* global define */

/**
 * @module configbox/buyertype
 *
 * "I'm buying as: a private person / a company" (ConfigboxBuyerType, the block views/commerce2buyertype) in the Commerce
 * checkout, the quote request and the customer area. Works on a full page load and on a block put in by XHR: the
 * handlers are delegated from the document and bound once.
 *
 * - Choosing an option shows the company fields for "a company" ([data-cb-buyer-company]) and hides them for "a private
 *   person" (hidden fields are not checked and not required), takes the choice's mark away and fires `cbBuyerTypeChanged`
 *   on the block (bubbling; detail {buyerType: 'private' | 'company'}). The checkout and the quote request ask for their
 *   summary again on it: prices with or without VAT, the tax, the consumer texts.
 * - "Change" ([data-cb-buyer-change]) on a returning customer's line opens the options in place (aria-expanded);
 *   "Cancel" ([data-cb-buyer-cancel], the customer area) folds them again and puts back what is saved. In the
 *   customer area (data-context="account") the form takes the place of the read-only view while it is open.
 * - Leaving the VAT ID field fires `cbBuyerTypeChanged` too (detail {buyerType, vatId}); the page says "Checking the VAT
 *   ID with the EU register…" in [data-cb-buyer-vat-notice] while it asks (showVatChecking()) and puts the answer there
 *   (setVatNotice()).
 * - validate(scope): nothing chosen marks the first option (aria-invalid, the message line under the options, the
 *   block's data-text-missing) so configbox/fielderrors lists it in the error summary; answers whether the choice is
 *   made. bindForm(form) does it on the form's submit (the quote request, the customer area).
 *
 * Ready flag: a block gets data-cb-ready="1" once its handlers are bound (the module binds itself when it loads, and
 * again on every initBlocks()). Until then its "Change" and "Cancel" take no clicks (buyertype.css), so a click that
 * comes before a late or asynchronously loaded script is not lost silently - a test waits for the flag.
 *
 * Hooks: [data-cb-buyer-type] (data-context, data-fixed, data-cb-ready), input[name="buyer_type"], [data-cb-buyer-company],
 * [data-cb-buyer-vat], [data-cb-buyer-vat-notice], [data-cb-buyer-known], [data-cb-buyer-change].
 * Event: cbBuyerTypeChanged.
 */
define(['configbox/fielderrors'], function(fieldErrors) {

	"use strict";

	const BLOCK = '[data-cb-buyer-type]';

	const module = {

		/** Whether the document's handlers are bound */
		bound: false,

		/**
		 * Binds the delegated handlers (once) and brings every block in the scope in step with its choice.
		 * An init call of the views that show the block (views/commerce2exit, views/commerce2customer).
		 *
		 * @param {Element|Document|jQuery} [scope] An init call gets the view as a jQuery object (main.js)
		 */
		initBlocks: function(scope) {
			module.bind();
			const root = scope?.jquery ? scope.get(0) : scope;
			(root ?? document).querySelectorAll(BLOCK).forEach((block) => module.sync(block));
		},

		bind: function() {

			if (module.bound) {
				return;
			}
			module.bound = true;

			document.addEventListener('change', function(event) {
				const target = event.target;
				const block = target.closest?.(BLOCK);
				if (!block) {
					return;
				}
				if (target.matches('input[name="buyer_type"]')) {
					module.sync(block);
					module.clearMark(block);
					block.dispatchEvent(new CustomEvent('cbBuyerTypeChanged', { bubbles: true, detail: { buyerType: module.getChosen(block) } }));
				}
				else if (target.matches('[data-cb-buyer-vat]')) {
					block.dispatchEvent(new CustomEvent('cbBuyerTypeChanged', { bubbles: true, detail: { buyerType: module.getChosen(block), vatId: target.value.trim() } }));
				}
			});

			document.addEventListener('click', function(event) {
				// "Cancel" in the customer area: the options fold again, the form back to what is saved
				const cancel = event.target.closest?.('[data-cb-buyer-cancel]');
				if (cancel) {
					const block = cancel.closest(BLOCK);
					const edit = document.getElementById(cancel.getAttribute('aria-controls'));
					const change = block?.querySelector('[data-cb-buyer-change]');
					if (!block || !edit || !change) {
						return;
					}
					block.closest('form')?.reset();
					module.clearMark(block);
					module.sync(block);
					edit.hidden = true;
					change.setAttribute('aria-expanded', 'false');
					// The customer area: the read-only view comes back in place of the form
					const known = block.querySelector('[data-cb-buyer-known]');
					if (known) {
						known.hidden = false;
					}
					change.focus();
					return;
				}

				const button = event.target.closest?.('[data-cb-buyer-change]');
				if (!button) {
					return;
				}
				const edit = document.getElementById(button.getAttribute('aria-controls'));
				if (!edit) {
					return;
				}
				const open = edit.hidden;
				edit.hidden = !open;
				button.setAttribute('aria-expanded', open ? 'true' : 'false');
				// In the customer area the form takes the read-only view's place; "Cancel" brings it back
				const block = button.closest(BLOCK);
				if (open && block?.dataset.context === 'account') {
					const known = block.querySelector('[data-cb-buyer-known]');
					if (known) {
						known.hidden = true;
					}
				}
				if (open) {
					edit.querySelector('input[name="buyer_type"]:checked, input[name="buyer_type"]')?.focus();
				}
			});
		},

		/**
		 * @param {Element} block
		 * @returns {string} private | company | '' (nothing chosen)
		 */
		getChosen: function(block) {
			const checked = block.querySelector('input[name="buyer_type"]:checked');
			if (checked) {
				return checked.value;
			}
			const fixed = block.querySelector('input[type="hidden"][name="buyer_type"]');
			return fixed ? fixed.value : '';
		},

		/**
		 * Shows the company fields for "a company" only.
		 *
		 * @param {Element} block
		 */
		sync: function(block) {
			const company = block.querySelector('[data-cb-buyer-company]');
			if (company) {
				company.hidden = module.getChosen(block) !== 'company';
			}
			block.dataset.chosen = module.getChosen(block);
			// The handlers are bound (bind() runs before every sync): "Change" and "Cancel" work from now on
			block.dataset.cbReady = '1';
		},

		/**
		 * @param {Element} block
		 */
		clearMark: function(block) {
			const first = block.querySelector('input[type="radio"][name="buyer_type"]');
			if (first) {
				fieldErrors.setMark(first, '');
				fieldErrors.dropFromSummary(first);
			}
			block.querySelector('.cb-buyer-type-choice')?.classList.remove('is-invalid');
		},

		/**
		 * Checks the choice of every block in the scope. A block whose options are folded behind "Change" has a choice.
		 *
		 * @param {Element} scope
		 * @returns {boolean} true when every block has its choice
		 */
		validate: function(scope) {
			let complete = true;
			scope.querySelectorAll(BLOCK).forEach(function(block) {
				const first = block.querySelector('input[type="radio"][name="buyer_type"]');
				if (!first) {
					return;
				}
				const missing = module.getChosen(block) === '';
				fieldErrors.setMark(first, missing ? (block.dataset.textMissing ?? '') : '');
				block.querySelector('.cb-buyer-type-choice')?.classList.toggle('is-invalid', missing);
				if (missing) {
					// The options are open, so the link in the error summary can reach them
					const edit = first.closest('.cb-buyer-type-edit');
					if (edit?.hidden) {
						edit.hidden = false;
					}
					complete = false;
				}
				// "A company" needs its name
				const name = block.querySelector('input[name="buyer_company_name"]');
				if (name) {
					const message = (module.getChosen(block) === 'company') ? fieldErrors.getProblem(name) : '';
					fieldErrors.setMark(name, message);
					complete = complete && message === '';
				}
			});
			return complete;
		},

		/**
		 * The block's choice as the server reads it (ConfigboxBuyerType::getPosted()).
		 *
		 * @param {Element} scope
		 * @returns {Object<string, string>} buyer_type, buyer_company_name, buyer_vat_id - empty without a block
		 */
		getParams: function(scope) {
			const block = scope.querySelector(BLOCK);
			if (!block) {
				return {};
			}
			return {
				buyer_type: module.getChosen(block),
				buyer_company_name: block.querySelector('input[name="buyer_company_name"]')?.value ?? '',
				buyer_vat_id: block.querySelector('input[name="buyer_vat_id"]')?.value ?? '',
			};
		},

		/**
		 * "Checking the VAT ID with the EU register…" in the notice's place, while the page asks.
		 *
		 * @param {Element} scope
		 */
		showVatChecking: function(scope) {
			const place = scope.querySelector('[data-cb-buyer-vat-notice]');
			const vat = scope.querySelector('[data-cb-buyer-vat]');
			if (!place || !vat || vat.value.trim() === '' || place.closest('[hidden]')) {
				return;
			}
			const line = document.createElement('p');
			line.className = 'cb-hint cb-buyer-type-vat-checking';
			line.setAttribute('role', 'status');
			line.textContent = place.dataset.textChecking ?? '';
			place.replaceChildren(line);
		},

		/**
		 * Puts the VAT ID's notice the server rendered (part commerce2buyertype/vatnotice) in place.
		 *
		 * @param {Element} scope
		 * @param {string} html
		 */
		setVatNotice: function(scope, html) {
			const place = scope.querySelector('[data-cb-buyer-vat-notice]');
			if (place && typeof html === 'string') {
				place.innerHTML = html;
			}
		},

		/**
		 * Checks the choice when the form is sent: nothing chosen keeps the form here, lists the problem in the form's
		 * error summary where it has one, else puts the focus on the first option.
		 *
		 * @param {HTMLFormElement} form
		 */
		bindForm: function(form) {
			if (!form || form.dataset.buyerTypeBound) {
				return;
			}
			form.dataset.buyerTypeBound = '1';
			form.addEventListener('submit', function(event) {
				// Only this form's own sending: a form inside it (the in-place sign-in) sends its own submit up through it
				if (event.target !== form || module.validate(form)) {
					return;
				}
				event.preventDefault();
				event.stopImmediatePropagation();
				const summary = form.querySelector('[data-cb-error-summary]');
				if (!summary || !fieldErrors.showSummary(summary, form)) {
					fieldErrors.focusFirstInvalid(form);
				}
			}, true);
		},

	};

	// Ready by itself as soon as the module is loaded, whether or not a view's init call comes (a host that loads the
	// scripts late or asynchronously, a block put in by XHR later calls initBlocks() on it again)
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => module.initBlocks(document), { once: true });
	}
	else {
		module.initBlocks(document);
	}

	return module;

});
