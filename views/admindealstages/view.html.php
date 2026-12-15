<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmindealstages extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admindealstages';

	/**
	 * @return ConfigboxModelDealstages
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDealstages');
	}

	function getPageTitle() {
		return KText::_('DEAL_STAGES_TITLE', 'Deal stages');
	}

}
