<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Pricing\Controllers\Admin\TaxClassesController as ConfigboxControllerAdmintaxClasses;
use Rovexo\CbxCore\Pricing\Models\TaxClassesModel as ConfigboxModelTaxClasses;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxClassesView as ConfigboxViewAdmintaxclasses;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxClassView as ConfigboxViewAdmintaxclass;

#[LegacyName('ConfigboxControllerAdmintaxClasses')]
class TaxClassesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxclasses';

	/**
	 * @return ConfigboxModelTaxClasses
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxClasses');
	}

	/**
	 * @return ConfigboxViewAdmintaxclasses
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmintaxclasses
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmintaxclasses');
	}

	/**
	 * @return ConfigboxViewAdmintaxclass
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmintaxclass');
	}

}
