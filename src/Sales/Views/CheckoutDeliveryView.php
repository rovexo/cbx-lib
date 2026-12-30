<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxPrices;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\CheckoutDeliveryView as ConfigboxViewCheckoutdelivery;

#[LegacyName('ConfigboxViewCheckoutdelivery')]
class CheckoutDeliveryView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutdelivery';

	public $component = 'com_configbox';
	public $controllerName = 'checkoutdelivery';

	/**
	 * @var object[] $options Array of delivery methods to choose from
	 */
	public $options;

	/**
	 * @var string $mode 'b2b' or 'b2c'. Comes from group data
	 */
	public $mode;

	/**
	 * @var boolean $optionsHavePricing Indicates if any methods have a price, may be helpful for layouting.
	 */
	public $optionsHavePricing;

	/**
	 * @var int $selected Selected option ID
	 */
	public $selected;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
		
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$orderRecord) {
			throw new KenedoNotFoundException('The visitor is not in the middle of an order.', 404);
		}

		$this->mode = ConfigboxPrices::groupShowsNet($orderRecord->groupData->b2b_mode) ? 'b2b' : 'b2c';

		$shippingOptions = $orderModel->getOrderRecordDeliveryOptions($orderRecord);
		$selected = $orderRecord->delivery_id;
		
		if (empty($selected)) {
			$selected = (isset($shippingOptions[0]->id)) ? $shippingOptions[0]->id : 0;
		}
		
		$optionsHavePricing = false;
		foreach ($shippingOptions as $option) {
			if ($option->priceNet) {
				$optionsHavePricing = true;
			}
		}

		$this->optionsHavePricing = $optionsHavePricing;
		$this->selected = $selected;
		$this->options = $shippingOptions;
		
	}

}