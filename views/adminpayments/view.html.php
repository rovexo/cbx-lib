<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The payments ledger list. The Kenedo listing machinery renders columns/filters/paging from
 * ConfigboxModelPayments::getPropertyDefinitions() — the controller flips $listing, the base
 * class prepares the vars, and the tmpl requires the standard listing template (the adminapitokens
 * pattern).
 */
class ConfigboxViewAdminpayments extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpayments';

	/**
	 * @return ConfigboxModelPayments
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPayments');
	}

	function getPageTitle() {
		return KText::_('PAYMENTS_LEDGER_TITLE');
	}

}
