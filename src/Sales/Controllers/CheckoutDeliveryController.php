<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\CheckoutDeliveryController as ConfigboxControllerCheckoutdelivery;
use Rovexo\CbxCore\Sales\Views\CheckoutDeliveryView as ConfigboxViewCheckoutdelivery;

#[LegacyName('ConfigboxControllerCheckoutdelivery')]
class CheckoutDeliveryController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutdelivery';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCheckoutdelivery
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCheckoutdelivery');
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
		KenedoView::getView('ConfigboxViewCheckoutdelivery')->display();
	}
}