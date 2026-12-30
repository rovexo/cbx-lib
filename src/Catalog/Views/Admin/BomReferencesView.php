<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel as ConfigboxModelBomReferenceConfigs;
use Rovexo\CbxCore\Catalog\Views\Admin\BomReferencesView as ConfigboxViewAdminbomreferences;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomreferences')]
class BomReferencesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomreferences';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomreferences';

	/**
	 * @return ConfigboxModelBomReferenceConfigs
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
	}

	function getPageTitle() {
		return KText::_('Reference configurations');
	}

}
