<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomKitItemsController as ConfigboxControllerAdminbomkititems;
use Rovexo\CbxCore\Catalog\Models\BomKitItemsModel as ConfigboxModelBomKitItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitItemsView as ConfigboxViewAdminbomkititems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitItemView as ConfigboxViewAdminbomkititem;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomkititems')]
class BomKitItemsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomkititems';

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	/**
	 * @return ConfigboxViewAdminbomkititems
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomkititems
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomkititems');
	}

	/**
	 * @return ConfigboxViewAdminbomkititem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomkititem');
	}

}
