<?php

namespace Rovexo\CbxCore\Payment\Views;

use ConfigboxOrderData;
use ConfigboxPaymentSecrets;
use ConfigboxPaymentUrls;
use ConfigboxPspHelper;
use ConfigboxShopData;
use ConfigboxStoreHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Payment\Controllers\IpnController as ConfigboxControllerIPN;
use Rovexo\CbxCore\Payment\Views\CheckoutPspBridgeView as ConfigboxViewCheckoutpspbridge;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;

#[LegacyName('ConfigboxViewCheckoutpspbridge')]
class CheckoutPspBridgeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkoutpspbridge';

	public $component = 'com_configbox';
	public $controllerName = 'checkoutpspbridge';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * Holds all information about the order
	 * @var ConfigboxOrderData $orderRecord
	 * @see ConfigboxModelOrderrecord::getOrderREcord
	 */
	public $orderRecord;

	/**
	 * Holds all information about the order
	 * @var ConfigboxShopData $shopData
	 * @see ConfigboxStoreHelper::getStoreRecord
	 */
	public $shopData;

	/**
	 * @var string URL to redirect the customer to when the payment was successful
	 */
	public $successUrl;

	/**
	 * @var string URL to redirect the customer to when the payment was not successful
	 */
	public $failureUrl;

	/**
	 * @var string URL to redirect the customer to when he cancels while on payment pages
	 */
	public $cancelUrl;

	/**
	 * @var string URL to send payment notification to (HTTP or HTTPS depends on setting 'secure_checkout')
	 * @see ConfigboxControllerIpn::processIpn
	 */
	public $notificationUrl;

	/**
	 * @var string $pspBridgeFilePath Path to the PSP connector's bridge template file
	 */
	public $pspBridgeFilePath;

	/**
	 * The settings the connector's bridge.php works with: the order's frozen settings (mode, merchant id)
	 * with the live payment method's credentials laid over them. The order record itself carries no
	 * credentials - read them from here, never from $this->orderRecord->payment->params.
	 *
	 * @var KStorage
	 * @see ConfigboxPaymentSecrets::getSettingsForOrder()
	 */
	public $pspSettings;

	function display() {

		$this->prepareTemplateVars();

		// Render only if we got a payment method selected
		if ($this->orderRecord->payment) {
			$this->renderView();
		}

	}

	function prepareTemplateVars() {
		
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		
		$this->orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$this->orderRecord) {
			throw new KenedoNotFoundException('The visitor is not in the middle of an order.', 404);
		}

		// Get store information
		$this->shopData = ConfigboxStoreHelper::getStoreRecord($this->orderRecord->store_id);

		if (empty($this->orderRecord->payment)) {
			return;
		}

		$this->notificationUrl = ConfigboxPaymentUrls::publicWebhookUrl(KLink::getRoute('index.php?option=com_configbox&controller=ipn&task=processipn&output_mode=view_only&Itemid=0&connector_name='.$this->orderRecord->payment->connector_name,false, true));
		$this->successUrl = KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.$this->orderRecord->id, false, true);
		$this->failureUrl = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.$this->orderRecord->cart_id, false, true);
		$this->cancelUrl = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.$this->orderRecord->cart_id, false, true);

		$this->pspBridgeFilePath = ConfigboxPspHelper::getPspConnectorFolder($this->orderRecord->payment->connector_name) . '/bridge.php';

		$this->pspSettings = ConfigboxPaymentSecrets::getSettingsForOrder($this->orderRecord);

	}
}