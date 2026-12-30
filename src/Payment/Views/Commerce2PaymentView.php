<?php

namespace Rovexo\CbxCore\Payment\Views;

use Commerce2PaymentProvider;
use Commerce2PaymentProviderRegistry;
use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxBuyerType;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Settings;
use ConfigboxLinePrices;
use ConfigboxPermissionHelper;
use ConfigboxPrices;
use ConfigboxStepAddresses;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Views\Commerce2PaymentView as ConfigboxViewCommerce2Payment;

use function array_filter;
use function count;
use function in_array;
use function is_array;
use function json_decode;
use function method_exists;
use function preg_replace;
use function round;
use function strpos;
use function strtoupper;
use function substr;

/**
 * ConfigboxViewCommerce2Payment — the payment bridge. Rendered for a buyer whose chosen provider needs an
 * on-page step: embedded card fields (Stripe Payment Element), a 3DS / challenge window, a wallet sheet, or a
 * scripted redirect. The provider supplies client assets (scripts + a JSON config) and a per-attempt client
 * payload (e.g. a client_secret); this view mounts them and the provider's JS drives the confirmation, then
 * navigates to the return URL.
 *
 * Offline / plain-redirect providers never reach this view (the checkout handles those directly).
 */
#[LegacyName('ConfigboxViewCommerce2Payment')]
class Commerce2PaymentView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2payment';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2payment';

	/** @var int */
	public $partyId;
	/** @var object the frozen order */
	public $order;
	/** @var object[] the order's lines; none where the reader must not see the store's prices per line */
	public $lines = array();
	/** @var array[] the order's tax per rate, see $lines */
	public $taxesByRate = array();
	/**
	 * @var bool "Your order" shows the prices without tax, as the checkout does: the customer group's B2B mode and the
	 *           buyer type the order was placed with (ConfigboxPrices::groupShowsNet()). With tax for a private person.
	 */
	public $showNetPrices = false;
	/** @var object the enabled provider row */
	public $providerRow;
	/** @var Commerce2PaymentProvider */
	public $provider;
	/** @var array client assets {scripts, config} */
	public $clientAssets = array();
	/** @var array|null the latest attempt's client payload (client_secret, next-action, …) */
	public $clientPayload;
	/**
	 * @var string What the page's script does: element (the client confirms) | tokenize (a token goes to the server) |
	 *             stripe (Payment Element) | klarna (Klarna's widget) | paypal (PayPal's button and card fields) |
	 *             form (the provider's own part and script, see $formPart) | poll or anything else (no card, wait for the
	 *             provider)
	 */
	public $flow = '';
	/**
	 * @var string Flow "form": the template part with the provider's fields, from its client assets (config.part; the
	 *             script is config.module, an AMD module with init(paymentPage)). '' for the page's own card fields
	 */
	public $formPart = '';
	/** @var array[] Flow "form": the methods to choose from, {id, title, image}, where the provider offers several */
	public $methods = array();
	/** @var bool A card is entered on this page */
	public $showCardForm = false;
	/** @var bool The page has a form with "Pay": a card's, or a provider's widget that is no card form */
	public $showPayForm = false;
	/** @var bool A wallet pays with a button of its own (config.isWallet): no card is entered, the page has no "Pay" */
	public $isWallet = false;
	/** @var string The heading of that form: "Card details", or the payment method's name */
	public $formTitle = '';
	/** @var bool The card fields are the provider's own, so the card's data never passes through this page */
	public $providerDrawsFields = false;
	/** @var bool Payments are simulated with the provider's settings: the page tells the test card numbers */
	public $isTestMode = false;
	/** @var int */
	public $orderId;
	/** @var string */
	public $returnUrl;
	/** @var string Back to where the customer came from: the checkout for an order that waits for this payment, else the order */
	public $cancelUrl;
	/** @var string The heading of what is paid: "Your order" while the order waits for its payment (it has no number yet), else "Order O-000123" */
	public $orderTitle = '';
	/** @var string The words of the way back: "Back to checkout" while the order waits for this payment, else "Back to your order" */
	public $cancelLabel = '';
	/** @var string AJAX confirm endpoint (client posts token/intent id) */
	public $urlConfirm;
	/** @var string AJAX status-poll endpoint */
	public $urlStatus;
	/**
	 * @var array The order's billing address as payment providers name it ({name, email, phone, address: {line1, line2,
	 *            city, postal_code, state, country}}), for the provider's fields to start with - Stripe would guess the
	 *            country from the IP address. Empty values are left out. @see getBillingDetails()
	 */
	public $billingDetails = array();

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_PAYMENT_BRIDGE_TITLE');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The grid and the order's summary are the checkout's
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/payment.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2payment::initBridge';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-payment-bridge-view';
		return $classes;
	}

	function prepareTemplateVars() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());
		ConfigboxStepAddresses::describePage($this->getPageTitle());

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');
		// One's own order that waits for this payment included (ConfigboxCommerce2Provisional)
		$this->order = $orderModel->getPayableOrderForParty($orderId, $this->partyId);
		if (!$this->order) {
			throw new KenedoNotFoundException(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'), 404);
		}

		// The customer of a sales partner pays this amount but does not see the store's prices to the partner
		if (ConfigboxLinePrices::viewerOf($this->order, $this->partyId) !== ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			$this->lines = $orderModel->getOrderLines($orderId);
			$this->taxesByRate = Commerce2QuoteService::getTaxesByRate('order', (int) $orderId);
		}
		$this->showNetPrices = ConfigboxPrices::groupShowsNet(ConfigboxPermissionHelper::canGetB2BMode(), ConfigboxBuyerType::forDocument($this->order)->type);

		$this->provider = Commerce2PaymentProviderRegistry::getProvider($this->order->payment_provider_key);
		if (!$this->provider) {
			throw new Exception(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = '".$db->getEscaped($this->order->payment_provider_key)."' AND `published` = 1 ORDER BY `id` LIMIT 1");
		$this->providerRow = $db->loadObject();
		$settings = $this->providerRow ? Commerce2PaymentService::settingsOf($this->providerRow) : new KStorage(array());

		$this->clientAssets = $this->provider->getClientAssets($settings);
		if (!is_array($this->clientAssets)) {
			$this->clientAssets = array();
		}
		// The provider works in a window of its own and answers this page: under "same-origin" (Joomla's default) the
		// browser cuts the window off, and neither a payment nor a closed window is ever heard of
		if (!empty($this->clientAssets['opensWindow'])) {
			KenedoPlatform::p()->setResponseHeader('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
		}
		// Asked for, because a store's own provider may implement the interface without the base class
		$this->isTestMode = method_exists($this->provider, 'isTestMode') && $this->provider->isTestMode($settings);

		// The latest attempt's client payload was stashed on the ledger row's raw_response at start (providers
		// that need a bridge write it there); read it back for the client to mount.
		$db->setQuery("SELECT `raw_response` FROM `#__cbx_payment`
			WHERE `order_id` = ".(int) $orderId." ORDER BY `id` DESC LIMIT 1");
		$raw = $db->loadResult();
		$decoded = $raw ? json_decode((string) $raw, true) : null;
		$this->clientPayload = (is_array($decoded) && isset($decoded['clientPayload'])) ? $decoded['clientPayload'] : null;

		// From the provider's config, else from the attempt; a Stripe client secret speaks for itself
		$this->flow = (string) (($this->clientAssets['config']['flow'] ?? '') ?: ($this->clientPayload['flow'] ?? '') ?: (isset($this->clientPayload['clientSecret']) ? 'stripe' : ''));
		// Back from the provider with the payment under way (the controller's handleReturn): wait for its word, no form
		if (KRequest::getInt('waiting') === 1 && Commerce2PaymentService::hasOpenAttempt($this->order)) {
			$this->flow = 'poll';
		}
		$this->isWallet = ($this->flow === 'form' && (!empty($this->clientAssets['config']['isWallet']) || !empty($this->clientPayload['isWallet'])));
		$this->showCardForm = $this->isWallet === false && in_array($this->flow, array('element', 'tokenize', 'stripe', 'form', 'paypal', 'postfinance'), true);
		$this->showPayForm = ($this->showCardForm || $this->isWallet || $this->flow === 'klarna');
		$this->providerDrawsFields = in_array($this->flow, array('stripe', 'form', 'paypal', 'postfinance', 'klarna'), true);
		$this->formPart = ($this->flow === 'form') ? preg_replace('/[^a-z0-9_]/', '', (string) ($this->clientAssets['config']['part'] ?? '')) : '';
		$this->methods = (array) ($this->clientPayload['methods'] ?? array());
		$this->formTitle = $this->getFormTitle();

		$this->billingDetails = $this->getBillingDetails();

		$this->orderId = (int) $orderId;
		$this->returnUrl = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=handleReturn&order_id='.(int) $orderId, false);
		$provisional = ConfigboxCommerce2Provisional::isProvisional($this->order);
		$this->cancelUrl = $provisional
			? KLink::getRoute(ConfigboxCommerce2Provisional::cancelLink($this->order), false)
			: KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $orderId), false);
		$this->cancelLabel = $provisional ? KText::_('COMMERCE2_PAYMENT_BACK_TO_CHECKOUT', 'Back to checkout') : KText::_('COMMERCE2_PAYMENT_BRIDGE_CANCEL');
		$this->orderTitle = $provisional ? KText::_('COMMERCE2_PAYMENT_YOUR_ORDER', 'Your order') : KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $this->order->order_number);
		$this->urlConfirm = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=confirm&order_id='.(int) $orderId.'&output_mode=view_only', false);
		$this->urlStatus  = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=status&order_id='.(int) $orderId.'&output_mode=view_only', false);
	}

	/**
	 * @param object $line One of $this->lines
	 * @return float What "Your order" shows for the line: its net, or with its tax ($this->showNetPrices)
	 */
	public function getLineAmount($line) {
		return $this->showNetPrices ? (float) $line->line_total_net : (float) $line->line_total_net + (float) $line->tax_amount;
	}

	/**
	 * @return float The lines before the order's discount, as "Your order" shows them (see getLineAmount())
	 */
	public function getSubtotal() {
		if ($this->showNetPrices) {
			return (float) $this->order->total_net + (float) $this->order->total_discount;
		}
		$sum = 0.0;
		foreach ($this->lines as $line) {
			$sum += $this->getLineAmount($line);
		}
		return $sum;
	}

	/**
	 * @return float The order's discount as "Your order" shows it: net, or with the tax it takes off (the lines with
	 *               tax less the order's total). 0 for an order without one.
	 */
	public function getDiscount() {
		if ((float) $this->order->total_discount == 0.0) {
			return 0.0;
		}
		return $this->showNetPrices ? (float) $this->order->total_discount : round($this->getSubtotal() - (float) $this->order->total_gross, 4);
	}

	/**
	 * @param array $tax One of $this->taxesByRate
	 * @return string "VAT 19%" under a net total, "incl. 19 % VAT" with prices that include it - as in the checkout
	 */
	public function getTaxLineLabel($tax) {
		return Commerce2QuoteService::taxLineLabel($tax, $this->showNetPrices);
	}

	/**
	 * @return string The heading of the form: what is entered here, or the payment method's name where nothing is
	 */
	protected function getFormTitle() {

		// The provider's own frame lists its methods (PostFinance, Nexi: config.listsMethods): not only a card
		if ($this->flow === 'postfinance' || !empty($this->clientAssets['config']['listsMethods'])) {
			return KText::_('COMMERCE2_CHECKOUT_STEP_PAYMENT');
		}
		// A provider's own part names its form (TWINT: no card)
		if ($this->flow === 'form' && !empty($this->clientAssets['config']['formTitle'])) {
			return (string) $this->clientAssets['config']['formTitle'];
		}
		if (count($this->methods) > 1) {
			return KText::_('COMMERCE2_PAYMENT_METHODS_TITLE', 'How would you like to pay?');
		}
		if ($this->showCardForm) {
			return KText::_('COMMERCE2_PAYMENT_CARD_FORM_TITLE', 'Card details');
		}

		return KenedoModel::getModel('ConfigboxModelPaymentProvider')->getTitleForKey($this->order->payment_provider_key) ?: $this->provider->getTitle();
	}

	/**
	 * The order's frozen billing address as payment providers name it. A store changes it with the observer event
	 * onCbxPaymentBillingDetails(&$details, $order), or in the browser with the `cbx:stripe-options` event.
	 *
	 * @return array
	 */
	protected function getBillingDetails() {

		$snapshot = json_decode((string) ($this->order->billing_address_snapshot ?? ''), true);
		if (!is_array($snapshot)) {
			return array();
		}

		$subdivision = (string) ($snapshot['subdivision_code'] ?? '');
		$address = array_filter(array(
			'line1'       => (string) ($snapshot['line1'] ?? ''),
			'line2'       => (string) ($snapshot['line2'] ?? ''),
			'city'        => (string) ($snapshot['city'] ?? ''),
			'postal_code' => (string) ($snapshot['postal_code'] ?? ''),
			// ISO 3166-2 (US-CA): the providers want the part after the country
			'state'       => (strpos($subdivision, '-') !== false) ? substr($subdivision, strpos($subdivision, '-') + 1) : $subdivision,
			'country'     => strtoupper((string) ($snapshot['country_code'] ?? '')),
		), 'strlen');

		$details = array_filter(array(
			'name'    => (string) ($snapshot['recipient_name'] ?? ''),
			'email'   => (string) ($snapshot['email'] ?? ''),
			'phone'   => (string) ($snapshot['phone'] ?? ''),
			'address' => $address,
		));

		// A store changes or empties what the provider's fields start with
		KenedoObserver::triggerEvent('onCbxPaymentBillingDetails', array(&$details, $this->order));

		return $details;
	}

}
