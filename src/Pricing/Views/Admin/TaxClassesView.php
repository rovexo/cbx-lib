<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Models\TaxClassesModel as ConfigboxModelTaxClasses;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxClassesView as ConfigboxViewAdmintaxclasses;

#[LegacyName('ConfigboxViewAdmintaxclasses')]
class TaxClassesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxclasses';

	public $component = 'com_configbox';
	public $controllerName = 'admintaxclasses';

	/**
	 * @return ConfigboxModelTaxClasses
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxClasses');
	}

	function getPageTitle() {
		return KText::_('Tax Classes');
	}

}