<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomGroupsController as ConfigboxControllerAdminbomgroups;
use Rovexo\CbxCore\Catalog\Models\BomGroupsModel as ConfigboxModelBomGroups;
use Rovexo\CbxCore\Catalog\Views\Admin\BomGroupsView as ConfigboxViewAdminbomgroups;
use Rovexo\CbxCore\Catalog\Views\Admin\BomGroupView as ConfigboxViewAdminbomgroup;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomgroups')]
class BomGroupsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomgroups';

	/**
	 * @return ConfigboxModelBomGroups
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomGroups');
	}

	/**
	 * @return ConfigboxViewAdminbomgroups
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomgroups
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomgroups');
	}

	/**
	 * @return ConfigboxViewAdminbomgroup
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomgroup');
	}

}
