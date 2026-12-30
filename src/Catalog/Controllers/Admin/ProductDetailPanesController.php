<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductDetailPanesController as ConfigboxControllerAdminproductdetailpanes;
use Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel as ConfigboxModelProductDetailPanes;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductDetailPanesView as ConfigboxViewAdminproductdetailpanes;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductDetailPaneView as ConfigboxViewAdminproductdetailpane;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminproductdetailpanes')]
class ProductDetailPanesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductdetailpanes';

	/**
	 * @return ConfigboxModelProductDetailPanes
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductDetailPanes');
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpanes
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpanes
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductdetailpanes');
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpane
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductdetailpane');
	}

}
