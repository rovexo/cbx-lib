/**
 * @module configbox/adminOrders
 *
 * The order screen's three mutations: set the status, release a generated invoice, upload one.
 *
 * All three used to be plain form posts that mutated and then redirected back to the order, with the
 * outcome delivered as a system message on whatever page you landed on — so a rejected status change
 * looked exactly like an accepted one. They are two steps now: call the endpoint, read what it says,
 * and only then decide what to show. Every call goes through configbox/server, the one place that
 * knows what a ConfigBox endpoint can answer.
 */
define(['cbj', 'configbox/server', 'configbox/tomselect'], function(cbj, server, tomselect) {

	"use strict";

	/**
	 * @exports configbox/adminOrders
	 */
	const module = {

		/**
		 * The list's status filter: up to fourteen statuses, so it can be searched.
		 */
		initOrdersListEach: function() {
			document.querySelectorAll('.view-adminorders select[name="filter_status"]').forEach((select) => {
				// In the order of the page: by itself the picker lists numeric values ascending, "All" last.
				tomselect.enhance(select, { sortField: '$order' });
			});
		},

		/**
		 * Binds the order screen's mutations. Delegated on document, so a screen injected by an XHR
		 * view load is live immediately and there is nothing to re-attach.
		 */
		initOrderOnce: function() {

			cbj(document).on('submit', '.cb-order-status-form', module.onSubmitStatus);
			cbj(document).on('submit', '.cb-order-invoice-form', module.onSubmitInvoice);
			cbj(document).on('click', '.cb-order-release-invoice', module.onReleaseInvoice);

			// The materials tab's plain-POST forms (a corrected line, an added part, a hand-over to
			// the ERP): the page reloads with the outcome, but a hand-over can take seconds - the
			// button says so and refuses a second click meanwhile.
			cbj(document).on('submit', '.cb-bom-push-form, .cb-bom-inline-form, .cb-bom-add-line', module.onSubmitMaterialsForm);

		},

		/**
		 * The Commerce order screen's plain-POST forms that take a moment (issue the invoice - PDF and e-invoice are
		 * made then -, mark refunded, upload a credit note): any form with data-cb-busy-form. The button says it is
		 * working (data-busy-label) and refuses a second click until the page comes back. A form with data-cb-confirm
		 * (Remove refund) asks its question first.
		 */
		initSalesOrderOnce: function() {
			// A form that undoes something asks first (data-cb-confirm holds the question)
			cbj(document).on('submit', 'form[data-cb-confirm]', function(event) {
				if (!window.confirm(this.dataset.cbConfirm)) {
					event.preventDefault();
					event.stopImmediatePropagation();
				}
			});
			cbj(document).on('submit', 'form[data-cb-busy-form]', module.onSubmitMaterialsForm);

			// The withdrawal card's "Mark as refunded" opens the refund card's form (part refund_form) and goes there
			cbj(document).on('click', '[data-cb-open-refund]', function(event) {
				const toggle = document.querySelector('.cb-order-refund-toggle');
				if (!toggle) {
					return;
				}
				event.preventDefault();
				if (toggle.getAttribute('aria-expanded') !== 'true') {
					toggle.click();
				}
				toggle.scrollIntoView({block: 'start', behavior: 'smooth'});
				toggle.focus({preventScroll: true});
			});

			// Mark as refunded: ticking a line takes all its pieces, a quantity ticks its line; the amounts follow
			cbj(document).on('change', '.cb-order-refund-form .cb-order-refund-tick', function() {
				const row = this.closest('.cb-order-refund-line');
				const quantity = row.querySelector('.cb-order-refund-quantity');
				quantity.value = this.checked ? (Number(quantity.value) || Number(quantity.max)) : 0;
				module.updateRefundAmounts(this.closest('form'));
			});
			cbj(document).on('input change', '.cb-order-refund-form .cb-order-refund-quantity', function() {
				this.closest('.cb-order-refund-line').querySelector('.cb-order-refund-tick').checked = Number(this.value) > 0;
				module.updateRefundAmounts(this.closest('form'));
			});
			cbj(document).on('change', '.cb-order-refund-form .cb-order-refund-tick-all', function() {
				this.closest('form').querySelectorAll('.cb-order-refund-line').forEach((row) => {
					const quantity = row.querySelector('.cb-order-refund-quantity');
					row.querySelector('.cb-order-refund-tick').checked = this.checked;
					quantity.value = this.checked ? quantity.max : 0;
				});
				module.updateRefundAmounts(this.closest('form'));
			});

			// The credit note: chosen or dropped, it is sent at once with its progress, then the order comes back
			cbj(document).on('change', 'form[data-cb-credit-note-upload] .cb-order-credit-note-file', function() {
				if (this.files?.length) {
					module.uploadCreditNote(this.closest('form'), this.files[0]);
				}
			});
			cbj(document).on('dragover', '[data-cb-dropzone]', function(event) {
				event.preventDefault();
				this.classList.add('is-dragover');
			});
			cbj(document).on('dragleave', '[data-cb-dropzone]', function() {
				this.classList.remove('is-dragover');
			});
			cbj(document).on('drop', '[data-cb-dropzone]', function(event) {
				event.preventDefault();
				this.classList.remove('is-dragover');
				const file = event.originalEvent.dataTransfer?.files?.[0];
				if (file) {
					module.uploadCreditNote(this.closest('form'), file);
				}
			});

			// The head's Invoice menu (a <details>) closes when a click lands elsewhere
			document.addEventListener('click', (event) => {
				document.querySelectorAll('details.cb-invoice-menu[open]').forEach((menu) => {
					if (!menu.contains(event.target)) {
						menu.open = false;
					}
				});
			});
		},

		/**
		 * The refund form's line amounts and total: quantity x the line's price per piece incl. tax (data-unit-gross).
		 * The server works the refund out from the frozen order again; this is what the admin sees while ticking.
		 *
		 * @param {HTMLFormElement} form
		 */
		updateRefundAmounts: function(form) {
			const currency = form.dataset.currency || 'EUR';
			const format = new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'currency', currency });
			let total = 0;
			let all = true;
			form.querySelectorAll('.cb-order-refund-line').forEach((row) => {
				const quantity = Math.max(0, Math.min(Number(row.querySelector('.cb-order-refund-quantity').value) || 0, Number(row.querySelector('.cb-order-refund-quantity').max)));
				const amount = Math.round(quantity * Number(row.dataset.unitGross) * 100) / 100;
				total += amount;
				all = all && quantity === Number(row.querySelector('.cb-order-refund-quantity').max);
				row.querySelector('.cb-order-refund-line-amount').textContent = format.format(amount);
			});
			form.querySelector('.cb-order-refund-total-amount').textContent = format.format(total);
			const tickAll = form.querySelector('.cb-order-refund-tick-all');
			if (tickAll) {
				tickAll.checked = all;
			}
			form.dispatchEvent(new CustomEvent('cbRefundAmountsChanged', { bubbles: true, detail: { total, full: all } }));
		},

		/**
		 * Sends a credit note with its progress shown, then loads the order again (its messages say how it went).
		 * Fires `cbCreditNoteState` (detail.state: uploading, saving, done, error) on the credit note box at each step
		 * and `cbCreditNoteUploaded` on the form when the server answered.
		 *
		 * The progress never says 0 %: it starts as "Uploading…" with a running bar and shows a percentage only once
		 * the browser reports one. A small file goes in one piece, and a browser may report no progress for it at all -
		 * the end of the upload (its load event, or the server's answer, whichever comes first) sets 100 %.
		 *
		 * @param {HTMLFormElement} form
		 * @param {File} file
		 */
		uploadCreditNote: function(form, file) {
			const box = form.closest('.cb-order-credit-note') ?? form;
			const data = new FormData(form);
			data.set('credit_note', file);
			const text = form.querySelector('.cb-order-credit-note-progress-text');
			const bar = form.querySelector('.cb-order-credit-note-bar');
			const error = form.querySelector('.cb-order-credit-note-error');
			const label = text.dataset.label || '%s %%';
			let complete = false;
			// No percentage yet: the bar runs without a value (indeterminate)
			const showStarted = () => {
				text.textContent = text.dataset.labelStart || '';
				bar?.removeAttribute('value');
			};
			const showPercent = (percent) => {
				text.textContent = label.replace('%s', String(percent)).replace('%%', '%');
				if (bar) {
					bar.value = percent;
				}
			};
			// One state at a time (admin.css): uploading while the bytes go, saving while the server stores them, done
			// once it has, until the page comes back
			const setState = (state) => {
				box.dataset.creditNoteState = state;
				box.dispatchEvent(new CustomEvent('cbCreditNoteState', { bubbles: true, detail: { state } }));
			};
			// The bytes are there: 100 %, and from here on the server stores them - said as such
			const uploadComplete = () => {
				if (complete) {
					return;
				}
				complete = true;
				if (bar) {
					bar.value = 100;
				}
				text.textContent = text.dataset.labelSaving || label.replace('%s', '100').replace('%%', '%');
				setState('saving');
			};
			form.setAttribute('aria-busy', 'true');
			if (error) {
				error.textContent = '';
			}
			showStarted();
			setState('uploading');
			const request = new XMLHttpRequest();
			request.upload.addEventListener('progress', (event) => {
				if (complete || !event.lengthComputable || !event.total) {
					return;
				}
				const percent = Math.round(event.loaded / event.total * 100);
				if (percent >= 100) {
					uploadComplete();
				}
				else if (percent > 0) {
					showPercent(percent);
				}
			});
			request.upload.addEventListener('load', uploadComplete);
			// The server answering means the upload is through, even where no upload event came
			request.addEventListener('readystatechange', () => {
				if (request.readyState >= XMLHttpRequest.HEADERS_RECEIVED && request.status >= 200 && request.status < 300) {
					uploadComplete();
				}
			});
			request.addEventListener('loadend', () => {
				let answer = null;
				try {
					answer = JSON.parse(request.responseText);
				}
				catch (e) {
					answer = null;
				}
				const stored = answer?.data?.stored ?? answer?.stored ?? false;
				form.dispatchEvent(new CustomEvent('cbCreditNoteUploaded', { bubbles: true, detail: { status: request.status, stored } }));
				if (stored || !answer) {
					if (stored) {
						uploadComplete();
						text.textContent = text.dataset.labelDone || text.textContent;
						setState('done');
					}
					window.location.reload();
					return;
				}
				form.removeAttribute('aria-busy');
				if (error) {
					error.textContent = answer?.data?.message ?? answer?.message ?? '';
				}
				setState('error');
			});
			request.open('POST', `${form.action}${form.action.includes('?') ? '&' : '?'}output_mode=view_only`);
			request.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
			request.send(data);
		},

		/**
		 * Marks the submitting button busy until the page comes back.
		 *
		 * @param {Event} event
		 */
		onSubmitMaterialsForm: function(event) {

			const form = cbj(this);
			const button = form.find('button[type="submit"]').first();

			if (button.hasClass('cb-busy')) {
				event.preventDefault();
				return;
			}

			button.addClass('cb-busy').attr('aria-busy', 'true');

			const busyLabel = button.data('busy-label');

			if (busyLabel) {
				button.data('idle-label', button.text()).text(busyLabel);
			}

			// Disabling a submit button before the request leaves would drop it from the POST; the
			// class and aria-busy are what stop the second click and style the wait.
			form.find('button[type="submit"]').not(button).prop('disabled', true);

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onSubmitStatus: async function(event) {

			event.preventDefault();

			const form = cbj(this);

			module.setBusy(form, true);
			module.report(form, await server.submitForm(form.get(0)));
			module.setBusy(form, false);

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onSubmitInvoice: async function(event) {

			event.preventDefault();

			const form = cbj(this);
			module.setBusy(form, true);
			const response = await server.submitForm(form.get(0));

			module.report(form, response);

			// The invoice box shows a different thing entirely once an invoice exists, so the screen has
			// to be reloaded — but only after we know it worked.
			if (response.ok) {
				window.location.reload();
				return;
			}

			module.setBusy(form, false);

		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onReleaseInvoice: async function(event) {

			event.preventDefault();

			const button = cbj(this);

			module.setBusy(button.parent(), true);

			const response = await server.requestUrl(button.data('url'));

			module.report(button, response);

			if (response.ok) {
				window.location.reload();
				return;
			}

			module.setBusy(button.parent(), false);

		},

		/**
		 * Shows that a button's request is running, and keeps it from being pressed again meanwhile.
		 *
		 * @param {jQuery} context What holds the button: a form, or the line it stands in
		 * @param {boolean} busy
		 */
		setBusy: function(context, busy) {
			const button = context.find('button').first();
			button.prop('disabled', busy);
			button.find('.spinner-border').toggleClass('d-none', !busy);
		},

		/**
		 * Shows whatever the endpoint said, in the order screen's message area.
		 *
		 * @param {jQuery} context An element inside the order screen.
		 * @param {CbResponse} response
		 */
		report: function(context, response) {

			const box = context.closest('.view-adminorder').find('.cb-order-messages').first();
			const lines = response.ok ? response.messages : response.errors;

			if (box.length === 0) {
				if (!response.ok) {
					window.alert(lines.join('\n'));
				}
				return;
			}

			box
				.removeClass('alert alert-success alert-danger')
				.addClass('alert ' + (response.ok ? 'alert-success' : 'alert-danger'))
				.text(lines.join(' '));

		}

	};

	return module;

});
