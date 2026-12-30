<?php

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\Admin\ShippingMethodsController as ConfigboxControllerAdminshippingmethods;
use Rovexo\CbxCore\Sales\Models\ShippingMethodsModel as ConfigboxModelShippingMethods;
use Rovexo\CbxCore\Sales\Views\Admin\ShippingMethodsView as ConfigboxViewAdminshippingmethods;
use Rovexo\CbxCore\Sales\Views\Admin\ShippingMethodView as ConfigboxViewAdminshippingmethod;

#[LegacyName('ConfigboxControllerAdminshippingmethods')]
class ShippingMethodsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshippingmethods';

	/**
	 * @return ConfigboxModelShippingMethods
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippingMethods');
	}

	/**
	 * @return ConfigboxViewAdminshippingmethods
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminshippingmethods
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminshippingmethods');
	}

	/**
	 * @return ConfigboxViewAdminshippingmethod
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminshippingmethod');
	}

}
