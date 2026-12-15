<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAddresses extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'addresses';

	/**
	 * @return ConfigboxModelAddress
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_ADDRESSES');
	}

}
