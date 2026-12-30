<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductMediaController as ConfigboxControllerAdminproductmedia;
use Rovexo\CbxCore\Catalog\Models\ProductMediaModel as ConfigboxModelProductMedia;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductMediaItemView as ConfigboxViewAdminproductmediaitem;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductMediaView as ConfigboxViewAdminproductmedia;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Product media gallery items - the list (inside the product form) and the form.
 *
 * @see ConfigboxModelProductMedia
 */
#[LegacyName('ConfigboxControllerAdminproductmedia')]
class ProductMediaController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductmedia';

	/**
	 * @return ConfigboxModelProductMedia
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	/**
	 * @return ConfigboxViewAdminproductmedia
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductmedia
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductmedia');
	}

	/**
	 * @return ConfigboxViewAdminproductmediaitem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductmediaitem');
	}

}
