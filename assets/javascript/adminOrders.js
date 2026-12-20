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
