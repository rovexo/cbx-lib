/**
 * @module configbox/adminCurrencies
 */
define(['cbj', 'configbox/server', 'kenedo'], function(cbj, server, kenedo) {

	"use strict";

	/**
	 * @exports configbox/adminCurrencies
	 */
	var module = {

		initListEach: function (view) {

			// Nothing to attach per view any more: the two extra list tasks are registered with kenedo,
			// which dispatches them through the same path as its own. This used to hook
			// cbListTaskTriggered - guarding on whether kenedo had attached its handlers yet - re-fire
			// cbListTaskResponseReceived by hand, and parse the response itself.
			//
			// Registering is assigning to a map, so doing it per view is harmless and saves the view
			// from having to declare a separate once-call.
			module.registerListTasks();
		},

		/**
		 * Registers this screen's two extra list tasks with kenedo. Called once, from init.
		 */
		registerListTasks: function() {

			cbj.each(['makeDefault', 'makeBase'], function(i, task) {

				kenedo.registerListTaskHandler(task, async function(list) {

					const response = await server.request('admincurrencies', task, {
						ids: kenedo.getCheckedListItemIds(list).join(',')
					});

					if (!response.ok) {
						kenedo.showResponseMessages(list, response.errors, response.messages);
						return;
					}

					kenedo.reloadListWithMessages(list, response);

				});

			});

		}

	};

	return module;

});