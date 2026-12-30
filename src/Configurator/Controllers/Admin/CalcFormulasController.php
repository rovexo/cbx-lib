<?php

namespace Rovexo\CbxCore\Configurator\Controllers\Admin;

use KRequest;
use Rovexo\CbxCore\Configurator\Controllers\Admin\CalcFormulasController as ConfigboxControllerAdmincalcformulas;
use Rovexo\CbxCore\Configurator\Models\CalcFormulasModel as ConfigboxModelCalcFormulas;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcFormulaView as ConfigboxViewAdmincalcformula;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdmincalcformulas')]
class CalcFormulasController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalcformulas';

	/**
	 * @return ConfigboxModelCalcFormulas
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalcFormulas');
	}

	/**
	 * @return ConfigboxViewAdmincalcformula
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewForm();
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdmincalcformula
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincalcformula');
	}

	function edit() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('productId');

		$view = $this->getDefaultViewForm();
		$view->setProductId($productId)->display();

	}

}
