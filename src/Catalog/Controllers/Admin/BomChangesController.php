<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomChangesController as ConfigboxControllerAdminbomchanges;
use Rovexo\CbxCore\Catalog\Models\BomChangesModel as ConfigboxModelBomChanges;
use Rovexo\CbxCore\Catalog\Views\Admin\BomChangesView as ConfigboxViewAdminbomchanges;
use Rovexo\CbxCore\Catalog\Views\Admin\BomChangeView as ConfigboxViewAdminbomchange;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomchanges')]
class BomChangesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomchanges';

	/**
	 * @return ConfigboxModelBomChanges
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomChanges');
	}

	/**
	 * @return ConfigboxViewAdminbomchanges
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomchanges
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomchanges');
	}

	/**
	 * @return ConfigboxViewAdminbomchange
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomchange');
	}

}
