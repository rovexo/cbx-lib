<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewProductGroupRate extends KenedoView {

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
		return KText::_('COMMERCE2_GROUP_RATE_TITLE', 'What sales partners of one customer group earn on this product');
	}

}
