<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\ShopDataController as ConfigboxControllerAdminshopdata;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;
use Rovexo\CbxCore\Store\Views\Admin\ShopDataView as ConfigboxViewAdminshopdata;

#[LegacyName('ConfigboxControllerAdminshopdata')]
class ShopDataController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshopdata';

	/**
	 * @return ConfigboxModelShopData
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShopData');
	}

	/**
	 * @return ConfigboxViewAdminshopdata
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewForm();
	}

	/**
	 * @return NULL;
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminshopdata
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminshopdata');
	}

	function display() {
		$this->edit();
	}
}
