<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmineuvatrates extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admineuvatrates';

	/**
	 * @return ConfigboxModelEuVatRates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelEuVatRates');
	}

	function getPageTitle() {
		return KText::_('EU_VAT_RATES_TITLE', 'EU VAT rates');
	}

}
