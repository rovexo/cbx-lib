/**
 * @module configbox/accountRequests
 *
 * The cards of the Account requests screen (views/companies/tmpl/default.php, companyrequest.php,
 * agentrequest.php): each card is a form with several buttons - approve for a company the store
 * has, create the company and approve, decline - and what has to be filled in depends on the button.
 *
 *  - "Create company and approve" needs the company name, "Approve" needs the company chosen,
 *    "Decline" needs nothing. The pressed button sets which field is required, then
 *    configbox/formissues checks the card: every problem is marked next to its field and nothing is
 *    sent while one is open. A marked field is checked again as it is corrected.
 *  - What the server refuses comes back on the re-rendered screen, marked on the card's field
 *    (ConfigboxControllerCompanies stores it by card, the templates print it).
 *  - A card that is sent shows a spinner on the pressed button and takes no second click.
 *  - "Choose it" next to a similar company picks it in the dropdown.
 *
 * Every word comes from the page (the card's data-msg-* attributes).
 */
define(['configbox/formissues'], function(formissues) {

	"use strict";

	/** decision => the field it needs */
	const needs = {
		approve_new: 'company_name',
		approve_existing: 'existing_partner_id',
	};

	/**
	 * Makes the field the decision needs the required one, and every other one optional.
	 *
	 * @param {HTMLFormElement} form
	 * @param {string} decision the pressed button's value
	 */
	const requireFor = (form, decision) => {
		Object.entries(needs).forEach(([forDecision, name]) => {
			const control = Array.from(form.elements).find((element) => element.name === name);
			if (control) {
				control.required = (forDecision === decision);
			}
		});
	};

	/** @param {HTMLFormElement} form */
	const init = (form) => {

		if (form.dataset.accountRequestReady === '1') {
			return;
		}
		form.dataset.accountRequestReady = '1';

		// A click on a submit button comes before the form's submit - pointer, keyboard and the Enter
		// key in a field alike - so the requirement is set before formissues looks at the card.
		form.addEventListener('click', (event) => {
			const button = event.target.closest('button[type="submit"]');
			if (button && form.contains(button)) {
				requireFor(form, button.value);
			}
		});

		// Second, so its own capture-phase check runs before the handler below and stops a refused send.
		formissues.watch(form);

		// A card the server sent back refused: the page opens at its marked field.
		const refused = form.querySelector('[aria-invalid="true"]');
		if (refused) {
			// Its parent, as a searchable dropdown's <select> is hidden (and may not be enhanced yet).
			refused.parentElement.scrollIntoView({ block: 'center' });
		}

		form.addEventListener('submit', (event) => {
			// A disabled button does not send its value, so it travels in a hidden field.
			const pressed = event.submitter;
			if (pressed) {
				const hidden = document.createElement('input');
				hidden.type = 'hidden';
				hidden.name = pressed.name;
				hidden.value = pressed.value;
				form.appendChild(hidden);
				pressed.querySelector('.spinner-border')?.classList.remove('d-none');
			}
			form.querySelectorAll('button').forEach((button) => { button.disabled = true; });
		});

		form.querySelectorAll('.cb-approval-use-similar').forEach((button) => {
			button.addEventListener('click', () => {
				const select = form.querySelector('select.cb-approval-existing-partner');
				if (!select) {
					return;
				}
				// The searchable dropdown shows its own copy of the choice.
				if (select.tomselect) {
					select.tomselect.setValue(button.dataset.partnerId);
				}
				else {
					select.value = button.dataset.partnerId;
				}
				select.dispatchEvent(new Event('change', { bubbles: true }));
				form.querySelector('.cb-approve-button')?.focus();
			});
		});
	};

	return {

		/** Each time the screen is on the page: every card. */
		initEach: function() {
			document.querySelectorAll('form.cb-approval-card').forEach(init);
		},

	};

});
