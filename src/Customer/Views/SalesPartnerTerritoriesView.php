<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel as ConfigboxModelSalesPartnerTerritories;
use Rovexo\CbxCore\Customer\Views\SalesPartnerTerritoriesView as ConfigboxViewSalesPartnerTerritories;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewSalesPartnerTerritories')]
class SalesPartnerTerritoriesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnerterritories';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salespartnerterritories';

	/**
	 * @return ConfigboxModelSalesPartnerTerritories
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerTerritories');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_TERRITORIES', 'Territories');
	}

}
