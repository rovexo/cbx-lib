<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ListsController as ConfigboxControllerAdminlists;
use Rovexo\CbxCore\Catalog\Models\ListsModel as ConfigboxModelLists;
use Rovexo\CbxCore\Catalog\Views\Admin\ListsView as ConfigboxViewAdminlists;
use Rovexo\CbxCore\Catalog\Views\Admin\ListView as ConfigboxViewAdminlist;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminlists')]
class ListsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlists';

	/**
	 * @return ConfigboxModelLists
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelLists');
	}

	/**
	 * @return ConfigboxViewAdminlists
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminlists
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminlists');
	}

	/**
	 * @return ConfigboxViewAdminlist
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminlist');
	}

}
