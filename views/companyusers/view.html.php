<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewCompanyUsers extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'companyusers';

	/**
	 * @return ConfigboxModelCompanyUsers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompanyUsers');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_COMPANY_GROUP_PEOPLE', 'Employees');
	}

}
