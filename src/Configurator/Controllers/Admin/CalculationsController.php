<?php

namespace Rovexo\CbxCore\Configurator\Controllers\Admin;

use Rovexo\CbxCore\Configurator\Controllers\Admin\CalculationsController as ConfigboxControllerAdmincalculations;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Configurator\Views\Admin\CalculationsView as ConfigboxViewAdmincalculations;
use Rovexo\CbxCore\Configurator\Views\Admin\CalculationView as ConfigboxViewAdmincalculation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdmincalculations')]
class CalculationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalculations';

	/**
	 * Returns the model to be used for standard tasks
	 * @see KenedoModel::getModel()
	 * @return ConfigboxModelCalculations
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalculations');
	}

	/**
	 * Returns the KenedoView subclass for displaying arbitrary content
	 * @return ConfigboxViewAdminCalculations
	 * @see KenedoView::getView()
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * Returns the KenedoView subclass for displaying a list of records
	 * @return ConfigboxViewAdminCalculations
	 * @see KenedoView::getView()
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincalculations');
	}

	/**
	 * Returns the KenedoView subclass for editing the record
	 * @return ConfigboxViewAdmincalculation
	 * @see KenedoView::getView()
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincalculation');
	}

}
