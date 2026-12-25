/**
 * @module configbox/adminOssReport
 *
 * VAT reports (views/adminossreport): the busy state of "Read the rates from the ECB" - a request to the European
 * Central Bank that takes a moment. The form is an ordinary POST; this only shows that it runs (both labels are
 * rendered by the server, the module toggles .cb-ossreport-running) and keeps a second click from sending it again.
 *
 * The export buttons of the One-Stop Shop return ([data-cb-oss-export], part ossexport) work the same way: the file
 * is fetched while the button shows its busy label, then handed to the browser as a download. If the answer is not a
 * file (a refusal, an expired session), the module follows the link instead, so the server's message shows.
 *
 * A provisional return ([data-cb-oss-report][data-cb-oss-provisional]) asks first: a click on an export button shows
 * the confirmation of part ossexportconfirm ([data-cb-oss-export-confirm], naming the currencies converted at the latest
 * rate); "Download anyway" ([data-cb-oss-export-confirmed]) fetches the file with confirm_provisional=1, "Cancel"
 * ([data-cb-oss-export-cancel]) hides it and puts the focus back on the button.
 *
 * The period selects ([data-cb-autosubmit]) send their form when changed; their Show buttons stay for keyboards.
 *
 * Bound on the document, so it works on a full page load and after the view is injected by XHR.
 *
 * Events (bubble from the form / the button):
 * - cbOssRatesFetchStarted - before the rates request leaves.
 * - cbOssExportStarted (format key) - before an export is requested.
 * - cbOssExportDone (format key, file name) - after the file was handed to the browser.
 * - cbOssExportConfirmShown (format key) - a provisional return's confirmation is shown.
 */
define(['cbj'], function(cbj) {

	"use strict";

	/**
	 * @exports configbox/adminOssReport
	 */
	const module = {

		initOnce: function() {
			cbj(document).on('submit', '[data-cb-oss-fetch]', module.onFetchSubmit);
			cbj(document).on('click', '[data-cb-oss-export]', module.onExportClick);
			cbj(document).on('click', '[data-cb-oss-export-confirmed]', module.onConfirmClick);
			cbj(document).on('click', '[data-cb-oss-export-cancel]', module.onCancelClick);
			// The period selects (quarter of the return, period of the EC Sales List) show the period they are set to
			cbj(document).on('change', '.view-adminossreport select[data-cb-autosubmit]', function() {
				this.form?.requestSubmit();
			});
		},

		/**
		 * @param {Event} event
		 */
		onExportClick: function(event) {
			event.preventDefault();
			const button = cbj(event.currentTarget);
			if (button.hasClass('cb-ossreport-running')) {
				return;
			}
			const report = button.closest('[data-cb-oss-report]');
			const confirmBox = report.find('[data-cb-oss-export-confirm]');
			if (report.is('[data-cb-oss-provisional]') && confirmBox.length) {
				// Provisional: the user confirms first, naming the currencies; the button waits for the answer
				report.find('[data-cb-oss-export]').removeClass('cb-ossreport-pending');
				button.addClass('cb-ossreport-pending');
				confirmBox.prop('hidden', false);
				confirmBox.find('[data-cb-oss-export-confirmed]').trigger('focus');
				button.trigger('cbOssExportConfirmShown', [button.data('cbOssExport')]);
				return;
			}
			module.download(button, button.attr('href'));
		},

		/**
		 * "Download anyway": the waiting button's file, confirmed
		 *
		 * @param {Event} event
		 */
		onConfirmClick: function(event) {
			const report = cbj(event.currentTarget).closest('[data-cb-oss-report]');
			const button = report.find('[data-cb-oss-export].cb-ossreport-pending').first();
			report.find('[data-cb-oss-export-confirm]').prop('hidden', true);
			if (!button.length) {
				return;
			}
			button.removeClass('cb-ossreport-pending');
			const href = button.attr('href');
			module.download(button, href + (href.indexOf('?') === -1 ? '?' : '&') + 'confirm_provisional=1');
		},

		/**
		 * @param {Event} event
		 */
		onCancelClick: function(event) {
			const report = cbj(event.currentTarget).closest('[data-cb-oss-report]');
			const button = report.find('[data-cb-oss-export].cb-ossreport-pending').first();
			report.find('[data-cb-oss-export-confirm]').prop('hidden', true);
			button.removeClass('cb-ossreport-pending').trigger('focus');
		},

		/**
		 * Fetches the file while the button shows its busy label, then hands it to the browser
		 *
		 * @param {jQuery} button
		 * @param {string} href
		 */
		download: async function(button, href) {
			const key = button.data('cbOssExport');
			const status = button.closest('[data-cb-oss-report]').find('[data-cb-oss-export-status]');

			button.addClass('cb-ossreport-running').attr('aria-busy', 'true');
			status.prop('hidden', false);
			button.trigger('cbOssExportStarted', [key]);

			try {
				const response = await fetch(href, { credentials: 'same-origin' });
				const disposition = response.headers.get('Content-Disposition') ?? '';
				if (!response.ok || disposition.indexOf('attachment') === -1) {
					window.location.href = href;
					return;
				}
				const match = /filename="?([^";]+)"?/.exec(disposition);
				const fileName = match ? match[1] : 'oss-return';
				const url = URL.createObjectURL(await response.blob());
				const link = document.createElement('a');
				link.href = url;
				link.download = fileName;
				document.body.appendChild(link);
				link.click();
				link.remove();
				setTimeout(() => { URL.revokeObjectURL(url); }, 1000);
				button.trigger('cbOssExportDone', [key, fileName]);
			}
			catch (error) {
				window.location.href = href;
			}
			finally {
				button.removeClass('cb-ossreport-running').removeAttr('aria-busy');
				status.prop('hidden', true);
			}
		},

		/**
		 * @param {Event} event
		 */
		onFetchSubmit: function(event) {
			const form = cbj(event.currentTarget);
			if (form.hasClass('cb-ossreport-running')) {
				event.preventDefault();
				return;
			}
			form.addClass('cb-ossreport-running');
			form.find('button[type="submit"]').attr('aria-busy', 'true');
			form.trigger('cbOssRatesFetchStarted');
		},

	};

	return module;

});
