<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomgroups extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomgroups';

	/**
	 * @return ConfigboxModelBomGroups
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomGroups');
	}

	function getPageTitle() {
		return KText::_('Materials groups');
	}

}
