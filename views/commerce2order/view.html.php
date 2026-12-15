<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Order — storefront order detail, which doubles as the checkout confirmation /
 * thank-you page. Reads the FROZEN snapshot rows (order + lines + per-line config) directly; nothing is
 * recomputed. The order is loaded ownership-scoped, so this view doubles as an authorization check (an
 * order the party does not own resolves to null → thrown).
 *
 * Mirror of ConfigboxViewCommerce2Quote (orders are terminal, so there is no accept action). When reached
 * straight after placing an order (?placed=1) it shows a celebratory confirmation header.
 */
class ConfigboxViewCommerce2Order extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2order';

	/** @var int */
	public $partyId;
	/** @var object the frozen order row */
	public $order;
	/** @var object[] frozen line rows */
	public $lines = array();
	/** @var array[] the order's tax per frozen rate (Commerce2QuoteService::getTaxesByRate) */
	public $taxesByRate = array();
	/** @var array[] line_id => frozen config rows */
	public $configsByLine = array();
	/** @var array|null decoded billing snapshot */
	public $billingSnapshot;
	/** @var array|null decoded shipping snapshot */
	public $shippingSnapshot;
	/** @var string[] status key => localized label */
	public $statusLabels = array();
	/** @var bool whether we just placed this order (show the thank-you header) */
	public $justPlaced = false;
	/** @var bool whether the order is paid */
	public $isPaid = false;
	/** @var string|null offline payment instructions to show (bank transfer), from the latest payment attempt */
	public $paymentInstructionsHtml = null;

	/** @var string The host shop's number of the order, '' where the order is ConfigBox's own */
	public $hostOrderRef = '';
	/** @var array|null What the host shop charges: shippingNet, shippingTitle, taxOnTop, grandTotal (null: as the order says) */
	public $hostCharges = null;

	public $urlBackToList;

	/** @var string Where "Back" leads (ConfigboxCommerce2Partner::getBackUrl) */
	public $urlBack = '';

	/** @var bool The viewer works for a sales partner: the page belongs to the partner area */
	public $isInPartnerArea = false;

	/** @var string The order confirmation as a PDF */
	public $urlPdf = '';
	public $urlContinueShopping;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_STORE_ORDER_TITLE');
	}

	/** Reuse the checkout stylesheet — the order/confirmation styling shares its token palette + components. */
	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		return $urls;
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-order-detail-view';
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

		// Ownership-scoped fetch; null when the party is neither author nor customer → not authorized.
		$this->order = $orderModel->getOrderForParty($orderId, $this->partyId);
		if (!$this->order) {
			throw new Exception(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'));
		}

		$this->lines = $orderModel->getOrderLines($orderId);
		$this->taxesByRate = Commerce2QuoteService::getTaxesByRate('order', (int) $orderId);
		$lineIds = array();
		foreach ($this->lines as $line) {
			$lineIds[] = (int) $line->id;
		}
		$this->configsByLine = $orderModel->getOrderLineConfigs($lineIds);

		// The customer of a sales partner reads the partner's prices, not the store's price to the partner
		// (ConfigboxLinePrices).
		if (ConfigboxLinePrices::viewerOf($this->order, $this->partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			$priced = ConfigboxLinePrices::customerPricedRows($this->order, $this->lines, $this->configsByLine);
			$this->order = $priced['doc'];
			$this->lines = array_values($priced['lines']);
			$this->taxesByRate = $priced['taxesByRate'];
			$this->configsByLine = $priced['configsByLine'];
		}

		// An order the host shop placed (Magento) has the shop's number and its shipping charge on top.
		$this->hostOrderRef = ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $orderId);
		$charges = ConfigboxStorefrontCommerceHelper::hostOrderCharges(array($this->order), array($this->order->id => $this->hostOrderRef), $this->partyId);
		$this->hostCharges = isset($charges[$this->order->id]) ? $charges[$this->order->id] : null;

		// Frozen address snapshots are stored as JSON on the order row (no property; read via the row).
		$this->billingSnapshot = $this->decodeSnapshot(isset($this->order->billing_address_snapshot) ? $this->order->billing_address_snapshot : null);
		$this->shippingSnapshot = $this->decodeSnapshot(isset($this->order->shipping_address_snapshot) ? $this->order->shipping_address_snapshot : null);

		$this->statusLabels = ConfigboxCommerceEnums::orderStatus();
		$this->justPlaced = (KRequest::getInt('placed') === 1);
		$this->isPaid = ((int) $this->order->paid === 1);

		// Offline payment instructions (bank transfer) from the latest payment attempt, shown while unpaid.
		if (!$this->isPaid) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `raw_response` FROM `#__cbx_payment` WHERE `order_id` = ".(int) $orderId." ORDER BY `id` DESC LIMIT 1");
			$raw = $db->loadResult();
			$decoded = $raw ? json_decode((string) $raw, true) : null;
			if (is_array($decoded) && !empty($decoded['instructionsHtml'])) {
				$this->paymentInstructionsHtml = $decoded['instructionsHtml'];
			}
		}

		// The list an order is found in: the partner area's orders for somebody of a sales partner,
		// the customer area's orders for everybody else.
		$this->isInPartnerArea = ConfigboxCommerce2Partner::isCurrentUserInArea();
		$this->urlBackToList = $this->isInPartnerArea
			? KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('orders'), false)
			: KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false);

		// Back: where the person came from inside the partner area, otherwise that list. Straight
		// after placing the order the page before was the checkout - never a place to go back to.
		$this->urlBack = $this->justPlaced ? $this->urlBackToList : ConfigboxCommerce2Partner::getBackUrl('order_'.(int) $orderId, $this->urlBackToList);

		$this->urlContinueShopping = ConfigboxCommerce2Partner::getProductListUrl();
		if ($this->isInPartnerArea == false || $this->urlContinueShopping === '') {
			$this->urlContinueShopping = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		}

		$this->urlPdf = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, 'pdf'), false);
	}

	/**
	 * Decode a frozen JSON address snapshot to an assoc array (or null).
	 *
	 * @param string|null $json
	 * @return array|null
	 */
	protected function decodeSnapshot($json) {
		if (empty($json)) {
			return null;
		}
		$decoded = json_decode($json, true);
		return is_array($decoded) ? $decoded : null;
	}

}
