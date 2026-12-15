<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Payment — the payment bridge. Rendered for a buyer whose chosen provider needs an
 * on-page step: embedded card fields (Stripe Payment Element), a 3DS / challenge window, a wallet sheet, or a
 * scripted redirect. The provider supplies client assets (scripts + a JSON config) and a per-attempt client
 * payload (e.g. a client_secret); this view mounts them and the provider's JS drives the confirmation, then
 * navigates to the return URL.
 *
 * Offline / plain-redirect providers never reach this view (the checkout handles those directly).
 */
class ConfigboxViewCommerce2Payment extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2payment';

	/** @var int */
	public $partyId;
	/** @var object the frozen order */
	public $order;
	/** @var object the enabled provider row */
	public $providerRow;
	/** @var Commerce2PaymentProvider */
	public $provider;
	/** @var array client assets {scripts, config} */
	public $clientAssets = array();
	/** @var array|null the latest attempt's client payload (client_secret, next-action, …) */
	public $clientPayload;
	/** @var int */
	public $orderId;
	/** @var string */
	public $returnUrl;
	/** @var string */
	public $cancelUrl;
	/** @var string AJAX confirm endpoint (client posts token/intent id) */
	public $urlConfirm;
	/** @var string AJAX status-poll endpoint */
	public $urlStatus;

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_PAYMENT_BRIDGE_TITLE');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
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
		$classes[] = 'commerce2-checkout-view'; // reuse the checkout palette/components
		return $classes;
	}

	function prepareTemplateVars() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$this->partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');
		$this->order = $orderModel->getOrderForParty($orderId, $this->partyId);
		if (!$this->order) {
			throw new Exception(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'));
		}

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

		// The latest attempt's client payload was stashed on the ledger row's raw_response at start (providers
		// that need a bridge write it there); read it back for the client to mount.
		$db->setQuery("SELECT `raw_response` FROM `#__cbx_payment`
			WHERE `order_id` = ".(int) $orderId." ORDER BY `id` DESC LIMIT 1");
		$raw = $db->loadResult();
		$decoded = $raw ? json_decode((string) $raw, true) : null;
		$this->clientPayload = (is_array($decoded) && isset($decoded['clientPayload'])) ? $decoded['clientPayload'] : null;

		$this->orderId = (int) $orderId;
		$this->returnUrl = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=handleReturn&order_id='.(int) $orderId, false);
		$this->cancelUrl = KLink::getRoute('index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $orderId, false);
		$this->urlConfirm = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=confirm&order_id='.(int) $orderId.'&output_mode=view_only', false);
		$this->urlStatus  = KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=status&order_id='.(int) $orderId.'&output_mode=view_only', false);
	}

}
