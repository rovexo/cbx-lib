<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Controllers\RegionalSalesManagersController as ConfigboxControllerRegionalSalesManagers;
use Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel as ConfigboxModelRegionalSalesManagers;
use Rovexo\CbxCore\Customer\Views\RegionalSalesManagersView as ConfigboxViewRegionalSalesManagers;
use Rovexo\CbxCore\Customer\Views\RegionalSalesManagerView as ConfigboxViewRegionalSalesManager;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerRegionalSalesManagers — the store's regional sales managers: the people at the
 * store who look after sales partners. A standard metadata-driven Kenedo admin controller.
 */
#[LegacyName('ConfigboxControllerRegionalSalesManagers')]
class RegionalSalesManagersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'regionalsalesmanagers';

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
	 * @return ConfigboxModelRegionalSalesManagers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRegionalSalesManagers');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewRegionalSalesManagers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewRegionalSalesManagers');
	}

	/**
	 * @return ConfigboxViewRegionalSalesManager
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewRegionalSalesManager');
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
