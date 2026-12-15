<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmincounties extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincounties';

	/**
	 * @return ConfigboxModelCounties
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCounties');
	}

	function getPageTitle() {
		return KText::_('Counties');
	}

}