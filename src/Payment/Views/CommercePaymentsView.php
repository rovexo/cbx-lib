<?php

namespace Rovexo\CbxCore\Payment\Views;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\CommercePaymentModel as ConfigboxModelCommercePayment;
use Rovexo\CbxCore\Payment\Views\CommercePaymentsView as ConfigboxViewCommercePayments;

/**
 * ConfigboxViewCommercePayments — Commerce, Payments: every payment of a Commerce order (#__cbx_payment), newest first.
 * The columns are ConfigboxModelCommercePayment's properties with a list position (a store adds its own through
 * model_property_customization/commercepayment.php). Part 'classicpayments' above the list points to the payments of the
 * classic checkout (#__cbx_classic_payments, controller adminpayments) where a store still has any.
 */
#[LegacyName('ConfigboxViewCommercePayments')]
class CommercePaymentsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commercepayments';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'commercepayments';

	/** @var int How many payments the classic checkout's ledger holds (#__cbx_classic_payments) */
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
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_classic_payments`");
		$this->classicPaymentCount = (int) $db->loadResult();
		$this->urlClassicPayments = KLink::getRoute('index.php?option=com_configbox&controller=adminpayments', false);
	}

}
