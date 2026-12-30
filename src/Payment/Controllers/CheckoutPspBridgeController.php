<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Controllers\CheckoutPspBridgeController as ConfigboxControllerCheckoutpspbridge;
use Rovexo\CbxCore\Payment\Views\CheckoutPspBridgeView as ConfigboxViewCheckoutpspbridge;

#[LegacyName('ConfigboxControllerCheckoutpspbridge')]
class CheckoutPspBridgeController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutpspbridge';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCheckoutpspbridge
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCheckoutpspbridge');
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
		KenedoView::getView('ConfigboxViewCheckoutpspbridge')->display();
	}
}