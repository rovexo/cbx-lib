/**
 * @module configbox/adminLicense
 *
 * The licence screen: storing the licence key, and Check now - on the licence screen and in the
 * licence notices of the dashboard. The key used to be submitted natively and the endpoint redirected
 * to the dashboard, so a rejected key looked exactly like an accepted one. Two calls now: store it,
 * read what came back, then decide.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @exports configbox/adminLicense
	 */
	const module = {

		initLicenseViewOnce: function() {

			cbj(document).on('click', '.view-adminlicense .trigger-store-license-key', module.onStoreLicenseKey);
			// The form must not post natively - the endpoint answers with data now.
			cbj(document).on('submit', '.view-adminlicense form', function(event) { event.preventDefault(); });

			module.initLicenseNoticesOnce();
		},

		/**
		 * Check now, wherever a licence notice or the licence screen offers it.
		 */
		initLicenseNoticesOnce: function() {
			if (module.noticesBound) {
				return;
			}
			module.noticesBound = true;
			cbj(document).on('click', '.trigger-licence-check-now', module.onCheckNow);
			cbj(document).on('click', '.trigger-licence-bom-backfill', { dismiss: 0 }, module.onBomBackfill);
			cbj(document).on('click', '.trigger-licence-bom-dismiss', { dismiss: 1 }, module.onBomBackfill);
		},

		/**
		 * The bill of materials is back: add the materials of the orders placed meanwhile, or not.
		 *
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onBomBackfill: async function(event) {

			event.preventDefault();

			const button = cbj(this);
			const notice = button.closest('.cb-licence-notice');
			const token = button.closest('[data-form-token]').data('form-token') ?? '';

			if (button.prop('disabled')) {
				return;
			}

			module.setBusy(button, true);
			notice.find('button').prop('disabled', true);

			try {
				const response = await server.request('adminlicense', 'backfillMaterials', { cb_form_token: token, dismiss: event.data.dismiss });
				const message = (response.ok ? response.messages : response.errors).join(' ');

				if (response.ok) {
					if (message) {
						notice.removeClass('alert-info').addClass('alert-success').find('.cb-licence-notice-buttons').remove();
						notice.find('.cb-licence-notice-body').text(message);
					}
					else {
						notice.remove();
					}
					return;
				}

				window.alert(message);
			}
			finally {
				module.setBusy(button, false);
				notice.find('button').prop('disabled', false);
			}
		},

		noticesBound: false,

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onCheckNow: async function(event) {

			event.preventDefault();

			const button = cbj(this);

			if (button.prop('disabled')) {
				return;
			}

			const token = button.closest('[data-form-token]').data('form-token') ?? '';

			module.setBusy(button, true);

			try {

				const response = await server.request('adminlicense', 'checkNow', { cb_form_token: token });
				const message = (response.ok ? response.messages : response.errors).join(' ');

				if (response.ok) {
					// The page shows the licence afresh: add-ons may have come or gone.
					window.location.reload();
					return;
				}

				const feedback = cbj('.cb-licence-feedback');

				if (feedback.length) {
					feedback.html('<div class="alert alert-warning cb-licence-check-failed"></div>');
					feedback.find('.alert').text(message);
				}
				else {
					window.alert(message);
				}

			}
			catch (error) {
				window.alert(error.message);
			}
			finally {
				module.setBusy(button, false);
			}

		},

		/**
		 * @param {jQuery} button
		 * @param {boolean} busy
		 */
		setBusy: function(button, busy) {
			button.prop('disabled', busy);
			button.find('.cb-licence-idle').prop('hidden', busy);
			button.find('.cb-licence-busy').prop('hidden', !busy);
		},

		/**
		 * @param {Event} event
		 * @returns {Promise<void>}
		 */
		onStoreLicenseKey: async function(event) {

			event.preventDefault();

			const button = cbj(this);
			const view = button.closest('.view-adminlicense');
			const form = button.closest('form');

			button.addClass('disabled');

			try {

				const response = await server.submitForm(form.get(0));

				if (!response.ok) {
					window.alert(response.errors.join('\n'));
					return;
				}

				// It worked, so show the licence state afresh. The endpoint did not send us here.
				window.location.href = view.data('url-after-store') || window.location.href;

			}
			finally {
				button.removeClass('disabled');
			}

		}

	};

	return module;

});
