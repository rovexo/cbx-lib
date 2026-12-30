<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel as ConfigboxModelSalesPartnerProducts;
use Rovexo\CbxCore\Customer\Views\SalesPartnerProductsView as ConfigboxViewSalesPartnerProducts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewSalesPartnerProducts')]
class SalesPartnerProductsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnerproducts';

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
