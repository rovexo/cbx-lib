<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel as ConfigboxModelProductDetailPanes;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductDetailPanesView as ConfigboxViewAdminproductdetailpanes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminproductdetailpanes')]
class ProductDetailPanesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductdetailpanes';

	public $component = 'com_configbox';
	public $controllerName = 'adminproductdetailpanes';

	/**
	 * @return ConfigboxModelProductDetailPanes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductDetailPanes');
	}

	function getPageTitle() {
		return KText::_('Product Detail Panes');
	}

}