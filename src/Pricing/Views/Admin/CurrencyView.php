<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\CurrenciesModel as ConfigboxModelCurrencies;
use Rovexo\CbxCore\Pricing\Views\Admin\CurrencyView as ConfigboxViewAdmincurrency;

#[LegacyName('ConfigboxViewAdmincurrency')]
class CurrencyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincurrency';

	public $component = 'com_configbox';
	public $controllerName = 'admincurrencies';

	/**
	 * @return ConfigboxModelCurrencies
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCurrencies');
	}

	function getPageTitle() {
		return KText::_('Currency');
	}

}