<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ProductMediaModel as ConfigboxModelProductMedia;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductMediaItemView as ConfigboxViewAdminproductmediaitem;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The form of one product media gallery item.
 */
#[LegacyName('ConfigboxViewAdminproductmediaitem')]
class ProductMediaItemView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproductmediaitem';

	public $component = 'com_configbox';
	public $controllerName = 'adminproductmedia';

	/**
	 * @return ConfigboxModelProductMedia
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	function getPageTitle() {
		return KText::_('PRODUCT_MEDIA_ITEM_TITLE', 'Media gallery item');
	}

}
