/**
 * @module configbox/adminPartSources
 *
 * The part source form's own tasks - test the connection, import every part, import what changed -
 * registered with kenedo as form tasks, so the buttons are ordinary `.trigger-kenedo-form-task`
 * buttons and the response lands in the form's message area like a save's does.
 */
define(['cbj', 'configbox/server', 'kenedo'], function(cbj, server, kenedo) {

	"use strict";

	/**
	 * @exports configbox/adminPartSources
	 */
	const module = {

		initFormEach: function() {
			module.registerFormTasks();
		},

		/**
		 * Registers the three tasks. Assigning to a map, so registering per view is harmless.
		 */
		registerFormTasks: function() {

			const tasks = {
				testConnection: { task: 'testConnection', mode: '' },
				syncFull: { task: 'sync', mode: 'full' },
				syncIncremental: { task: 'sync', mode: 'incremental' },
			};

			cbj.each(tasks, function(name, spec) {

				kenedo.registerFormTaskHandler(name, async function(form, btn) {

					const id = parseInt(form.find('#id').val(), 10) || 0;

					// The buttons render only on a saved source, but a record saved with "Apply" in
					// this very form has an id now and the buttons will not know until reload.
					if (!id) {
						kenedo.showResponseMessages(form, ['Save the source first.'], []);
						btn.removeClass('disabled');
						return;
					}

					btn.addClass('cb-busy');
					kenedo.showResponseMessages(form, [], []);

					try {
						const response = await server.request('adminpartsources', spec.task, { id: id, mode: spec.mode });
						kenedo.showResponseMessages(form, response.errors, response.messages);
					}
					finally {
						btn.removeClass('cb-busy');
						btn.removeClass('disabled');
					}

				});

			});

		},

	};

	return module;

});
