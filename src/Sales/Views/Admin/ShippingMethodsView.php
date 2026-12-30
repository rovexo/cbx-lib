<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\ShippingMethodsModel as ConfigboxModelShippingMethods;
use Rovexo\CbxCore\Sales\Views\Admin\ShippingMethodsView as ConfigboxViewAdminshippingmethods;

#[LegacyName('ConfigboxViewAdminshippingmethods')]
class ShippingMethodsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminshippingmethods';

	public $component = 'com_configbox';
	public $controllerName = 'adminshippingmethods';

	/**
	 * @return ConfigboxModelShippingMethods
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippingMethods');
	}

	function getPageTitle() {
		return KText::_('Shipping Methods');
	}

}
