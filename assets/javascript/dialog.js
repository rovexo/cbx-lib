/* global define: false */
/**
 * @module configbox/dialog
 *
 * The storefront's dialogs in place of window.confirm() and alert(): a Bootstrap 5 modal copied from
 * a <template> the page renders (views/configuratorpage/tmpl/dialogs.php), so its title and buttons
 * arrive translated and only the message is filled in here.
 *
 * The copy goes to the end of <body>, inside its own .cb-content wrapper (the template's root): the
 * namespaced Bootstrap and the storefront tokens apply there, and a configurator page switch, which
 * replaces the view's HTML, cannot take an open dialog with it. It is removed once it is closed.
 */
define(['bootstrap', 'configbox/dialogHost'], function(bootstrap, dialogHost) {

	"use strict";

	const dialog = {

		/**
		 * Shows the dialog of the template with that id, with the text given.
		 *
		 * @param {string} templateId id of a <template> holding a .cb-dialog-host
		 * @param {string} text the message, as plain text
		 * @returns {Promise<boolean>} true when the customer pressed the dialog's confirming button
		 *          (.cb-dialog-confirm), false when they closed it any other way
		 */
		open: function(templateId, text) {

			const template = document.getElementById(templateId);

			if (!template) {
				return Promise.reject(new Error('ConfigBox: no dialog template "' + templateId + '" on the page'));
			}

			const host = template.content.firstElementChild.cloneNode(true);
			const modalElement = host.querySelector('.modal');
			const opener = document.activeElement;

			host.querySelector('.cb-dialog-text').textContent = text;
			dialogHost.add(host);

			return new Promise(function(resolve) {

				let confirmed = false;
				const modal = new bootstrap.Modal(modalElement);

				host.querySelector('.cb-dialog-confirm').addEventListener('click', function() {
					confirmed = true;
					modal.hide();
				});

				modalElement.addEventListener('shown.bs.modal', function() {
					host.querySelector('.cb-dialog-confirm').focus();
				});

				modalElement.addEventListener('hidden.bs.modal', function() {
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

	};

	return dialog;

});
