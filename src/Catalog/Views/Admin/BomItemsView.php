<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\BomItemsModel as ConfigboxModelBomItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemsView as ConfigboxViewAdminbomitems;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomitems')]
class BomItemsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitems';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitems';

	/**
	 * @return ConfigboxModelBomItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItems');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Materials rows');
	}

}
