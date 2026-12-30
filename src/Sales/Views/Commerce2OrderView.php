<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxCommerce2AreaPage;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxCommerceInvoice;
use ConfigboxEInvoice;
use ConfigboxGuestAccount;
use ConfigboxLegalAcceptance;
use ConfigboxLinePrices;
use ConfigboxOrderRefund;
use ConfigboxPermissionHelper;
use ConfigboxSelectionList;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxUpdateHelper;
use ConfigboxWithdrawal;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Customer\Views\Commerce2PasswordNoticeView as ConfigboxViewCommerce2Passwordnotice;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Delivery\DeliveryLines;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Delivery\DeliveryTexts;
use Rovexo\CbxCore\Sales\Views\Commerce2OrderView as ConfigboxViewCommerce2Order;

use function array_values;
use function count;
use function gmdate;
use function in_array;
use function is_array;
use function json_decode;
use function sprintf;
use function trim;

/**
 * ConfigboxViewCommerce2Order — storefront order detail, which doubles as the checkout confirmation /
 * thank-you page. Reads the FROZEN snapshot rows (order + lines + per-line config) directly; nothing is
 * recomputed. The order is loaded ownership-scoped, so this view doubles as an authorization check (an
 * order the party does not own resolves to null → thrown).
 *
 * Mirror of ConfigboxViewCommerce2Quote (orders are terminal, so there is no accept action). When reached
 * straight after placing an order (?placed=1) it shows a celebratory confirmation header.
 */
#[LegacyName('ConfigboxViewCommerce2Order')]
class Commerce2OrderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2order';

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

	/**
	 * @var string The withdrawal section (part 'withdrawal', ConfigboxWithdrawal): offered (the button), confirming (the
	 *             confirmation step, ?withdraw=1), done (withdrawn - when and the confirmation), closed (a consumer's order
	 *             that cannot be withdrawn from any more, with the reason), '' for no section (a business order, the store
	 *             does not offer it, a cancelled order)
	 */
	public $withdrawalState = '';
	/** @var object|null The declaration (#__cbx_order_withdrawal) once withdrawn */
	public $withdrawal = null;
	/** @var string Why it cannot be withdrawn from (state closed) */
	public $withdrawalBlocker = '';
	/** @var string Until when it can be withdrawn from, in words; '' while the period has not started */
	public $withdrawalDeadlineText = '';
	/** @var string[] The lines made to the customer's specification - not part of a withdrawal */
	public $withdrawalExcludedTitles = array();
	/** @var string What happens after a withdrawal (ConfigboxWithdrawal::getAfterHtml()), HTML - part 'withdrawalafter' */
/** @var bool[] line id => true for the lines made to the customer's specification, on a consumer's order (the badge) */
	public $madeToSpecLineIds = array();
	/** @var DeliveryOption|null The order's delivery method as it was frozen (its delivery line), null for an order without one */
	public $delivery = null;
	/** @var int The id of the order's delivery line, 0 for none */
	public $deliveryLineId = 0;
	/** @var bool Whether the order was taken without a delivery method and the store tells the delivery cost later (part 'delivery') */
	public $deliveryLater = false;
	/** @var \Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment[] The order's parcels (part 'tracking') */
	public $shipments = array();
	/** @var \Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment|null The one the part 'trackingparcel' draws */
	public $shipment = null;
	/** @var int Its place among the parcels, from 1 */
	public $shipmentPosition = 0;
	/** @var string The store's page "Delivery information" for an order that carries a delivery (part 'deliveryinfolink'), '' for none */
	public $urlDeliveryInfo = '';
	/** @var string Where that link stands: 'documents' (beside "Invoice (PDF)"), 'delivery' (in the card "Delivery", for an order without documents), '' for none */
	public $deliveryInfoPlace = '';
	/** @var string The words under the delivery line: the carrier and how long it takes, or where to pick up */
	public $deliveryFacts = '';
	/** @var string The heading of the address the order goes to: "Shipping address", or "Pick-up at" for a pick-up */
	public $shippingAddressLabel = '';
		public $withdrawalAfterHtml = '';

	/** @var array[] What goes back with a withdrawal (the confirmation step): each array('title', 'quantity', 'priceHtml') */
	public $withdrawalReturnLines = array();
	/** @var string Why it is closed, for its look: period (the period ended - the button shows disabled), made_to_spec, refunded (refunded in full - the reason only), other */
	public $withdrawalClosedKind = '';
	/** @var string The store's withdrawal policy page, '' where it wrote none */
	public $urlWithdrawalPolicy = '';
	/** @var string The button's address: this page with the confirmation step */
	public $urlWithdrawStart = '';
	/** @var string The confirmation step's Cancel: this page */
	public $urlWithdrawCancel = '';
	/** @var bool The page right after the withdrawal was sent (withdrawal_sent=1): the card offers "Back to the order" */
	public $withdrawalJustSent = false;
	/** @var string Where the confirmation step posts (commerce2order::withdraw) */
	public $urlWithdrawPost = '';

	public $urlBackToList;

	/** @var string Where "Back" leads (ConfigboxCommerce2Partner::getBackUrl) */
	public $urlBack = '';

	/** @var bool The viewer works for a sales partner: the page belongs to the partner area */
	public $isInPartnerArea = false;

	/** @var string The order confirmation as a PDF */
	public $urlPdf = '';

	/**
	 * @var array|null What part `documents` lists: invoice (number, date, urlPdf, urlXml ('' when the store does not
	 * offer the e-invoice to customers), formatLabel), refundState (ConfigboxOrderRefund::getState()), refunds (each
	 * date, amount, note, lines, urlCreditNote ('' without one)). Null when there is nothing to show.
	 */
	public $documents;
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
		$calls[] = 'configbox/disclosure::initOnce';
		$calls[] = 'configbox/legalpages::initBusyForms';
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
		$this->prepareDelivery();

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

		// Offline payment instructions (bank transfer) from the latest payment attempt, shown while unpaid. A cancelled
		// order has nothing to pay any more.
		if (!$this->isPaid && (string) $this->order->status !== 'cancelled') {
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
		$this->documents = $this->getDocuments((int) $orderId);
		// The link "Delivery information" (prepareDelivery()): beside "Invoice (PDF)", or in the card "Delivery"
		if ($this->urlDeliveryInfo !== '') {
			$this->deliveryInfoPlace = $this->hasDocumentButtons() ? 'documents' : 'delivery';
		}

		$this->prepareWithdrawalVars();
	}

	/**
	 * The order's delivery method, where it has one (its delivery line - Rovexo\CbxCore\Sales\Delivery): the part
	 * 'delivery' beside the addresses, the words under the line "Delivery: ...", and "Pick-up at" for a pick-up.
	 */
	protected function prepareDelivery() {

		$this->delivery = null;
		$this->deliveryLineId = 0;

		$deliveryLines = Cbx::get(DeliveryLines::class);
		foreach ((array) $this->lines as $line) {
			if ($deliveryLines->isDeliveryLine($line)) {
				$this->delivery = $deliveryLines->fromLine(new \Rovexo\CbxCore\Framework\Data\Row(get_object_vars($line)));
				$this->deliveryLineId = (int) $line->id;
				break;
			}
		}

		// No method fitted the address and the store took the order: the cost follows
		$this->deliveryLater = !$this->delivery && $deliveryLines->isCostToldLater($this->order);

		$this->shipments = Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrder((int) $this->order->id);

		$texts = Cbx::get(DeliveryTexts::class);
		$this->deliveryFacts = $this->delivery ? $texts->getFactsLine($this->delivery) : '';
		$this->shippingAddressLabel = $texts->getPlaceLabel($this->delivery, KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS'));

		// "Delivery information": the store's own page, for an order that carries a delivery
		$this->urlDeliveryInfo = '';
		$this->deliveryInfoPlace = '';
		if ($this->delivery || $this->deliveryLater) {
			$pageUrls = ConfigboxLegalAcceptance::getPageUrls();
			$this->urlDeliveryInfo = isset($pageUrls['deliveryinfo']) ? (string) $pageUrls['deliveryinfo'] : '';
		}
	}

	/**
	 * @return bool Whether the card "Documents" shows buttons (an invoice, a credit note): part 'documents'
	 */
	public function hasDocumentButtons() {

		if (!$this->documents) {
			return false;
		}
		if ($this->documents['invoice']) {
			return true;
		}
		foreach ($this->documents['refunds'] as $refund) {
			if ($refund['urlCreditNote'] !== '') {
				return true;
			}
		}

		return false;
	}

	/**
	 * The withdrawal section's state and texts (part 'withdrawal'). A store changes who may withdraw with the events of
	 * ConfigboxWithdrawal.
	 */
	protected function prepareWithdrawalVars() {

		$order = $this->order;
		$this->withdrawal = ConfigboxWithdrawal::getForOrder((int) $order->id);

		$this->urlWithdrawCancel = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $order->id), false);
		$this->urlWithdrawStart = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $order->id, '', array('withdraw' => 1)), false).'#commerce2-withdrawal';
		$this->urlWithdrawPost = KLink::getRoute('index.php?option=com_configbox&controller=commerce2order&task=withdraw&order_id='.(int) $order->id, false);

		$pageUrls = ConfigboxLegalAcceptance::getPageUrls();
		$this->urlWithdrawalPolicy = isset($pageUrls['withdrawal']) ? $pageUrls['withdrawal'] : '';

		$frozen = array();
		foreach ((array) $this->lines as $frozenLine) {
			$frozen[(int) $frozenLine->id] = $frozenLine;
		}
		$consumer = ConfigboxWithdrawal::isConsumerOrder($order);
		foreach (ConfigboxWithdrawal::getLines((int) $order->id) as $line) {
			if ($line->made_to_spec) {
				if ($consumer) {
					$this->madeToSpecLineIds[(int) $line->id] = true;
				}
				if (!in_array($line->title, $this->withdrawalExcludedTitles, true)) {
					$this->withdrawalExcludedTitles[] = $line->title;
				}
				continue;
			}
			$gross = isset($frozen[(int) $line->id]) ? (float) $frozen[(int) $line->id]->line_total_net + (float) $frozen[(int) $line->id]->tax_amount : null;
			$this->withdrawalReturnLines[] = array(
				'title'     => (string) $line->title,
				'quantity'  => (int) $line->quantity,
				'priceHtml' => ($gross === null) ? '' : cbdocprice($gross, $order),
			);
		}

		// An unpaid order has nothing to refund: its own wording (ConfigboxWithdrawal::getAfterHtml())
		$this->withdrawalAfterHtml = ConfigboxWithdrawal::getAfterHtml($order);

		if ($this->withdrawal) {
			$this->withdrawalState = 'done';
			$this->withdrawalJustSent = (KRequest::getInt('withdrawal_sent') === 1);
			return;
		}

		if (!ConfigboxWithdrawal::isEnabled() || (int) $order->awaiting_payment === 1 || (string) $order->status === 'cancelled' || !ConfigboxWithdrawal::isConsumerOrder($order)) {
			$this->withdrawalState = '';
			return;
		}

		$this->withdrawalBlocker = ConfigboxWithdrawal::getBlocker($order);
		$deadline = ConfigboxWithdrawal::getDeadline($order);
		if ($this->withdrawalBlocker !== '') {
			$this->withdrawalState = 'closed';
			if (ConfigboxWithdrawal::isRefundedInFull($order)) {
				$this->withdrawalClosedKind = 'refunded';
			}
			elseif (!$this->withdrawalReturnLines) {
				$this->withdrawalClosedKind = 'made_to_spec';
			}
			elseif ($deadline !== '' && gmdate('Y-m-d H:i:s') > $deadline) {
				$this->withdrawalClosedKind = 'period';
				$this->withdrawalBlocker = sprintf(KText::_('WITHDRAWAL_PERIOD_ENDED_ON', 'The withdrawal period ended on %s.'), KenedoTimeHelper::getFormatted($deadline, 'date'));
			}
			else {
				$this->withdrawalClosedKind = 'other';
			}
			return;
		}

		$this->withdrawalDeadlineText = ($deadline !== '')
			? sprintf(KText::_('WITHDRAWAL_UNTIL_SHORT', 'You can withdraw until %s.'), KenedoTimeHelper::getFormatted($deadline, 'date'))
			: sprintf(KText::_('WITHDRAWAL_UNTIL_AFTER_DELIVERY', 'You can withdraw from this contract until %d days after delivery.'), ConfigboxWithdrawal::getPeriodDays());

		$this->withdrawalState = (KRequest::getInt('withdraw') === 1) ? 'confirming' : 'offered';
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
		if (count($items) === 0) {
			return '';
		}
		return ConfigboxSelectionList::renderLineDetails($items, array(
			// "Your configuration (7 selections)", as in the checkout's review
			'heading' => sprintf(KText::_('CHECKOUT_LINE_CONFIGURATION', 'Your configuration (%s selections)'), count($items)),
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


	/**
	 * The order's invoice and refunds for part `documents`.
	 *
	 * @param int $orderId
	 * @return array|null
	 */
	protected function getDocuments($orderId) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			return null;
		}

		$out = array('invoice' => null, 'refundState' => ConfigboxOrderRefund::getState($orderId), 'refunds' => array());

		$invoice = ConfigboxCommerceInvoice::getForOrder($orderId);
		if ($invoice) {
			$format = !empty($invoice->einvoice_format) ? ConfigboxEInvoice::getFormat((string) $invoice->einvoice_format) : ConfigboxEInvoice::getActiveFormat();
			$out['invoice'] = array(
				'number' => (string) $invoice->invoice_number,
				'date' => (string) $invoice->issued_at,
				'urlPdf' => KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, 'invoice'), false),
				'urlXml' => ConfigboxEInvoice::offersCustomerDownload($format) ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, 'einvoice'), false) : '',
				'formatLabel' => $format ? $format->getLabel() : '',
				'formatShort' => $format ? $format->getShortLabel() : '',
			);
		}

		$titles = array();
		foreach (ConfigboxOrderRefund::getRefundableLines($orderId) as $line) {
			$titles[$line->lineId] = $line->title;
		}

		foreach (ConfigboxOrderRefund::getForOrder($orderId) as $refund) {
			$lines = array();
			foreach ($refund->lines as $line) {
				$lines[] = sprintf('%s × %d', isset($titles[(int) $line->line_id]) ? $titles[(int) $line->line_id] : '', (int) $line->quantity);
			}
			$out['refunds'][] = array(
				'id' => (int) $refund->id,
				'date' => (string) $refund->refunded_on,
				'amount' => (float) $refund->amount,
				'currency' => (string) $refund->currency,
				'note' => (string) $refund->note,
				'lines' => $lines,
				'urlCreditNote' => !empty($refund->credit_note_file)
					? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, 'credit-note', array('refund_id' => (int) $refund->id)), false) : '',
				'creditNoteName' => (string) $refund->credit_note_name,
			);
		}

		return ($out['invoice'] || $out['refunds']) ? $out : null;
	}

}
