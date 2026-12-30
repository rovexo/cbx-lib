<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\TaxExemptionsModel as ConfigboxModelTaxExemptions;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxExemptionView as ConfigboxViewAdmintaxexemption;

#[LegacyName('ConfigboxViewAdmintaxexemption')]
class TaxExemptionView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxexemption';

	public $component = 'com_configbox';
	public $controllerName = 'admintaxexemptions';

	/**
	 * @return ConfigboxModelTaxExemptions
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxExemptions');
	}

	function getPageTitle() {
		return KText::_('TAX_EXEMPTION_TITLE', 'Tax exemption');
	}

}
