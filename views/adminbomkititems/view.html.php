<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomkititems extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkititems';

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	function getPageTitle() {
		return KText::_('Parts in the kit');
	}

}
