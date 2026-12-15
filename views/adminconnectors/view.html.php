<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminconnectors extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminconnectors';

	/**
	 * @return ConfigboxModelConnectors
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConnectors');
	}

	function getPageTitle() {
		return KText::_('Connectors');
	}

}