<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\PagesModel as ConfigboxModelPages;
use Rovexo\CbxCore\Catalog\Views\Admin\PagesView as ConfigboxViewAdminpages;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminpages')]
class PagesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpages';

	public $component = 'com_configbox';
	public $controllerName = 'adminpages';

	/**
	 * @return ConfigboxModelPages
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPages');
	}

	function getPageTitle() {
		return KText::_('Configurator Pages');
	}

}