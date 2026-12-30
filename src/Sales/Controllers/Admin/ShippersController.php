<?php

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\Admin\ShippersController as ConfigboxControllerAdminShippers;
use Rovexo\CbxCore\Sales\Models\ShippersModel as ConfigboxModelShippers;
use Rovexo\CbxCore\Sales\Views\Admin\ShippersView as ConfigboxViewAdminshippers;
use Rovexo\CbxCore\Sales\Views\Admin\ShipperView as ConfigboxViewAdminshipper;

#[LegacyName('ConfigboxControllerAdminShippers')]
class ShippersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshippers';

	/**
	 * @return ConfigboxModelShippers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippers');
	}

	/**
	 * @return ConfigboxViewAdminshippers
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminshippers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminshippers');
	}

	/**
	 * @return ConfigboxViewAdminshipper
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminshipper');
	}

}
