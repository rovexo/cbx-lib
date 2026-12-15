<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmindealstage extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admindealstages';

	/**
	 * @return ConfigboxModelDealstages
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDealstages');
	}

	function getPageTitle() {
		return KText::_('DEAL_STAGE_TITLE', 'Deal stage');
	}

}
