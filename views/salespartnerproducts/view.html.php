<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewSalesPartnerProducts extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salespartnerproducts';

	/**
	 * @return ConfigboxModelSalesPartnerProducts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerProducts');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_PARTNER_LABEL_PRODUCT_RATES', 'Different for single products');
	}

}
