/* global define: false */
/**
 * @module configbox/companyRequestForm
 *
 * "A new company" when an account request is approved: the whole company form in a dialog (view
 * companyrequestform), on the back office's Account requests and on the storefront page Approvals. Sending it
 * creates the company and approves the person in one go.
 *
 * configbox/requestRows calls open(); the form comes from the address on the request's row
 * (`data-company-form-url`), so the server decides what is in it. This module
 *  - shows it in a Bootstrap dialog inside the same view, so the page's styles apply;
 *  - shows and hides the fields that depend on others, as on the company's record;
 *  - loads the counties of a state (the country's states are configbox/customerform's);
 *  - sends it in the background: what the server refused stands at its field, and the dialog stays open.
 *
 * Event on the dialog, bubbling: `cb:company-form-ready` (detail: form, row) once the form is usable.
 */
define(['cbj', 'bootstrap', 'kenedo', 'configbox/server', 'configbox/formissues', 'configbox/tomselect', 'configbox/phonefield'], function(cbj, bootstrap, kenedo, server, formissues, tomselect, phonefield) {

	"use strict";

	/** @returns {Object} the form's values as the conditions of its fields read them */
	const readRecord = (form) => {
		const record = JSON.parse(form.dataset.record || '{}');
		new FormData(form).forEach((value, name) => {
			if (typeof value === 'string') {
				record[name.replace(/\[\]$/, '')] = value;
			}
		});
		return record;
	};

	/** @param {HTMLFormElement} form */
	const updateVisibility = (form) => {
		kenedo.setPropertyVisibility(null, readRecord(form), cbj(form));
		// A group whose fields are all hidden has no heading either.
		form.querySelectorAll('.cb-company-request-group').forEach((group) => {
			const fields = Array.from(group.querySelectorAll('.cb-company-request-field'));
			group.hidden = fields.length > 0 && fields.every((field) => field.style.display === 'none');
		});
	};

	/** Shows the county field only while there is something to choose. */
	const showCounties = (form) => {
		const county = form.querySelector('select[name="county_id"]');
		const field = county?.closest('.cb-company-request-field');
		if (field) {
			field.classList.toggle('cb-no-counties', county.querySelectorAll('option:not([value="0"]):not([value=""])').length === 0);
		}
	};

	/** @param {HTMLFormElement} form */
	const loadCounties = async (form) => {

		const state = form.querySelector('select[name="state_id"]');
		const county = form.querySelector('select[name="county_id"]');

		if (!state || !county) {
			return;
		}

		const stateId = parseInt(state.value, 10) || 0;
		county.replaceChildren(new Option(county.options[0]?.textContent || '', '0'));

		if (stateId) {
			try {
				const counties = await server.makeRequest('customerform', 'getCounties', { state_id: stateId });
				// Another state was chosen meanwhile: its own answer fills the list.
				if ((parseInt(state.value, 10) || 0) !== stateId) {
					return;
				}
				(Array.isArray(counties) ? counties : []).forEach((item) => county.add(new Option(item.county_name, String(item.id))));
			}
			catch (error) {
				// Without the list there is no county to choose - the state stands on its own.
			}
		}

		tomselect.refresh(county);
		showCounties(form);
	};

	/** @param {HTMLFormElement} form */
	const init = (form) => {

		if (form.dataset.companyFormReady === '1') {
			return;
		}
		form.dataset.companyFormReady = '1';

		form.querySelectorAll('select').forEach((select) => tomselect.enhance(select));
		phonefield.init(form);

		// jQuery's change: the country's cascade triggers it that way, and a person's own change arrives as well.
		cbj(form).on('change', ':input', (event) => {
			updateVisibility(form);
			if (event.target.name === 'state_id') {
				loadCounties(form);
			}
		});

		form.addEventListener('click', (event) => {
			const why = event.target.closest('.cb-company-request-why');
			if (why) {
				const hint = why.closest('.cb-company-request-field').querySelector('.cb-company-request-hint');
				hint.hidden = !hint.hidden;
				why.setAttribute('aria-expanded', hint.hidden ? 'false' : 'true');
			}
		});

		showCounties(form);
		updateVisibility(form);
	};

	/**
	 * @param {HTMLFormElement} form
	 * @param {boolean} busy
	 */
	const setBusy = (form, busy) => {
		form.toggleAttribute('aria-busy', busy);
		form.querySelectorAll('.cb-company-request-foot button').forEach((button) => { button.disabled = busy; });
		form.querySelector('.cb-company-request-submit .spinner-border')?.classList.toggle('d-none', !busy);
	};

	return {

		/** Each time a view is put in place: the company forms in it. */
		initEach: function() {
			document.querySelectorAll('form.cb-company-request-form').forEach(init);
		},

		/**
		 * Opens the form for a request.
		 *
		 * @param {HTMLElement} row     The request's row, with data-company-form-url
		 * @param {string}      message The message to the person written on the row, sent along
		 * @returns {Promise<Object|null>} the server's answer once the company is created and the person
		 *                                 approved; null when the dialog was closed without that
		 * @throws {Error} when the form could not be shown; its message is the server's, or ''
		 */
		open: async function(row, message) {

			const response = await fetch(row.dataset.companyFormUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			const html = await response.text();
			const content = new DOMParser().parseFromString(html, 'text/html').querySelector('.view-companyrequestform');

			if (!response.ok || !content) {
				throw new Error(server.normaliseResponse(response.status, html).errors[0] || '');
			}

			const modal = document.createElement('div');
			modal.className = 'modal fade cb-modal cb-company-request-modal';
			modal.tabIndex = -1;
			modal.innerHTML = '<div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down"><div class="modal-content"></div></div>';
			modal.querySelector('.modal-content').appendChild(document.importNode(content, true));
			row.closest('.cb-content').appendChild(modal);

			const form = modal.querySelector('form.cb-company-request-form');
			const title = form.querySelector('[data-company-form-title]');
			title.id = 'cb-company-request-title';
			modal.setAttribute('aria-labelledby', title.id);

			if (message) {
				const note = document.createElement('input');
				note.type = 'hidden';
				note.name = 'decision_note';
				note.value = message;
				form.appendChild(note);
			}

			// The view's own init calls: the fields' scripts, and initEach() above.
			cbj(document).trigger('cbViewInjected');
			init(form);
			formissues.watch(form);

			// A click beside the dialog does not throw away what was typed.
			const instance = new bootstrap.Modal(modal, { backdrop: 'static' });

			return new Promise((resolve) => {

				let answer = null;

				modal.addEventListener('shown.bs.modal', () => {
					form.querySelector('input[name="company_name"]')?.focus();
					modal.dispatchEvent(new CustomEvent('cb:company-form-ready', { bubbles: true, detail: { form, row } }));
				});

				modal.addEventListener('hidden.bs.modal', (event) => {
					// Not a dialog a field of the form opened.
					if (event.target !== modal) {
						return;
					}
					instance.dispose();
					modal.remove();
					resolve(answer);
				});

				modal.addEventListener('click', (event) => {
					if (event.target.closest('[data-company-form-close]') && !form.hasAttribute('aria-busy')) {
						instance.hide();
					}
				});

				form.addEventListener('submit', async (event) => {

					event.preventDefault();

					if (form.hasAttribute('aria-busy')) {
						return;
					}

					setBusy(form, true);
					let result = null;

					try {
						result = await server.submitForm(form, { output_mode: 'view_only' });
					}
					catch (error) {
						result = null;
					}

					setBusy(form, false);

					// An answer that is not a decision's (a session that ended answers with a page) is no success.
					if (result?.ok && Array.isArray(result.messages) && result.messages.length > 0) {
						answer = result;
						instance.hide();
						return;
					}

					formissues.show(form, (result && !result.ok) ? (result.data?.issues || {}) : {}, (result && !result.ok && result.errors[0]) || form.dataset.msgFailed || '');
				});

				instance.show();
			});
		},

	};

});
