/**
 * @module configbox/wp
 */
import cbj from 'cbj';
import configurator from 'configbox/configurator';
import server from 'configbox/server';

/**
 * @exports configbox/wp
 */
var module = {

	loadConfigurator: function() {

		var view = cbj('.view-wpconfigurator');

		var data = {
			"pageId": view.data('page-id')
		};

		server.injectHtml(
			view,
			'wpconfigurator',
			'getConfiguratorHtml',
			data, function() {
				cbj(document).trigger('cbConfiguratorInjected');
			});

	}

};

export default module;
