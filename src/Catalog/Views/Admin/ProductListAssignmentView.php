<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel as ConfigboxModelProductListAssignments;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductListAssignmentView as ConfigboxViewAdminproductlistassignment;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The form for one product-list assignment - what the Products intra-list of a product list opens
 * on Add and on a row's edit link.
 */
#[LegacyName('ConfigboxViewAdminproductlistassignment')]
class ProductListAssignmentView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductlistassignment';

	public $component = 'com_configbox';
	public $controllerName = 'adminproductlistassignments';

	/**
	 * @return ConfigboxModelProductListAssignments
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductListAssignments');
	}

	function getPageTitle() {
		return KText::_('Product List Assignment');
	}

}
