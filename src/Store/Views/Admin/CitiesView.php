<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\CitiesModel as ConfigboxModelCities;
use Rovexo\CbxCore\Store\Views\Admin\CitiesView as ConfigboxViewAdmincities;

#[LegacyName('ConfigboxViewAdmincities')]
class CitiesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincities';

	public $component = 'com_configbox';
	public $controllerName = 'admincities';

	/**
	 * @return ConfigboxModelCities
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCities');
	}

	function getPageTitle() {
		return KText::_('Cities');
	}

}