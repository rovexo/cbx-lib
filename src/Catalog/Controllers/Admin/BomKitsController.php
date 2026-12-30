<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomKitsController as ConfigboxControllerAdminbomkits;
use Rovexo\CbxCore\Catalog\Models\BomKitsModel as ConfigboxModelBomKits;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitsView as ConfigboxViewAdminbomkits;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitView as ConfigboxViewAdminbomkit;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomkits')]
class BomKitsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomkits';

	/**
	 * @return ConfigboxModelBomKits
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKits');
	}

	/**
	 * @return ConfigboxViewAdminbomkits
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomkits
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomkits');
	}

	/**
	 * @return ConfigboxViewAdminbomkit
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomkit');
	}

}
