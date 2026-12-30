<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel as ConfigboxModelBomItemAttributes;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemAttributesView as ConfigboxViewAdminbomitemattributes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomitemattributes')]
class BomItemAttributesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitemattributes';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitemattributes';

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	function getPageTitle() {
		return KText::_('Attributes for production');
	}

}
