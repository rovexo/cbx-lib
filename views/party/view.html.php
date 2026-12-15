<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewParty extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'parties';

	/**
	 * @return ConfigboxModelParty
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParty');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_PARTY');
	}

}
