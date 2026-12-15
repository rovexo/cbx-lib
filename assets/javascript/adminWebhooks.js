/**
 * @module configbox/adminWebhooks
 *
 * The webhook form's test button and the delivery record's retry button - kenedo form tasks, so
 * the buttons are ordinary `.trigger-kenedo-form-task` buttons and the answer lands in the form's
 * message area like a save's does.
 */
define(['cbj', 'configbox/server', 'kenedo'], function(cbj, server, kenedo) {

	"use strict";

	/**
	 * @exports configbox/adminWebhooks
	 */
	const module = {

		initFormEach: function() {
			module.registerFormTasks();
		},

		registerFormTasks: function() {

			const tasks = {
				sendTest: { controller: 'adminwebhooks', task: 'sendTest' },
				retryDelivery: { controller: 'adminwebhookdeliveries', task: 'retryDelivery' },
			};

			cbj.each(tasks, function(name, spec) {

				kenedo.registerFormTaskHandler(name, async function(form, btn) {

					const id = parseInt(form.find('#id').val(), 10) || 0;

					if (!id) {
						kenedo.showResponseMessages(form, ['Save first.'], []);
						btn.removeClass('disabled');
						return;
					}

					btn.addClass('cb-busy');
					kenedo.showResponseMessages(form, [], []);

					try {
						const response = await server.request(spec.controller, spec.task, { id: id });
						kenedo.showResponseMessages(form, response.errors, response.messages);
						module.refreshDeliveries(form);
					}
					finally {
						btn.removeClass('cb-busy');
						btn.removeClass('disabled');
					}

				});

			});

		},

		/**
		 * The deliveries list under the webhook form shows the new attempt without a page reload.
		 *
		 * @param {jQuery} form
		 */
		refreshDeliveries: function(form) {

			const list = form.find('.property-name-deliveries .intra-list .cb-list').first();

			if (list.length && list.closest('.kenedo-view.cb-content').closest('.intra-list').length) {
				kenedo.refreshList(list);
			}

		},

	};

	return module;

});
