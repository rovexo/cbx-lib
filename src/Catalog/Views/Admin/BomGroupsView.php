<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\BomGroupsModel as ConfigboxModelBomGroups;
use Rovexo\CbxCore\Catalog\Views\Admin\BomGroupsView as ConfigboxViewAdminbomgroups;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminbomgroups')]
class BomGroupsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomgroups';

	public $component = 'com_configbox';
	public $controllerName = 'adminbomgroups';

	/**
	 * @return ConfigboxModelBomGroups
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomGroups');
	}

	function getPageTitle() {
		return KText::_('Materials groups');
	}

}
