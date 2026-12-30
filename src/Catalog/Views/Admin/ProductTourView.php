<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Views\Admin\ProductTourView as ConfigboxViewAdminproducttour;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewAdminproducttour')]
class ProductTourView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducttour';

	public $component = 'com_configbox';
	public $controllerName = '';

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/productTour::initAdminProductTour';
		return $calls;
	}

	function prepareTemplateVars() {

	}
	
}