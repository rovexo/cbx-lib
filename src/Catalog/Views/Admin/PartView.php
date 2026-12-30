<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use Rovexo\CbxCore\Catalog\Models\PartsModel as ConfigboxModelParts;
use Rovexo\CbxCore\Catalog\Views\Admin\PartView as ConfigboxViewAdminpart;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminpart')]
class PartView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpart';

	public $component = 'com_configbox';
	public $controllerName = 'adminparts';

	/**
	 * @return ConfigboxModelParts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParts');
	}

	function getPageTitle() {
		return KText::_('Part');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
