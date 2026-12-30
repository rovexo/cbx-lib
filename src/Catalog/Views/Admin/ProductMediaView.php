<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ProductMediaModel as ConfigboxModelProductMedia;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductMediaView as ConfigboxViewAdminproductmedia;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The list of a product's media gallery items, shown inside the product form (childentries) with
 * drag ordering and a small preview per row.
 */
#[LegacyName('ConfigboxViewAdminproductmedia')]
class ProductMediaView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductmedia';

	public $component = 'com_configbox';
	public $controllerName = 'adminproductmedia';

	/**
	 * @return ConfigboxModelProductMedia
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	function getPageTitle() {
		return KText::_('PRODUCT_MEDIA_LIST_TITLE', 'Media gallery');
	}

}
