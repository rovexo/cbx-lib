<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use ConfigboxTaxReport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Pricing\Controllers\Admin\TaxExemptionsController as ConfigboxControllerAdmintaxexemptions;
use Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel as ConfigboxModelTaxExemptions;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxExemptionsView as ConfigboxViewAdmintaxexemptions;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxExemptionView as ConfigboxViewAdmintaxexemption;

#[LegacyName('ConfigboxControllerAdmintaxexemptions')]
class TaxExemptionsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxexemptions';

	/**
	 * Refused where ConfigBox offers no tax figures (ConfigboxTaxReport::isOffered(), not on Magento 2) - the menu
	 * leaves the screen out there, and a link or bookmark does not open it either.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return static::isOfferedHere() && parent::isAuthorized($task);
	}

	/**
	 * Not where ConfigBox offers no tax figures (TaxFigures::isOffered(): not on Magento 2).
	 *
	 * @return bool
	 */
	public static function isOfferedHere() {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Pricing\Tax\TaxFigures::class)->isOffered();
	}

	/**
	 * @return ConfigboxModelTaxExemptions
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxExemptions');
	}

	/**
	 * @return ConfigboxViewAdmintaxexemptions
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmintaxexemptions
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmintaxexemptions');
	}

	/**
	 * @return ConfigboxViewAdmintaxexemption
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmintaxexemption');
	}

}
