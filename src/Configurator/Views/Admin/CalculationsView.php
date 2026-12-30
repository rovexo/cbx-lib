<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Exception;
use Rovexo\CbxCore\Configurator\Models\CalculationsModel as ConfigboxModelCalculations;
use Rovexo\CbxCore\Configurator\Views\Admin\CalculationsView as ConfigboxViewAdmincalculations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdmincalculations')]
class CalculationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalculations';

	public $component = 'com_configbox';
	public $controllerName = 'admincalculations';

	/**
	 * @return ConfigboxModelCalculations
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalculations');
	}

	function getPageTitle() {
		return KText::_('Calculations');
	}

}