<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Controllers\SalesPartnerProductsController as ConfigboxControllerSalesPartnerProducts;
use Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel as ConfigboxModelSalesPartnerProducts;
use Rovexo\CbxCore\Customer\Views\SalesPartnerProductsView as ConfigboxViewSalesPartnerProducts;
use Rovexo\CbxCore\Customer\Views\SalesPartnerProductView as ConfigboxViewSalesPartnerProduct;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerSalesPartnerProducts — a sales partner's own commission and overage percentages
 * for single products. Shown as a child list on the sales partner's record.
 */
#[LegacyName('ConfigboxControllerSalesPartnerProducts')]
class SalesPartnerProductsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnerproducts';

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
	 * @return ConfigboxModelSalesPartnerProducts
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerProducts');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewSalesPartnerProducts
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewSalesPartnerProducts');
	}

	/**
	 * @return ConfigboxViewSalesPartnerProduct
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewSalesPartnerProduct');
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
