<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommercePayments — Commerce, Payments: every payment of a Commerce order (#__cbx_payment), newest first.
 * The columns are ConfigboxModelCommercePayment's properties with a list position (a store adds its own through
 * model_property_customization/commercepayment.php). Part 'classicpayments' above the list points to the payments of the
 * classic checkout (#__configbox_payments, controller adminpayments) where a store still has any.
 */
class ConfigboxViewCommercePayments extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'commercepayments';

	/** @var int How many payments the classic checkout's ledger holds (#__configbox_payments) */
	public $classicPaymentCount = 0;

	/** @var string The classic checkout's payments (adminpayments) */
	public $urlClassicPayments = '';

	/**
	 * @return ConfigboxModelCommercePayment
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCommercePayment');
	}

	function getPageTitle() {
		return KText::_('PAYMENTS_LEDGER_TITLE');
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_payments`");
		$this->classicPaymentCount = (int) $db->loadResult();
		$this->urlClassicPayments = KLink::getRoute('index.php?option=com_configbox&controller=adminpayments', false);
	}

}
