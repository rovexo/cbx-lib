<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewRegionalSalesManagers extends KenedoView {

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
		return KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers');
	}

}
