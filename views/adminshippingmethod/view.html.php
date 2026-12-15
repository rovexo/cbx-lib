<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminshippingmethod extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminshippingmethods';

	/**
	 * @return ConfigboxModelShippingMethods
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippingMethods');
	}

	function getPageTitle() {
		return KText::_('Shipping Method');
	}

}