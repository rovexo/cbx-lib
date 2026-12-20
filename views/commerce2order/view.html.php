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

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	/** "Order O-000123" */
	function getDocumentTitleText() {
		return trim($this->getPageTitle().' '.($this->order->order_number ?? ''));
	}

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

	/**
	 * @var array[] line id => the line's selections as the reader reads them (ConfigboxSelectionList::resolveLineConfigs())
	 */
	public $selectionsByLine = array();

	/**
	 * @var bool Whether the selections may name their prices at all on this page (each line then asks
	 *           ConfigboxSelectionList::linePricesShown() too)
	 */
	public $selectionPricesShown = false;

	/** @var array|null decoded billing snapshot */
	public $billingSnapshot;
	/** @var array|null decoded shipping snapshot */
	public $shippingSnapshot;
	/** @var string[] status key => localized label */
	public $statusLabels = array();
	/** @var bool whether we just placed this order (show the thank-you header); the first time the page is opened only */
	public $justPlaced = false;
	/** @var string with the thank-you header: the order's number, and where its confirmation goes */
	public $receivedText = '';
	/** @var string with the thank-you header of a visitor's order: that their account was made (ConfigboxGuestAccount::takeNotice()) */
	public $accountNotice = '';
	/** @var string the menu of the area the page is in (ConfigboxCommerce2AreaPage::getMenuHtml()) */
	public $areaMenuHtml = '';
	/** @var string the way to a first password (ConfigboxViewCommerce2Passwordnotice), '' for who has one */
	public $passwordNoticeHtml = '';
	/** @var bool whether the order is paid */
	public $isPaid = false;
	/** @var string|null offline payment instructions to show (bank transfer), from the latest payment attempt */
	public $paymentInstructionsHtml = null;
	/**
	 * @var string How the unpaid order is paid where the method showed no details of its own: one sentence of the
	 *             method's (Commerce2PaymentProvider getPaymentNote(), "You will receive an invoice..."), '' for none.
	 *             Read when the page is shown, so a changed text holds for orders that exist.
	 */
	public $paymentNote = '';

	/** @var string Who approved the order (a company approver released it), '' where nobody had to */
	public $approvedBy = '';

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

	/** The storefront's tokens and components, and the checkout's sheet - the order page is styled there too. */
	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = ConfigboxCommerce2AreaPage::getStyleSheetUrl();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/signout::initSignOut';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = ConfigboxCommerce2AreaPage::JS_INIT_CALL;
		return $calls;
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

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();

		$orderId = KRequest::getInt('order_id');
		$orderModel = KenedoModel::getModel('ConfigboxModelSalesOrder');

		// Ownership-scoped fetch; null when the party is neither author nor customer → not authorized.
		$this->order = $orderModel->getOrderForParty($orderId, $this->partyId);
		if (!$this->order) {
			// The same answer for a document that does not exist and one of somebody else
			throw new KenedoNotFoundException(KText::_('COMMERCE2_STORE_ORDER_NOT_YOURS'), 404);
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

		// A line's selections in the reader's language; their prices not to the customer of a sales partner
		// (whose prices are the partner's) and not to a group that sees no prices.
		$this->selectionsByLine = ConfigboxSelectionList::resolveLineConfigs($this->configsByLine);
		$this->selectionPricesShown = (ConfigboxLinePrices::viewerOf($this->order, $this->partyId) !== ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER && ConfigboxPermissionHelper::canSeePricing());

		// An order the host shop placed (Magento) has the shop's number and its shipping charge on top.
		$this->hostOrderRef = ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $orderId);
		$charges = ConfigboxStorefrontCommerceHelper::hostOrderCharges(array($this->order), array($this->order->id => $this->hostOrderRef), $this->partyId);
		$this->hostCharges = isset($charges[$this->order->id]) ? $charges[$this->order->id] : null;

		// Frozen address snapshots are stored as JSON on the order row (no property; read via the row).
		$this->billingSnapshot = $this->decodeSnapshot(isset($this->order->billing_address_snapshot) ? $this->order->billing_address_snapshot : null);
		$this->shippingSnapshot = $this->decodeSnapshot(isset($this->order->shipping_address_snapshot) ? $this->order->shipping_address_snapshot : null);

		// The approver who released it, as the order's PDF names them (ConfigboxStorefrontCommerce)
		if (!empty($this->order->approved_by_party_id)) {
			$approver = Commerce2QuoteService::projectParty((int) $this->order->approved_by_party_id);
			$this->approvedBy = !empty($approver['name']) ? (string) $approver['name'] : '';
		}

		$this->statusLabels = ConfigboxCommerceEnums::orderStatus();

		// The thank-you head only straight after the checkout (and its payment), which is where ?placed=1 comes
		// from. An order made by accepting a quote is reached from the quote or the orders list, without it.
		// Said once: a reload or a later visit shows the order like any other.
		$this->justPlaced = (KRequest::getInt('placed') === 1 && KSession::get('commerce2_order_thanked_'.(int) $orderId, 0) == 0);
		if ($this->justPlaced) {
			KSession::set('commerce2_order_thanked_'.(int) $orderId, 1);
			$this->receivedText = $this->getReceivedText();
		}
		$this->areaMenuHtml = ConfigboxCommerce2AreaPage::getMenuHtml('orders');
		$this->passwordNoticeHtml = ConfigboxViewCommerce2Passwordnotice::getNoticeHtml();
		$this->accountNotice = $this->justPlaced ? ConfigboxGuestAccount::takeNotice() : '';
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
			else {
				$this->paymentNote = $this->getPaymentNote();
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
	 * @return string The order's number, and the address its confirmation goes to where the store sends one
	 */
	protected function getReceivedText() {

		if (ConfigboxCommerce2OrderMail::isSilent($this->order) == false && ConfigboxCommerce2OrderMail::isEnabled(ConfigboxCommerce2OrderMail::CUSTOMER_RECEIVED)
			&& ConfigboxCommerce2OrderMail::didNotGoOut((int) $this->order->id, ConfigboxCommerce2OrderMail::CUSTOMER_RECEIVED) == false) {
			$recipient = ConfigboxCommerce2OrderMail::getCustomerRecipient($this->order);
			if ($recipient) {
				return sprintf(KText::_('COMMERCE2_STORE_ORDER_RECEIVED_MAIL', 'Your order number is %1$s. A confirmation is on its way to %2$s.'), $this->order->order_number, $recipient['email']);
			}
		}

		return sprintf(KText::_('COMMERCE2_STORE_ORDER_RECEIVED_NUMBER', 'Your order number is %s.'), $this->order->order_number);
	}

	/**
	 * The sentence of the order's payment method on how it is paid (Commerce2PaymentProvider getPaymentNote()).
	 *
	 * @return string '' where the method has none or is gone
	 */
	protected function getPaymentNote() {
		return Commerce2PaymentService::getPaymentNote($this->order);
	}

	/**
	 * A line's selections: the one-line summary and "Your Selections" (ConfigboxSelectionList::renderLineDetails(),
	 * view selectionlist, template line).
	 *
	 * @param object $line
	 * @return string HTML
	 */
	function getLineSelectionsHtml($line) {
		$items = isset($this->selectionsByLine[$line->id]) ? $this->selectionsByLine[$line->id] : array();
		$code = (!empty($line->configuration_code) && CbSettings::getInstance()->get('show_configuration_code') == '1') ? (string) $line->configuration_code : '';
		// A line without selections still names its code
		if (count($items) === 0) {
			return ($code === '') ? '' : '<div class="cb-hint commerce2-line-code">'.KText::_('COMMERCE2_PDF_CONFIGURATION_CODE', 'Configuration code').': '.hsc($code).'</div>';
		}
		return ConfigboxSelectionList::renderLineDetails($items, array(
			'configurationCode' => $code,
			'showPrices' => ConfigboxSelectionList::linePricesShown($line, $this->selectionPricesShown),
			'doc' => $this->order,
			'listClass' => 'commerce2-line-config',
		));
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
