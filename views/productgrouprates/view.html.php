<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewProductGroupRates extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'productgrouprates';

	/**
	 * @return ConfigboxModelProductGroupRates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductGroupRates');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_GROUP_RATE_LIST_TITLE', 'Different per customer group');
	}

}
