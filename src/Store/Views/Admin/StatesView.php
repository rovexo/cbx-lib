<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\StatesModel as ConfigboxModelStates;
use Rovexo\CbxCore\Store\Views\Admin\StatesView as ConfigboxViewAdminstates;

#[LegacyName('ConfigboxViewAdminstates')]
class StatesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminstates';

	public $component = 'com_configbox';
	public $controllerName = 'adminstates';

	/**
	 * @return ConfigboxModelStates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStates');
	}

	function getPageTitle() {
		return KText::_('States');
	}

}
