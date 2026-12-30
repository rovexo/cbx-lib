<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\CheckoutAddressController as ConfigboxControllerCheckoutaddress;
use Rovexo\CbxCore\Sales\Views\CheckoutAddressView as ConfigboxViewCheckoutaddress;

#[LegacyName('ConfigboxControllerCheckoutaddress')]
class CheckoutAddressController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutaddress';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCheckoutaddress
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCheckoutaddress');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		KenedoView::getView('ConfigboxViewCheckoutaddress')->display();
	}
}