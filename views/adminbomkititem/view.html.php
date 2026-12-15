<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomkititem extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkititems';

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	function getPageTitle() {
		return KText::_('Part in the kit');
	}

}
