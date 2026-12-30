<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomChangesModel as ConfigboxModelBomChanges;
use Rovexo\CbxCore\Catalog\Views\Admin\BomChangesView as ConfigboxViewAdminbomchanges;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomchanges')]
class BomChangesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomchanges';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomchanges';

	/**
	 * @return ConfigboxModelBomChanges
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomChanges');
	}

	function getPageTitle() {
		return KText::_('Materials history');
	}

}
