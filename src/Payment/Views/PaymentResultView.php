<?php

namespace Rovexo\CbxCore\Payment\Views;

use CbSettings;
use ConfigboxOrderData;
use ConfigboxPaymentOrderBinding;
use ConfigboxPaymentProviderSwissqrbill;
use ConfigboxPaymentRegistry;
use ConfigboxPaymentService;
use ConfigboxPaymentState;
use ConfigboxPaymentUrls;
use ConfigboxPermissionHelper;
use ConfigboxPspHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxStoreHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use ObserverNotifications;
use Rovexo\CbxCore\Catalog\Views\ProductListView as ConfigboxViewProductlist;
use Rovexo\CbxCore\Customer\Views\UserView as ConfigboxViewUser;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Views\PaymentResultView as ConfigboxViewPaymentresult;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\UserOrderView as ConfigboxViewUserorder;
use Rovexo\CbxCore\Store\Models\ShopDataModel as ConfigboxModelShopData;

use function array_filter;
use function class_exists;
use function file_exists;
use function in_array;
use function json_decode;
use function strtoupper;
use function trim;

#[LegacyName('ConfigboxViewPaymentresult')]
class PaymentResultView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'paymentresult';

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
	 * @var ConfigboxUserData $user The order's address: the customer as the order keeps them
	 * @see ConfigboxUserHelper::getOrderAddress
	 */
	public $user;

	/**
	 * @var float $total The amount the customer has to pay for the order
	 */
	public $total;

	/**
	 * @var boolean $placeOrderPermitted Indicates if the customer may place the order
	 * @see ConfigboxPermissionHelper::isPermittedAction
	 */
	public $placeOrderPermitted;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/** @var object|null The latest #__cbx_classic_payments row for this order (new subsystem) */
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

	/** @var string The payment's amount, formatted in its currency */
	public $amountText = '';

	/** @var bool The amount that arrived is not the order's: the payment failed, but money was taken */
	public $amountIsWrong = false;

	/** @var bool The provider itself said that the payment failed, so nothing was charged */
	public $noMoneyTaken = false;

	/** @var bool The store sends the customer an e-mail when an order is paid (Settings, Notifications) */
	public $customerGetsPaidMail = false;

	/** @var bool The card fields are the provider's own, so the card's data never passes through this page */
	public $providerDrawsFields = false;

	/** @var string[] Texts for the onsite client module (its hooks.texts) */
	public $onsiteTexts = array();

	/**
	 * @var array The order's billing address as payment providers name it ({name, email, phone, address: {line1,
	 *            line2, city, postal_code, state, country}}), for the onsite module's fields to start with (its
	 *            hooks.billingDetails). @see getBillingDetails()
	 */
	public $billingDetails = array();

	/** @var string The cart route — where the failed page sends the customer to resume the checkout */
	public $backToCheckoutUrl = '';

	/** @var bool Whether the pending page should poll for async settlement (docs §15) */
	public $pollEnabled = false;

	/** @var string The status task's URL for the polling JS */
	public $statusUrl = '';

	/**
	 * What the page says about the order's payment - its heading and the browser's title.
	 *
	 * @return string
	 */
	function getPageTitle() {

		if (!$this->payment) {
			return KText::_('PAYMENTS_RESULT_THANKS_TITLE', 'Thank you for your order');
		}

		$state = $this->payment->state;

		if ($state === ConfigboxPaymentState::SETTLED) {
			return KText::_('PAYMENTS_RESULT_PAID_TITLE', 'Thank you, your payment has arrived');
		}
		if ($state === ConfigboxPaymentState::PENDING && !empty($this->instructions)) {
			return KText::_('PAYMENTS_RESULT_THANKS_TITLE', 'Thank you for your order');
		}
		if ($state === ConfigboxPaymentState::PENDING && !empty($this->clientConfig)) {
			return KText::_('PAYMENTS_RESULT_ONSITE_TITLE');
		}
		if ($state === ConfigboxPaymentState::REFUNDED) {
			return KText::_('PAYMENTS_RESULT_REFUNDED_TITLE', 'Your payment was refunded');
		}
		if ($this->amountIsWrong) {
			return KText::_('PAYMENTS_RESULT_CHECK_TITLE', 'We need to check your payment');
		}
		if (in_array($state, array(ConfigboxPaymentState::FAILED, ConfigboxPaymentState::CANCELED, ConfigboxPaymentState::EXPIRED), true)) {
			return KText::_('PAYMENTS_RESULT_NOT_COMPLETED_TITLE');
		}
		return KText::_('PAYMENTS_RESULT_PENDING_TITLE');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/payment.css';
		return $urls;
	}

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
		// Where the host has the product pages (Magento) no list is chosen: the link goes to the shop's start page.
		if ($listId || KenedoPlatform::p()->hostOwnsProductPages()) {
			$this->showContinueButton = true;
			$this->urlContinueShopping = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId);
		}
		else {
			$this->showContinueButton = false;
			$this->urlContinueShopping = '';
		}

		$this->linkToOrder = KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.$orderRecord->id);
		$this->linkToDefaultProductList = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId);
		$this->linkToCustomerProfile = KLink::getRoute('index.php?option=com_configbox&view=user');
		$this->user = $orderRecord->orderAddress;
		$this->orderRecord = $orderRecord;
		$this->shopdata = $this->shopData = $shopData;
		$this->total = $orderRecord->payableAmount;

		$this->placeOrderPermitted = ConfigboxPermissionHelper::isPermittedAction('placeOrder', $orderRecord);

		// The order's latest payment in the new subsystem, if it has one.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT * FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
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
				"SELECT COUNT(*) FROM `#__cbx_classic_payments` WHERE `order_id` = :id",
				array('id' => (int) $orderRecord->id));
			$this->attempt = (int) $db->loadResult();

			$this->amountText = cbdocprice(ConfigboxPaymentUrls::toMajor($this->payment->amount_minor, $this->payment->currency), $this->payment->currency);
			$this->amountIsWrong = ($this->payment->state === ConfigboxPaymentState::FAILED
				&& (int) $orderRecord->status === ConfigboxPaymentOrderBinding::STATUS_INCORRECT_AMOUNT);
			$this->noMoneyTaken = ($this->amountIsWrong === false && $this->isFailureFromProvider());
			$this->customerGetsPaidMail = $this->sendsPaidMail();

			if ($this->clientConfig) {
				// DemoPay stands in for a provider, with fields of our own
				$this->providerDrawsFields = ($this->clientModuleId !== '' && $this->payment->provider !== 'demopay');
				$this->onsiteTexts = $this->getOnsiteTexts();
				$this->billingDetails = $this->getBillingDetails();
			}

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

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());

	}

	/**
	 * "Failed" may also be staff's doing (the back office, an assistant), and "canceled" is what the customer's own
	 * way back says: only the provider's report, or a payment that never began, tells that no money was taken.
	 *
	 * @return bool
	 */
	protected function isFailureFromProvider() {

		if ($this->payment->state !== ConfigboxPaymentState::FAILED) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `actor` FROM `#__cbx_classic_payment_events`
				WHERE `payment_id` = :id AND `type` = 'state' AND `new_state` = :state ORDER BY `id` DESC LIMIT 1",
			array('id' => (int) $this->payment->id, 'state' => ConfigboxPaymentState::FAILED));
		return in_array($db->loadResult(), array('checkout', 'return', 'webhook', 'poll'), true);

	}

	/**
	 * @return bool If the store's notifications include one to the customer for a paid order
	 * @see ObserverNotifications
	 */
	protected function sendsPaidMail() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT COUNT(*) FROM `#__cbx_notifications` WHERE `statuscode` = :status AND `send_customer` = 1",
			array('status' => ConfigboxPaymentOrderBinding::STATUS_PAID));
		return ((int) $db->loadResult() > 0);
	}

	/**
	 * The order's billing address as payment providers name it. A store changes it with the observer event
	 * onCbxPaymentBillingDetails(&$details, $order), or in the browser with the `cbx:stripe-options` event.
	 *
	 * @return array
	 */
	protected function getBillingDetails() {

		$address = $this->orderRecord->orderAddress;
		if (!$address) {
			return array();
		}

		$name = trim((string) ($address->billing_first_name ?? '').' '.(string) ($address->billing_last_name ?? ''));

		$details = array_filter(array(
			'name'    => $name,
			'email'   => (string) ($address->billing_email ?? ''),
			'phone'   => (string) ($address->billing_phone ?? ''),
			'address' => array_filter(array(
				'line1'       => (string) ($address->billing_address_line_1 ?? ''),
				'line2'       => (string) ($address->billing_address_line_2 ?? ''),
				'city'        => (string) ($address->billing_city ?? ''),
				'postal_code' => (string) ($address->billing_postal_code ?? ''),
				'state'       => (string) ($address->billing_state_code ?? ''),
				'country'     => strtoupper((string) ($address->billing_country_2_code ?? '')),
			), 'strlen'),
		));

		// A store changes or empties what the provider's fields start with
		KenedoObserver::triggerEvent('onCbxPaymentBillingDetails', array(&$details, $this->orderRecord));

		return $details;
	}

	/** @return string[] */
	protected function getOnsiteTexts() {
		return array(
			'pay'           => KText::sprintf('COMMERCE2_PAYMENT_CARD_PAY_AMOUNT', $this->amountText),
			'paying'        => KText::_('COMMERCE2_PAYMENT_CARD_PROCESSING'),
			'number'        => KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'),
			'numberInvalid' => KText::_('COMMERCE2_PAYMENT_CARD_NUMBER_INVALID'),
			'expiry'        => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'),
			'expiryHint'    => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_HINT', 'MM/YY'),
			'expiryInvalid' => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_INVALID', 'Enter month and year, for example 08/29.'),
			'expiryPast'    => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_PAST', 'This date has passed.'),
			'cvc'           => KText::_('COMMERCE2_PAYMENT_CARD_CVC'),
			'cvcInvalid'    => KText::_('COMMERCE2_PAYMENT_CARD_CVC_INVALID', 'Enter the 3 or 4 digits of the security code.'),
			'notStarted'    => KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TITLE', 'The payment could not be started.').' '.KText::_('COMMERCE2_PAYMENT_NOT_STARTED_TEXT', 'No money was taken. Try again later or contact us.'),
		);
	}
	
}