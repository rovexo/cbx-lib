<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomreferences extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomreferences';

	/**
	 * @return ConfigboxModelBomReferenceConfigs
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
	}

	function getPageTitle() {
		return KText::_('Reference configurations');
	}

}
