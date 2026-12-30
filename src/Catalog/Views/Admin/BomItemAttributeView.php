<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel as ConfigboxModelBomItemAttributes;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemAttributeView as ConfigboxViewAdminbomitemattribute;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomitemattribute')]
class BomItemAttributeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitemattribute';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitemattributes';

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Attribute for production');
	}

}
