<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomitemattributes extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitemattributes';

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	function getPageTitle() {
		return KText::_('Attributes for production');
	}

}
