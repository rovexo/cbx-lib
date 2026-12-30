<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\BomItemsModel as ConfigboxModelBomItems;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemView as ConfigboxViewAdminbomitem;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomitem')]
class BomItemView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitem';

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
		return KText::_('Materials row');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
