<?php

namespace Rovexo\CbxCore\Pricing\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Pricing\Controllers\ProductGroupRatesController as ConfigboxControllerProductGroupRates;
use Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel as ConfigboxModelProductGroupRates;
use Rovexo\CbxCore\Pricing\Views\ProductGroupRatesView as ConfigboxViewProductGroupRates;
use Rovexo\CbxCore\Pricing\Views\ProductGroupRateView as ConfigboxViewProductGroupRate;

/**
 * ConfigboxControllerProductGroupRates — a product's commission and overage percentages for the sales
 * partners of single customer groups. Shown as a child list on the product's record.
 */
#[LegacyName('ConfigboxControllerProductGroupRates')]
class ProductGroupRatesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productgrouprates';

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
	 * @return ConfigboxModelProductGroupRates
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductGroupRates');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewProductGroupRates
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewProductGroupRates');
	}

	/**
	 * @return ConfigboxViewProductGroupRate
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewProductGroupRate');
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
