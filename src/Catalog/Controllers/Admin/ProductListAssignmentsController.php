<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductListAssignmentsController as ConfigboxControllerAdminproductlistassignments;
use Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel as ConfigboxModelProductListAssignments;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductListAssignmentsView as ConfigboxViewAdminproductlistassignments;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductListAssignmentView as ConfigboxViewAdminproductlistassignment;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminproductlistassignments')]
class ProductListAssignmentsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductlistassignments';

	/**
	 * @return ConfigboxModelProductListAssignments
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductListAssignments');
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignments
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignments
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductlistassignments');
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignment
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductlistassignment');
	}

}
