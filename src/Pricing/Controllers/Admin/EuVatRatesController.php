<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Pricing\Controllers\Admin\EuVatRatesController as ConfigboxControllerAdmineuvatrates;
use Rovexo\CbxCore\Pricing\Models\EuVatRatesModel as ConfigboxModelEuVatRates;
use Rovexo\CbxCore\Pricing\Views\Admin\EuVatRatesView as ConfigboxViewAdmineuvatrates;
use Rovexo\CbxCore\Pricing\Views\Admin\EuVatRateView as ConfigboxViewAdmineuvatrate;

#[LegacyName('ConfigboxControllerAdmineuvatrates')]
class EuVatRatesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admineuvatrates';

	/**
	 * @return ConfigboxModelEuVatRates
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelEuVatRates');
	}

	/**
	 * @return ConfigboxViewAdmineuvatrates
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmineuvatrates
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmineuvatrates');
	}

	/**
	 * @return ConfigboxViewAdmineuvatrate
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmineuvatrate');
	}

}
