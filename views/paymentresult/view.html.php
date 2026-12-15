<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewPaymentresult extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'paymentresult';

	/**
	 * @var ConfigboxOrderData $orderRecord
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $orderRecord;

	/**
	 * @var object $shopData Store information (see backend: Store information)
	 * @see ConfigboxModelShopData::getShopdata
	 */
	public $shopData;

	/**
	 * @var boolean $showContinueButton Indicates if there should be a continue button
	 */
	public $showContinueButton;

	/**
	 * @var string $urlContinueShopping URL for 'Continue Shopping' links. Depends on ConfigBox setting in section 'Checkout'
	 */
	public $urlContinueShopping;

	/**
	 * @var string $linkToOrder Complete URL to the order details page
	 * @see ConfigboxViewUserorder
	 */
	public $linkToOrder;

	/**
	 * @var string $linkToCustomerProfile Complete URL to the customer profile page
	 * @see ConfigboxViewUser
	 */
	public $linkToCustomerProfile;

	/**
	 * Listing is chosen in setting 'continue_list_id'.
	 * @var string $linkToDefaultProductList Complete URL to the customer product list page
	 * @see ConfigboxViewProductlist
	 */
	public $linkToDefaultProductList;

	/**
	 * @var object
	 */
	public $shopdata;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/** @var object|null The latest #__configbox_payments row for this order (new subsystem) */
	public $payment = null;

	/** @var array Structured bank-transfer instructions persisted at begin(), or [] */
	public $instructions = array();

	/** @var string Swiss QR code SVG rendered from the persisted payload, or '' */
	public $qrSvg = '';

	/** @var array Onsite client config persisted at begin(), or [] */
	public $clientConfig = array();

	/** @var string AMD module id of the provider's onsite page JS, or '' (docs §11) */
	public $clientModuleId = '';

	/** @var string Nonce-gated return URL — where the onsite module's confirmation resolves */
	public $onsiteReturnUrl = '';

	/** @var string The REAL outcome word (thank-you|payment-pending|payment-failed), '' for legacy orders */
	public $outcome = '';

	/** @var int Which attempt this is — the count of ledger rows for the order */
	public $attempt = 0;

	/** @var string The cart route — where the failed page sends the customer to resume the checkout */
	public $backToCheckoutUrl = '';

	/** @var bool Whether the pending page should poll for async settlement (docs §15) */
	public $pollEnabled = false;

	/** @var string The status task's URL for the polling JS */
	public $statusUrl = '';

	/**
	 * The onsite mount is driven by configbox/paymentResult, which requires the provider's client
	 * module on demand.
	 *
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/paymentResult::initOnce';
		return $calls;
	}

	/**
	 * @var array|null The fire-once GA4-style purchase payload — non-null EXACTLY ONCE per order,
	 *                 and only when its payment settled. @see ConfigboxPaymentOrderBinding
	 */
	public $purchaseData = null;

	function display() {

		$this->prepareTemplateVars();

		// New subsystem: the state-aware page (thank-you / pending / instructions / failed).
		if ($this->payment) {
			$this->renderView('payments');
			return;
		}

		// Legacy connector result pages keep working untouched.
		if ($this->orderRecord->payment->connector_name) {
			$connectorFolder = ConfigboxPspHelper::getPspConnectorFolder($this->orderRecord->payment->connector_name);

			if (file_exists($connectorFolder.'/result.php' )) {
				include($connectorFolder.'/result.php');
				return;
			}
		}

		$this->renderView('default');
	}

	function prepareTemplateVars() {
		
		$orderModel 	= KenedoModel::getModel('ConfigboxModelOrderrecord');

		$orderId 		= $orderModel->getId();
		$orderRecord 	= $orderModel->getOrderRecord($orderId);
		$shopData 		= ConfigboxStoreHelper::getStoreRecord($orderRecord->store_id);

		$listId = CbSettings::getInstance()->get('continue_list_id');
		if ($listId) {
			$this->showContinueButton = true;
			$this->urlContinueShopping = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.intval($listId));
		}
		else {
			$this->showContinueButton = false;
			$this->urlContinueShopping = '';
		}

		$this->linkToOrder = KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.$orderRecord->id);
		$this->linkToDefaultProductList = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.CbSettings::getInstance()->get('continue_list_id'));
		$this->linkToCustomerProfile = KLink::getRoute('index.php?option=com_configbox&view=user');
		$this->user = $orderRecord->orderAddress;
		$this->orderRecord = $orderRecord;
		$this->shopdata = $this->shopData = $shopData;
		$this->total = $orderRecord->payableAmount;

		$this->placeOrderPermitted = ConfigboxPermissionHelper::isPermittedAction('placeOrder', $orderRecord);

		// The order's latest payment in the new subsystem, if it has one.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT * FROM `#__configbox_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('id' => (int) $orderRecord->id));
		$this->payment = $db->loadObject();

		if ($this->payment) {
			$meta = json_decode((string) $this->payment->meta, true) ?: array();
			$this->instructions = isset($meta['instructions']) ? $meta['instructions'] : array();
			$this->clientConfig = isset($meta['clientConfig']) ? $meta['clientConfig'] : array();

			// The onsite flow's page JS: the provider names its AMD module, we hand it the return
			// URL — where confirmation RESOLVES, whatever the module's SDK claims (docs §11).
			$provider = null;
			try {
				$provider = ConfigboxPaymentRegistry::getProvider($this->payment->provider);
				$this->clientModuleId = $provider->getClientModuleId();
			}
			catch (Exception $e) {
				$this->clientModuleId = ''; // provider gone from the codebase; the page still tells the state
			}
			$this->onsiteReturnUrl = ConfigboxPaymentService::returnUrlFor($this->payment);

			// The post-payment journey (docs §15): the REAL outcome, canonical over whatever the
			// URL claimed — a bookmarked /thank-you/ for an unpaid order redirects to the truth,
			// so a funnel goal on /thank-you/ only ever counts settled money.
			$this->outcome = ConfigboxPaymentUrls::outcomeForState($this->payment->state);
			$requested = KRequest::getString('outcome', '');
			if ($requested !== $this->outcome) {
				KenedoPlatform::p()->redirect(ConfigboxPaymentUrls::resultUrl($orderRecord->id, $this->outcome));
				return;
			}

			$db->setPreparedQuery(
				"SELECT COUNT(*) FROM `#__configbox_payments` WHERE `order_id` = :id",
				array('id' => (int) $orderRecord->id));
			$this->attempt = (int) $db->loadResult();

			$this->backToCheckoutUrl = KLink::getRoute('index.php?option=com_configbox&view=cart', false);

			// The Swiss QR image, from the persisted payload — presentation only, rendered fresh
			// per visit; when the renderer is unavailable the text payment part stands alone.
			if (($this->instructions['kind'] ?? '') === 'swissqrbill'
				&& !empty($this->instructions['qrPayload'])
				&& class_exists('ConfigboxPaymentProviderSwissqrbill')) {
				$this->qrSvg = ConfigboxPaymentProviderSwissqrbill::renderQrSvg($this->instructions['qrPayload']);
			}

			// Poll only when something OTHER than the customer can settle this payment — the
			// pending page then forwards itself to /thank-you/ when the webhook lands.
			$this->pollEnabled = ($this->outcome === 'payment-pending' && $provider
				&& ($provider->supportsWebhook() || $provider->supportsPolling())
				&& empty($this->clientConfig));
			$this->statusUrl = ConfigboxPaymentUrls::absolute(
				'index.php?option=com_configbox&controller=paymentgateway&task=status&output_mode=view_only&order_id='.(int) $orderRecord->id);

			// Fire-once purchase data (docs §6): non-null only when settled AND never emitted before.
			$this->purchaseData = ConfigboxPaymentOrderBinding::claimPurchaseTrackingData($orderRecord->id);
		}

	}
	
}