<?php

namespace Rovexo\CbxCore\Pricing\Views;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel as ConfigboxModelProductGroupRates;
use Rovexo\CbxCore\Pricing\Views\ProductGroupRateView as ConfigboxViewProductGroupRate;

#[LegacyName('ConfigboxViewProductGroupRate')]
class ProductGroupRateView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productgrouprate';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'productgrouprates';

	/**
	 * @return ConfigboxModelProductGroupRates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductGroupRates');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_GROUP_RATE_TITLE', 'What sales partners of one customer group earn on this product');
	}

}
