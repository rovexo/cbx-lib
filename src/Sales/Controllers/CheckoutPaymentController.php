<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\CheckoutPaymentController as ConfigboxControllerCheckoutpayment;
use Rovexo\CbxCore\Sales\Views\CheckoutPaymentView as ConfigboxViewCheckoutpayment;

#[LegacyName('ConfigboxControllerCheckoutpayment')]
class CheckoutPaymentController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutpayment';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCheckoutpayment
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCheckoutpayment');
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
		KenedoView::getView('ConfigboxViewCheckoutpayment')->display();
	}
}