<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Exception;
use Rovexo\CbxCore\Catalog\Models\ListsModel as ConfigboxModelLists;
use Rovexo\CbxCore\Catalog\Views\Admin\ListsView as ConfigboxViewAdminlists;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminlists')]
class ListsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlists';

	public $component = 'com_configbox';
	public $controllerName = 'adminlists';

	/**
	 * @return ConfigboxModelLists
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelLists');
	}

	function getPageTitle() {
		return KText::_('Product Lists');
	}

}