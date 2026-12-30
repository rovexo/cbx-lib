<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use Rovexo\CbxCore\Catalog\Models\BomKitsModel as ConfigboxModelBomKits;
use Rovexo\CbxCore\Catalog\Views\Admin\BomKitsView as ConfigboxViewAdminbomkits;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomkits')]
class BomKitsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomkits';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkits';

	/**
	 * @return ConfigboxModelBomKits
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKits');
	}

	function getPageTitle() {
		return KText::_('Kits');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
