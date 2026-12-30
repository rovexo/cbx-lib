<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxBomHelper;
use Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel as ConfigboxModelBomReferenceConfigs;
use Rovexo\CbxCore\Catalog\Views\Admin\BomReferenceView as ConfigboxViewAdminbomreference;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomreference')]
class BomReferenceView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomreference';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomreferences';

	/**
	 * @return ConfigboxModelBomReferenceConfigs
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
	}

	function getPageTitle() {
		return KText::_('Reference configuration');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
