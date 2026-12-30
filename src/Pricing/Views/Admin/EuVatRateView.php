<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\EuVatRatesModel as ConfigboxModelEuVatRates;
use Rovexo\CbxCore\Pricing\Views\Admin\EuVatRateView as ConfigboxViewAdmineuvatrate;

#[LegacyName('ConfigboxViewAdmineuvatrate')]
class EuVatRateView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admineuvatrate';

	public $component = 'com_configbox';
	public $controllerName = 'admineuvatrates';

	/**
	 * @return ConfigboxModelEuVatRates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelEuVatRates');
	}

	function getPageTitle() {
		return KText::_('EU_VAT_RATE_TITLE', 'EU VAT rate');
	}

}
