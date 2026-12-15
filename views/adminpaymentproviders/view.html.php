<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpaymentproviders extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpaymentproviders';

	/**
	 * @return ConfigboxModelPaymentProvider
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPaymentProvider');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_PAYMENT_LIST_TITLE');
	}

}
