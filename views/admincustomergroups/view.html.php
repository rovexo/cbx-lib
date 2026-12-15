<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmincustomergroups extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincustomergroups';

	/**
	 * @return ConfigboxModelCustomerGroups
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomerGroups');
	}

	function getPageTitle() {
		return KText::_('Customer Groups');
	}

}