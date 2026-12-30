<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Rovexo\CbxCore\Configurator\Views\Admin\CalcFormulaCalculationView as ConfigboxViewAdmincalcformula_calculation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewAdmincalcformula_calculation')]
class CalcFormulaCalculationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalcformula_calculation';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var object[] Array of calculation data objects
	 */
	public $calculations;

	/**
	 * @var int The calculation ID that loads this panel
	 */
	public $calculationId;

	/**
	 * @var int Product ID to filter calculations for
	 */
	public $productId;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// Prepare the calculations for conditions
		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');
		$this->calculations = $calcModel->getRecords(array('calculations.product_id'=>$this->productId));

		$this->addViewCssClasses();

	}

	function setCalculationId($calculationId) {
		$this->calculationId = $calculationId;
		return $this;
	}

	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}

}
