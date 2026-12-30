<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use ConfigboxOrderData;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\RecordView as ConfigboxViewRecord;

use function number_format;

#[LegacyName('ConfigboxViewRecord')]
class RecordView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'record';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxOrderData $orderRecord Order record holding everything about an order
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $orderRecord;

	/**
	 * @var string[] HTML for each position, to be used in modals
	 */
	public $positionHtml;

	/**
	 * @var bool[] Per position id: whether the line gets a Details link and modal
	 */
	public $positionHasDetails = array();

	/**
	 * @var boolean $showProductDetails Indicates if product details (the selections) should be shown
	 */
	public $showProductDetails;

	/**
	 * @var boolean $hideSkus Indicates if the SKUs should be hidden (or shown) in the selections
	 */
	public $hideSkus;

	/**
	 * @var bool|null Whether each position shows its configuration code - setting 'show_configuration_code'.
	 * null: not prepared (the mails and the invoice render the template without prepareTemplateVars()),
	 * the template then reads the setting itself.
	 */
	public $showConfigurationCode = null;

	/**
	 * @var string $showIn Can be 'quotation', 'emailNotification', 'confirmation', 'shopmanager'
	 */
	public $showIn;

	/**
	 * @var bool $showChangeLinks Indicate if change links should be shown for shipping and payment method
	 */
	public $showChangeLinks = false;

	/**
	 * @var array Array holding selected metadata about the order, useful for tracking
	 */
	public $orderMetaData = array();

	/**
	 * @return ConfigboxModelOrderrecord
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelOrderrecord');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/orderrecord::initOrderRecord';
		return $calls;
	}

	function prepareTemplateVars() {
		
		if (empty($this->orderRecord)) {
			$orderModel = $this->getDefaultModel();
			$orderId = $orderModel->getId();
			$this->orderRecord = $orderModel->getOrderRecord($orderId);
			$this->showProductDetails = true;
			$this->hideSkus = true;
		}

		if (empty($this->orderRecord)) {
			// The visitor's session names no order, or one that is not there any more
			throw new KenedoNotFoundException('There is no order to show.', 404);
		}

		$this->hideSkus = (CbSettings::getInstance()->get('sku_in_order_record') == '0');
		$this->showConfigurationCode = (CbSettings::getInstance()->get('show_configuration_code') == '1');
		$inAdmin = (!empty($this->showIn) && $this->showIn == 'shopmanager');

		// Which lines get a Details link and modal: one with selections or a description - and in the
		// admin also one with only a picture, since the modal shows that too.
		$this->positionHasDetails = array();
		foreach ($this->orderRecord->positions as $position) {
			$this->positionHasDetails[$position->id] = !empty($this->showProductDetails)
				&& ($position->productDescription || $position->configuration || ($inAdmin && !empty($position->product_image)));
		}

		foreach($this->orderRecord->positions as $position) {
			$view = KenedoView::getView('ConfigboxViewPosition');
			$view->setOrder($this->orderRecord);
			$view->setPositionId($position->id);
			$view->setDisplayPurpose('popup');
			$view->setInAdmin($inAdmin);
			$this->positionHtml[$position->id] = $view->getHtml();
		}

		$orderGrandTotalNet = $this->orderRecord->totalNet;
        $orderGrandTotalTax = $this->orderRecord->totalTax;
        $orderGrandTotalGross = $this->orderRecord->totalGross;

		if ($this->orderRecord->delivery !== NULL) {
            $orderGrandTotalNet += $this->orderRecord->delivery->priceNet;
            $orderGrandTotalTax += $this->orderRecord->delivery->priceTax;
            $orderGrandTotalGross += $this->orderRecord->delivery->priceGross;
        }

        if ($this->orderRecord->payment !== NULL) {
            $orderGrandTotalNet += $this->orderRecord->payment->priceNet;
            $orderGrandTotalTax += $this->orderRecord->payment->priceTax;
            $orderGrandTotalGross += $this->orderRecord->payment->priceGross;
        }

		// Prepare order metadata for tracking code to read
		$this->orderMetaData = array(

			'orderId' => $this->orderRecord->id,
			'cartId' => $this->orderRecord->cart_id,
			'userId' => $this->orderRecord->user_id,

			'currencyCode'=> $this->orderRecord->currency->code,

			'orderGrandTotalNet' => $orderGrandTotalNet,
			'orderGrandTotalTax' => $orderGrandTotalTax,
			'orderGrandTotalGross' => $orderGrandTotalGross,

			'deliveryNet' => ($this->orderRecord->delivery !== NULL) ? $this->orderRecord->delivery->priceNet : 0,
			'deliveryTax' => ($this->orderRecord->delivery !== NULL) ? $this->orderRecord->delivery->priceTax : 0,
			'deliveryGross' => ($this->orderRecord->delivery !== NULL) ? $this->orderRecord->delivery->priceGross : 0,

			'paymentNet' => ($this->orderRecord->payment !== NULL) ? $this->orderRecord->payment->priceNet : 0,
			'paymentTax' => ($this->orderRecord->payment !== NULL) ? $this->orderRecord->payment->priceTax : 0,
			'paymentGross' => ($this->orderRecord->payment !== NULL) ? $this->orderRecord->payment->priceGross : 0,

			'positions' => array(),

		);

		foreach($this->orderRecord->positions as $position) {

			$this->orderMetaData['positions'][] = array(

				'positionId' => $position->id,
				'quantity' => $position->quantity,

				'productId' => $position->product_id,
				'productSku' => $position->product_sku,
				'productTitle' => $position->productTitle,

				'pricePerItemNet' => number_format($position->totalReducedNet / $position->quantity, '2', '.', ''),
				'pricePerItemTax' => number_format($position->totalReducedTax / $position->quantity, '2', '.', ''),
				'pricePerItemGross' => number_format($position->totalReducedGross / $position->quantity, '2', '.', ''),

			);

		}

	}
	
}