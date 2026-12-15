<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpartsyncruns extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpartsyncruns';

	/**
	 * @return ConfigboxModelPartSyncRuns
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartSyncRuns');
	}

	function getPageTitle() {
		return KText::_('Import runs');
	}

}
