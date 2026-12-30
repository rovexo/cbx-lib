<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\PagesController as ConfigboxControllerAdminpages;
use Rovexo\CbxCore\Catalog\Models\PagesModel as ConfigboxModelPages;
use Rovexo\CbxCore\Catalog\Views\Admin\PagesView as ConfigboxViewAdminpages;
use Rovexo\CbxCore\Catalog\Views\Admin\PageView as ConfigboxViewAdminpage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminpages')]
class PagesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpages';

	/**
	 * @return ConfigboxModelPages
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPages');
	}

	/**
	 * @return ConfigboxViewAdminpages
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminpages
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminpages');
	}

	/**
	 * @return ConfigboxViewAdminpage
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpage');
	}
	
}
