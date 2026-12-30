<?php

namespace Rovexo\CbxCore\Payment\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\PaymentsModel as ConfigboxModelPayments;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentsView as ConfigboxViewAdminpayments;

/**
 * The payments ledger list. The Kenedo listing machinery renders columns/filters/paging from
 * ConfigboxModelPayments::getPropertyDefinitions() — the controller flips $listing, the base
 * class prepares the vars, and the tmpl requires the standard listing template (the adminapitokens
 * pattern).
 */
#[LegacyName('ConfigboxViewAdminpayments')]
class PaymentsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpayments';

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
