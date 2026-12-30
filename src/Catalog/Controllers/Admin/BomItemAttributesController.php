<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\BomItemAttributesController as ConfigboxControllerAdminbomitemattributes;
use Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel as ConfigboxModelBomItemAttributes;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemAttributesView as ConfigboxViewAdminbomitemattributes;
use Rovexo\CbxCore\Catalog\Views\Admin\BomItemAttributeView as ConfigboxViewAdminbomitemattribute;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminbomitemattributes')]
class BomItemAttributesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbomitemattributes';

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	/**
	 * @return ConfigboxViewAdminbomitemattributes
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomitemattributes
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomitemattributes');
	}

	/**
	 * @return ConfigboxViewAdminbomitemattribute
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomitemattribute');
	}

}
