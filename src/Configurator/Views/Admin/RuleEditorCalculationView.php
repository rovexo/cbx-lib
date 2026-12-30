<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorCalculationView as ConfigboxViewAdminRuleeditor_calculation;
use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorView as ConfigboxViewAdminRuleeditor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewAdminRuleeditor_calculation')]
class RuleEditorCalculationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminruleeditor_calculation';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var object[] Array of calculation data objects
	 */
	public $calculations;

	/**
	 * @var int $productId
	 */
	public $productId;

	/**
	 * @var ConfigboxViewAdminRuleeditor
	 */
	public $ruleEditorView;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// The product ID to use here
		$this->productId = $this->ruleEditorView->productId;

		// Prepare the calculations for conditions
		$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');
		$this->calculations = $calcModel->getRecords(array('calculations.product_id' => $this->productId));

		$this->addViewCssClasses();

	}
	
}
