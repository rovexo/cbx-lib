<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Controllers\SalesPartnerTerritoriesController as ConfigboxControllerSalesPartnerTerritories;
use Rovexo\CbxCore\Customer\Models\SalesPartnerTerritoriesModel as ConfigboxModelSalesPartnerTerritories;
use Rovexo\CbxCore\Customer\Views\SalesPartnerTerritoriesView as ConfigboxViewSalesPartnerTerritories;
use Rovexo\CbxCore\Customer\Views\SalesPartnerTerritoryView as ConfigboxViewSalesPartnerTerritory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerSalesPartnerTerritories — a sales partner's territories as records. The back
 * office assigns them on the partner's record (ConfigboxControllerCompanies::addTerritory());
 * this controller is the standard Kenedo one behind the entity.
 */
#[LegacyName('ConfigboxControllerSalesPartnerTerritories')]
class SalesPartnerTerritoriesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnerterritories';

	/**
	 * With sales partners switched off there is nothing to show here: on to the settings, where the
	 * switch is.
	 *
	 * @param string $task
	 */
	public function execute($task) {

		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCommerce2Partner::getDisabledNotice(), 'notice');
			$this->setRedirect(ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start'));
			$this->redirect();
			return;
		}

		parent::execute($task);
	}

	/**
	 * @return ConfigboxModelSalesPartnerTerritories
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerTerritories');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewSalesPartnerTerritories
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewSalesPartnerTerritories');
	}

	/**
	 * @return ConfigboxViewSalesPartnerTerritory
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewSalesPartnerTerritory');
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
