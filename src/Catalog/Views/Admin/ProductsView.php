<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ProductsModel as ConfigboxModelProducts;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductsView as ConfigboxViewAdminproducts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminproducts')]
class ProductsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducts';

	public $component = 'com_configbox';
	public $controllerName = 'adminproducts';

	/**
	 * @return ConfigboxModelProducts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProducts');
	}

	/**
	 * Brings in the confirmation dialog the Remove button opens.
	 * @see ConfigboxModelProducts::getListingTasks
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminProducts::initListEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Products');
	}

}