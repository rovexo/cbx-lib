<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\PartsController as ConfigboxControllerAdminparts;
use Rovexo\CbxCore\Catalog\Models\PartsModel as ConfigboxModelParts;
use Rovexo\CbxCore\Catalog\Views\Admin\PartsView as ConfigboxViewAdminparts;
use Rovexo\CbxCore\Catalog\Views\Admin\PartView as ConfigboxViewAdminpart;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminparts')]
class PartsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminparts';

	/**
	 * @return ConfigboxModelParts
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParts');
	}

	/**
	 * @return ConfigboxViewAdminparts
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminparts
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminparts');
	}

	/**
	 * @return ConfigboxViewAdminpart
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpart');
	}

}
