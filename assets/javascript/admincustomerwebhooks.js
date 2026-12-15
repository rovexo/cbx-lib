/**
 * @module configbox/admincustomerwebhooks
 *
 * The back office's Customer webhooks: Pause / Switch on again / Delete on each row. Each button
 * asks the controller (admincustomerwebhooks), shows it is busy meanwhile, and then puts the row in
 * its new state - a deleted row goes. Every word comes from the page and the server's answer.
 */
define(['cbj', 'configbox/server'], function(cbj, server) {

	"use strict";

	/**
	 * @param {HTMLButtonElement} button
	 */
	const run = async (button) => {

		const row = button.closest('.cb-customer-webhook');
		const view = button.closest('.cb-customer-webhooks');
		const errorBox = view?.querySelector('.cb-customer-webhooks-error');

		if (!row || button.classList.contains('cb-busy')) {
			return;
		}

		if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) {
			return;
		}

		button.classList.add('cb-busy');
		button.disabled = true;
		errorBox?.setAttribute('hidden', 'hidden');

		let result = null;

		try {
			result = await server.request('admincustomerwebhooks', button.dataset.task, { id: row.dataset.id });
		}
		catch (error) {
			result = null;
		}

		button.classList.remove('cb-busy');
		button.disabled = false;

		if (!result || !result.ok) {
			if (errorBox) {
				errorBox.textContent = result?.errors?.[0] || 'That did not work. Please try again.';
				errorBox.removeAttribute('hidden');
			}
			return;
		}

		if (button.dataset.task === 'deleteWebhook') {
			row.remove();
			return;
		}

		// Paused or switched on: the page shows the row as the server has it now.
		window.location.reload();
	};

	return {

		init: function() {
			cbj(document).off('click.customerwebhooks').on('click.customerwebhooks', '.cb-customer-webhooks .trigger-customer-webhook', function() {
				run(this);
			});
		},

	};

});
