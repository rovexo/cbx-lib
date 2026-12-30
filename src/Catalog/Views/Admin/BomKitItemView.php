<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomKitItemsModel as ConfigboxModelBomKitItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitItemView as ConfigboxViewAdminbomkititem;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomkititem')]
class BomKitItemView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomkititem';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkititems';

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	function getPageTitle() {
		return KText::_('Part in the kit');
	}

}
