<?php

namespace Rovexo\CbxCore\Configurator\Controllers\Admin;

use KRequest;
use Rovexo\CbxCore\Configurator\Controllers\Admin\CalcCodesController as ConfigboxControllerAdmincalccodes;
use Rovexo\CbxCore\Configurator\Models\CalcCodesModel as ConfigboxModelCalcCodes;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcCodeView as ConfigboxViewAdmincalccode;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdmincalccodes')]
class CalcCodesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalccodes';

	/**
	 * @return ConfigboxModelCalcCodes
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalcCodes');
	}

	/**
	 * @return ConfigboxViewAdmincalccode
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
	 * @return ConfigboxViewAdmincalccode
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincalccode');
	}

	function edit() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('productId');

		$view = $this->getDefaultViewForm();
		$view->setProductId($productId)->display();

	}

}
