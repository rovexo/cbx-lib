<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\ShippersModel as ConfigboxModelShippers;
use Rovexo\CbxCore\Sales\Views\Admin\ShippersView as ConfigboxViewAdminshippers;

#[LegacyName('ConfigboxViewAdminshippers')]
class ShippersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshippers';

	public $component = 'com_configbox';
	public $controllerName = 'adminshippers';

	/**
	 * @return ConfigboxModelShippers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippers');
	}

	function getPageTitle() {
		return KText::_('Shippers');
	}

}
