<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel as ConfigboxModelRegionalSalesManagers;
use Rovexo\CbxCore\Customer\Views\RegionalSalesManagersView as ConfigboxViewRegionalSalesManagers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewRegionalSalesManagers')]
class RegionalSalesManagersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'regionalsalesmanagers';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'regionalsalesmanagers';

	/**
	 * @return ConfigboxModelRegionalSalesManagers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRegionalSalesManagers');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers');
	}

}
