<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomchanges extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomchanges';

	/**
	 * @return ConfigboxModelBomChanges
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomChanges');
	}

	function getPageTitle() {
		return KText::_('Materials history');
	}

}
