<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductTreeController as ConfigboxControllerAdminproducttree;
use Rovexo\CbxCore\Catalog\Models\ProductTreeModel as ConfigboxModelProductTree;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductTreeView as ConfigboxViewAdminproducttree;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminproducttree')]
class ProductTreeController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducttree';

	/**
	 * @return ConfigboxModelProductTree
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductTree');
	}

	/**
	 * @return ConfigboxViewAdminproducttree
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminproducttree');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

}
