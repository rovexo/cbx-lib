<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomItemsController as ConfigboxControllerAdminbomitems;
use Rovexo\CbxCore\Catalog\Models\BomItemsModel as ConfigboxModelBomItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemsView as ConfigboxViewAdminbomitems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemView as ConfigboxViewAdminbomitem;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomitems')]
class BomItemsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitems';

	/**
	 * @return ConfigboxModelBomItems
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItems');
	}

	/**
	 * @return ConfigboxViewAdminbomitems
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomitems
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomitems');
	}

	/**
	 * @return ConfigboxViewAdminbomitem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomitem');
	}

}
