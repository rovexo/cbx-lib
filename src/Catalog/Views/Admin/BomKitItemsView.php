<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomKitItemsModel as ConfigboxModelBomKitItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitItemsView as ConfigboxViewAdminbomkititems;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomkititems')]
class BomKitItemsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomkititems';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkititems';

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	function getPageTitle() {
		return KText::_('Parts in the kit');
	}

}
