<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\CountiesModel as ConfigboxModelCounties;
use Rovexo\CbxCore\Store\Views\Admin\CountiesView as ConfigboxViewAdmincounties;

#[LegacyName('ConfigboxViewAdmincounties')]
class CountiesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincounties';

	public $component = 'com_configbox';
	public $controllerName = 'admincounties';

	/**
	 * @return ConfigboxModelCounties
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCounties');
	}

	function getPageTitle() {
		return KText::_('Counties');
	}

}