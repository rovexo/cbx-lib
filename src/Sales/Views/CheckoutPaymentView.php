<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxPrices;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\CheckoutPaymentView as ConfigboxViewCheckoutpayment;

use function count;

#[LegacyName('ConfigboxViewCheckoutpayment')]
class CheckoutPaymentView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutpayment';

	public $component = 'com_configbox';
	public $controllerName = 'checkoutpayment';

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

	function prepareTemplateVars(){
		
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$orderRecord) {
			throw new KenedoNotFoundException('The visitor is not in the middle of an order.', 404);
		}

		$this->mode = ConfigboxPrices::groupShowsNet($orderRecord->groupData->b2b_mode) ? 'b2b' : 'b2c';

		$this->options = $orderModel->getOrderRecordPaymentOptions($orderRecord);

		$this->selected = $orderRecord->payment_id;
		
		if (empty($this->selected)) {
			if (count($this->options)) {
				$this->selected = $this->options[0]->id;
			}
		}
		
		$this->optionsHavePricing = false;
		foreach ($this->options as &$option) {
			if ($option->basePriceNet) {
				$this->optionsHavePricing = true;
			}
		}

	}
}