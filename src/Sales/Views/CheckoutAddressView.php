<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxOrderData;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\CheckoutAddressView as ConfigboxViewCheckoutaddress;

#[LegacyName('ConfigboxViewCheckoutaddress')]
class CheckoutAddressView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutaddress';

	public $component = 'com_configbox';
	public $controllerName = 'checkoutaddress';

	/**
	 * Holds all information about the order
	 * @var ConfigboxOrderData $orderRecord
	 * @see ConfigboxModelOrderrecord::getOrderREcord
	 */
	public $orderRecord;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$this->orderRecord = $orderModel->getOrderRecord($orderId);
	}

	function display() {
		$this->prepareTemplateVars();
		if (!$this->orderRecord) {
			$this->renderView('notfound');
		}
		else {
			$this->renderView('default');
		}
	}
}