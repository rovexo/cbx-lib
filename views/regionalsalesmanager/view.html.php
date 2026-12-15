<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewRegionalSalesManager extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'regionalsalesmanagers';

	/**
	 * @return ConfigboxModelRegionalSalesManagers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRegionalSalesManagers');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGER', 'Regional sales manager');
	}

}
