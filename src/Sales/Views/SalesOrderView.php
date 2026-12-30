<?php

namespace Rovexo\CbxCore\Sales\Views;

use Rovexo\CbxCore\Access\AccessCheck;
use Commerce2CommissionService;
use Commerce2PaymentProviderRegistry;
use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxAgentAccess;
use ConfigboxAgentLogHelper;
use ConfigboxBomHelper;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxCommerceHelper;
use ConfigboxCommerceInvoice;
use ConfigboxComplianceRules;
use ConfigboxCurrencyHelper;
use ConfigboxEInvoice;
use ConfigboxLegalAcceptance;
use ConfigboxLegalTextVersions;
use ConfigboxOrderRefund;
use ConfigboxPermissionHelper;
use ConfigboxSelectionList;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxUpdateHelper;
use ConfigboxWithdrawal;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\ConfigurationCodeLineView as ConfigboxViewConfigurationcodeline;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Delivery\DeliveryLines;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrders;
use Rovexo\CbxCore\Sales\Delivery\DeliverySettings;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Models\SalesOrderModel as ConfigboxModelSalesOrder;
use Rovexo\CbxCore\Sales\Views\SalesOrderView as ConfigboxViewSalesOrder;
use Throwable;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function end;
use function implode;
use function in_array;
use function is_array;
use function substr;
use function trim;

/**
 * The back office's page of a Commerce order: the order as it was placed - who it is for, its addresses, its lines
 * with their selections, how it is paid - above the record's form. Everything shown is read from the order's frozen
 * rows; the parts are templates of their own (docs/customization/com_configbox_back_office_documents.md).
 */
#[LegacyName('ConfigboxViewSalesOrder')]
class SalesOrderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salesorder';

	/**
	 * The invoice and refund cards' forms show that they are working (configbox/adminOrders::initSalesOrderOnce).
	 *
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminbuyertype::initOnce';
		$calls[] = 'configbox/adminOrders::initSalesOrderOnce';
		$calls[] = 'configbox/adminConfigurationCode::initLinesOnce';
		return $calls;
	}

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salesorders';

	/** @var array The order's frozen materials, see ConfigboxBomHelper::getFrozenMaterialsOfCommerce2Order() */
	public $materials = array('hasLines' => false);

	/** @var bool Whether the person may see part costs and the margin */
	public $materialsShowCosts = false;

	/** @var object|null The order's row */
	public $orderRow;

	/** @var array|null The order as a document (ConfigboxStorefrontCommerceHelper::projectOrder): lines, parties, addresses */
	public $order;

	/** @var object[] line id => the frozen line row, for the prices beside the line's own */
	public $lineRows = array();

	/** @var array[] line id => the line's selections as the reader reads them (ConfigboxSelectionList::resolveLineConfigs()) */
	public $selectionsByLine = array();

	/** @var bool The order waits for its online payment: not an order yet, shown read-only (ConfigboxCommerce2Provisional) */
	public $isProvisional = false;

	/** @var array[] The AI agent that placed the order and the store's approval, empty for an order placed by hand */
	public $agentFacts = array();

	/** @var int How much the agent did on the way to the order (entries of the agent log) */
	public $agentEntries = 0;

	/** @var array discount, net, tax, taxes (per frozen rate), gross - see ConfigboxCommerceHelper::getTotalsRows() */
	public $totals = array();

	/** @var array|null What the sales partner earns on the order (Commerce2CommissionService::getEarnings) */
	public $earnings;

	/** @var string The sales partner's company, '' without one */
	public $partnerName = '';

	/** @var array[] The order's e-mails: kind, label, row (#__cbx_order_mail or null), enabled - part 'mails' */
	public $orderMails = array();

	/** @var string Where Send again posts to */
	public $urlResendMail = '';

	/**
	 * @var array|null The invoice card (part `invoice`, ConfigboxCommerceInvoice): mode, invoice (row or null), refusal
	 * (why none can be issued now), format (label of the store's e-invoice format, ''), einvoiceProblem, urlIssue,
	 * urlPdf, urlXml, urlHtml. Null for an order that waits for its payment.
	 */
	public $invoiceCard;

	/**
	 * @var array|null The refund card (part `refund`, ConfigboxOrderRefund): state, refusal (why no refund is offered,
	 * '' when one is), paid, refundable (amounts), refunds, lines (refundable), currency, urlMark, urlRemove, urlUpload, urlRemoveCreditNote, urlCreditNote (append &refund_id=), today.
	 * Null for an order that waits for its payment.
	 */
	public $refundCard;

	/** @var object|null The refund part `refund_entry` shows (set by part `refund` for each refund) */
	public $refundEntry;

	/** @var string The VAT ID check panel (ConfigboxViewAdminvatidcheck), '' for an order without a VAT ID */
	public $vatIdCheckHtml = '';

	/** @var string "Bought as" / "Requested as" (ConfigboxViewAdminbuyertype) - part buyertype */
	public $buyerTypeHtml = '';

	/**
	 * @var string How the order came about: checkout, quote, partner, agent, punchout, host, staff - see getOriginKey().
	 *             On the page as data-origin and as the badge's text.
	 */
	public $originKey = '';

	/** @var string The origin in words */
	public $originLabel = '';

	/** @var string The quote the order came from: its number, '' for none */
	public $quoteNumber = '';

	/** @var string The quote's page in the back office, '' for none */
	public $urlQuote = '';

	/** @var array[] label, text, class: who the order is for - from the order's frozen billing address first */
	public $customerFacts = array();

	/** @var array[] label, text, class: the sales partner and the commission rate frozen with the order */
	public $partnerFacts = array();

	/** @var array[] label, text, class: the order's dates and who did what */
	public $dateFacts = array();

	/** @var array[] label, text, class: the delivery method the buyer chose in the checkout (part 'delivery'); empty for an order without one */
	public $deliveryFacts = array();

	/** @var string[] The frozen billing address, a line each */
	public $billingLines = array();

	/** @var string[] The frozen delivery address, a line each */
	public $shippingLines = array();

	/** @var string The payment's state: paid, open, pending, failed, refunded - see getPaymentState() */
	public $paymentState = '';

	/** @var string The state in words */
	public $paymentStateLabel = '';

	/** @var array[] label, text, class: the way of payment, the state, date and transaction number */
	public $paymentFacts = array();

	/** @var object[] The payment attempts of the order (cbx_payment rows), oldest first */
	public $paymentAttempts = array();

	/** @var string That the same cart was ordered and paid twice, '' else (ConfigboxCommerce2Provisional::getPaidTwiceText()) */
	public $paidTwiceText = '';

	/** @var string The payment method's sentence on how the order is paid (Commerce2PaymentService::getPaymentNote) */
	public $paymentNote = '';

	/** @var string The order confirmation as a PDF, as the customer gets it ('' for a provisional order) */
	public $urlPdf = '';

	/** @var string A sales partner's order: the confirmation at the partner's prices to its customer, '' otherwise */
	public $urlPdfCustomer = '';

	/** @var object|null What the customer accepted with the order (ConfigboxLegalAcceptance::getForDocument()) - part 'legal' */
	public $legalAcceptance = null;

	/** @var object|null The customer's withdrawal from the contract (ConfigboxWithdrawal::getForOrder()) - part 'legal' */
	public $withdrawal = null;

	/** @var string[] What the withdrawal covers: "Title × 2 (€ 318.00)" per line not made to the customer's specification - part 'withdrawal' */
	public $withdrawalItems = array();

	/** @var array|null The withdrawal card's actions (part 'withdrawal'): canRecord (no withdrawal yet, a consumer's order -
	 *                  "Record a withdrawal by hand"), canChange (not a restricted manager), refundState
	 *                  (ConfigboxOrderRefund::getState()), canRefund (the refund form is on the page), today (Y-m-d),
	 *                  channels (key => label), urlRecord, urlGoodsReceived. null: no card */
	public $withdrawalCard = null;

	/** @var object[] The versions of the texts accepted, key => {label, date, url} (ConfigboxLegalAcceptance::getAcceptedVersions()) - part 'legal' */
	public $legalVersions = array();

	/** @var bool A consumer's order (ConfigboxWithdrawal::isConsumerOrder()): the withdrawal policy and the model form
	 *            were shown and attached - for a business customer they were not (part 'legal') */
	public $legalIsConsumer = true;

	/** @var string[] The titles of the order's lines made to the customer's specification */
	public $madeToSpecTitles = array();

	/**
	 * @return ConfigboxModelSalesOrder
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_ORDER');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/carriers.css';
		return $urls;
	}

	/** @var \Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment[] The order's shipments (part 'shipments') */
	public $shipments = array();

	/** @var \Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment|null The one the part 'shipment' draws */
	public $shipment = null;

	/** @var \Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrder|null The order with its parcels, in a store that ships with CBX (part 'parcels') */
	public $dispatchOrder = null;

	/** @var bool Whether something of the order can be packed now */
	public $canPack = false;

	/** @var string Address of the packing screen */
	public $urlPack = '';

	/** @var bool Whether the card "Shipments" shows: not for an order that waits for its payment, was cancelled or is picked up */
	public $showShipments = false;

	/** @var bool Whether this person may add and remove shipments */
	public $mayChangeShipments = false;

	/** @var string[] Names offered in the field "Carrier" */
	public $carrierNames = array();

	/** @var array Addresses of the card's tasks: add, remove, update */
	public $shipmentUrls = array();

	/**
	 * The card "Shipments" (Rovexo\CbxCore\Sales\Shipping\Shipments).
	 */
	protected function prepareShipments() {

		$orderId = (int) $this->record->id;
		$this->shipments = Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrder($orderId);

		$isPickup = false;
		$deliveryLines = Cbx::get(DeliveryLines::class);
		foreach ($this->lineRows as $lineRow) {
			if ($deliveryLines->isDeliveryLine($lineRow)) {
				$isPickup = $deliveryLines->fromLine(new Row(get_object_vars($lineRow)))->isPickup;
			}
		}

		$this->showShipments = !$this->isProvisional && ($this->shipments || (!$isPickup && (string) $this->orderRow->status !== 'cancelled'));
		$this->mayChangeShipments = Cbx::get(AccessCheck::class)->may('orders:manage') && !ConfigboxCommerce2ManagerScope::isRestricted();

		if ($this->mayChangeShipments && !$this->isProvisional && Cbx::get(DispatchFeatures::class)->isForCurrentUser()) {
			$this->dispatchOrder = Cbx::get(DispatchOrders::class)->find($orderId);
			$this->urlPack = KLink::getRoute('index.php?option=com_configbox&controller=admindispatch&task=pack&id='.$orderId, false);
			$this->canPack = $this->dispatchOrder && $this->dispatchOrder->isReady() && $this->dispatchOrder->getPiecesToPack() !== array();
		}

		$names = array('DHL', 'DPD', 'FedEx', 'GLS', 'UPS');
		$modules = Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules::class);
		foreach (Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts::class)->getActive() as $account) {
			$module = $modules->find($account->moduleKey);
			if ($module instanceof \Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments) {
				$names[] = $module->getTitle();
			}
		}
		$names = array_unique($names);
		natcasesort($names);
		$this->carrierNames = array_values($names);

		foreach (array('add' => 'addShipment', 'remove' => 'removeShipment', 'update' => 'updateShipments') as $key => $task) {
			$this->shipmentUrls[$key] = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task='.$task, false);
		}
	}

	protected function prepareTemplateVarsForm() {

		// An order that waits for its online payment is shown too - read-only, marked as not an order yet.
		$model = $this->getDefaultModel();
		$model->includeProvisional = true;

		try {
			parent::prepareTemplateVarsForm();
		}
		finally {
			$model->includeProvisional = false;
		}

		if (!empty($this->record->id)) {
			$this->prepareAmountsAndAgent();
			$this->prepareDocument();
			if ($this->orderRow) {
				$this->prepareShipments();
			}
			// The VAT ID check the order was taxed with (part vatidcheck)
			$this->vatIdCheckHtml = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('order', (int) $this->record->id)->getViewOutput('default');
			// Who bought / asked: a private person or a company, frozen when it was made (part buyertype)
			$this->buyerTypeHtml = KenedoView::getView('ConfigboxViewAdminbuyertype')->setDocument('order', (int) $this->record->id)->getViewOutput('default');
		}

		// The materials frozen with the order - the same section classic orders have, behind the same
		// add-on gate.
		if (!empty($this->record->id) && !$this->isProvisional && ConfigboxBomHelper::isAvailable()) {
			$this->materials = ConfigboxBomHelper::getFrozenMaterialsOfCommerce2Order((int) $this->record->id);
			$this->materialsShowCosts = ConfigboxBomHelper::currentUserMaySeeCosts();
		}

	}

	/**
	 * The order's totals, what its sales partner earns, and the AI agent that placed it.
	 */
	protected function prepareAmountsAndAgent() {

		$orderId = (int) $this->record->id;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => $orderId));
		$this->orderRow = $db->loadObject();

		if (!$this->orderRow) {
			return;
		}

		$this->totals = array(
			'discount' => $this->orderRow->total_discount,
			'net' => $this->orderRow->total_net,
			'tax' => $this->orderRow->total_tax,
			'taxes' => Commerce2QuoteService::getTaxesByRate('order', $orderId),
			'gross' => $this->orderRow->total_gross,
		);

		$this->prepareMails($orderId);
		$this->prepareInvoiceAndRefunds($orderId);

		$this->earnings = Commerce2CommissionService::getEarnings('order', $orderId);
		$partner = $this->orderRow->sales_partner_id ? ConfigboxCommerce2Partner::getPartner((int) $this->orderRow->sales_partner_id) : null;
		$this->partnerName = $partner ? (string) $partner->company_name : '';

		$agentLabel = ConfigboxAgentAccess::getAgentLabel($this->orderRow);

		if ($agentLabel === '') {
			return;
		}

		// Everything the agent did on the way to this order (and to the quote it came from).
		$this->agentEntries = (int) ConfigboxAgentLogHelper::countLedTo('order', $orderId);
		$this->agentFacts = array(array('label' => KText::_('AGENT_DOC_AGENT', 'Agent'), 'text' => $agentLabel, 'class' => 'cb-order-agent-name'));
		$storeApproval = ConfigboxAgentAccess::projectStoreApproval($this->orderRow);

		if ($storeApproval) {
			$this->agentFacts[] = array('label' => KText::_('AGENT_DOC_APPROVED_AT', 'Approved by the store'), 'text' => !empty($storeApproval['decidedAt']) ? KenedoTimeHelper::getFormatted($storeApproval['decidedAt']) : '', 'class' => 'cb-order-store-approval');
			if (!empty($storeApproval['note'])) {
				$this->agentFacts[] = array('label' => KText::_('AGENT_ORDER_YOUR_MESSAGE', 'Your message with the decision'), 'text' => $storeApproval['note'], 'class' => 'cb-order-store-approval-note');
			}
		}

	}

	/**
	 * The order as a document: its parties, addresses, lines, payment and where it came from.
	 */
	protected function prepareDocument() {

		$row = $this->orderRow;

		if (!$row) {
			return;
		}

		$orderId = (int) $row->id;
		$this->isProvisional = ConfigboxCommerce2Provisional::isProvisional($row);
		$this->order = ConfigboxStorefrontCommerceHelper::projectOrder($orderId);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_line` WHERE `order_id` = :id", array('id' => $orderId));
		$lineRows = $db->loadObjectList('id');
		$this->lineRows = $lineRows ? $lineRows : array();
		$this->selectionsByLine = $this->lineRows ? ConfigboxSelectionList::resolveLineConfigs(KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderLineConfigs(array_keys($this->lineRows))) : array();

		if (!empty($row->origin_quote_id)) {
			$db->setPreparedQuery("SELECT `quote_number` FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $row->origin_quote_id));
			$this->quoteNumber = (string) $db->loadResult();
			if ($this->quoteNumber !== '') {
				$this->urlQuote = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $row->origin_quote_id, false);
			}
		}

		$this->originKey = $this->getOriginKey($row);
		$this->originLabel = $this->getOriginLabel($this->originKey);

		$this->billingLines = ConfigboxCommerceHelper::getAddressLines($this->order['billingAddress']);
		$this->shippingLines = ConfigboxCommerceHelper::getAddressLines($this->order['shippingAddress']);

		$this->customerFacts = $this->getCustomerFacts($row);
		$this->partnerFacts = $this->getPartnerFacts($row);
		$this->dateFacts = $this->getDateFacts($row);
		$this->deliveryFacts = $this->getDeliveryFacts($row);

		$this->preparePayment($row);

		// What the customer accepted, and a withdrawal (part 'legal')
		$this->legalAcceptance = ConfigboxLegalAcceptance::getForDocument('order', $orderId);
		// None where the host shop owns the checkout (Magento): its credit memo handles withdrawals there
		$this->withdrawal = ConfigboxComplianceRules::isOwnCheckout() ? ConfigboxWithdrawal::getForOrder($orderId) : null;
		$this->legalIsConsumer = ConfigboxWithdrawal::isConsumerOrder($row);
		$this->legalVersions = array();
		$textLabels = ConfigboxLegalTextVersions::getTextLabels();
		foreach (ConfigboxLegalAcceptance::getAcceptedVersions($this->legalAcceptance) as $key => $version) {
			$this->legalVersions[$key] = (object) array(
				'label' => isset($textLabels[$key]) ? $textLabels[$key] : $key,
				'date'  => KenedoTimeHelper::getFormatted($version->created_at, ''),
				'url'   => ConfigboxLegalTextVersions::getBackOfficeUrl((int) $version->id),
			);
		}
		if ($this->withdrawal) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `line_total_net` + `tax_amount` AS `gross` FROM `#__cbx_order_line` WHERE `order_id` = :id", array('id' => (int) $orderId));
			$gross = array();
			foreach ((array) $db->loadObjectList() as $lineRow) {
				$gross[(int) $lineRow->id] = (float) $lineRow->gross;
			}
			foreach (ConfigboxWithdrawal::getLines($orderId) as $line) {
				if (!$line->made_to_spec) {
					$this->withdrawalItems[] = $line->title.' × '.(int) $line->quantity
						.(isset($gross[(int) $line->id]) ? ' ('.ConfigboxCurrencyHelper::getFormattedIn($gross[(int) $line->id], (string) $row->currency).')' : '');
				}
			}
		}
		$this->prepareWithdrawalCard($orderId);

		if ($this->legalAcceptance && (int) $this->legalAcceptance->made_to_spec_notice === 1) {
			foreach (ConfigboxWithdrawal::getLines($orderId) as $line) {
				if ($line->made_to_spec) {
					$this->madeToSpecTitles[] = $line->title;
				}
			}
			// Each product once, as the mail and the customer's order page name them
			$this->madeToSpecTitles = array_values(array_unique($this->madeToSpecTitles));
		}

		if (!$this->isProvisional) {
			$this->urlPdf = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=downloadPdf&output_mode=view_only&id='.$orderId, false);
			if ((int) $row->sales_partner_id && empty($row->customer_undisclosed) && (int) $row->author_party_id !== (int) $row->customer_party_id) {
				$this->urlPdfCustomer = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=downloadPdf&output_mode=view_only&copy=customer&id='.$orderId, false);
			}
		}
	}

	/**
	 * How the order came about. One answer, the most telling first: a purchasing system, the host shop, an AI agent,
	 * an accepted quote, a sales partner for its customer, somebody of the store for the customer, the checkout.
	 *
	 * @param object $row The order row
	 * @return string punchout, host, agent, quote, partner, staff, checkout
	 */
	protected function getOriginKey($row) {

		if ((string) $row->source === 'punchout') {
			return 'punchout';
		}
		if ((string) $row->source === 'legacy_import') {
			return 'import';
		}
		if (ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $row->id) !== '') {
			return 'host';
		}
		if (ConfigboxAgentAccess::getAgentLabel($row) !== '') {
			return 'agent';
		}
		if (!empty($row->origin_quote_id)) {
			return 'quote';
		}
		if ((int) $row->sales_partner_id) {
			return 'partner';
		}
		if ((int) $row->author_party_id !== (int) $row->customer_party_id) {
			return 'staff';
		}

		return 'checkout';
	}

	/**
	 * @param string $originKey getOriginKey()
	 * @return string
	 */
	protected function getOriginLabel($originKey) {

		$labels = array(
			'punchout' => KText::_('ORDER_ORIGIN_PUNCHOUT', 'From a purchasing system'),
			'import'   => KText::_('COMMERCE2_SOURCE_LEGACY_IMPORT'),
			'host'     => KText::_('ORDER_ORIGIN_HOST', 'From the shop\'s checkout'),
			'agent'    => KText::_('AGENT_DOC_PLACED_BY_AGENT', 'Placed by an AI agent'),
			'quote'    => KText::_('ORDER_ORIGIN_QUOTE', 'From an accepted quote'),
			'partner'  => KText::_('ORDER_ORIGIN_PARTNER', 'Ordered by a sales partner'),
			'staff'    => KText::_('ORDER_ORIGIN_STAFF', 'Placed for the customer'),
			'checkout' => KText::_('ORDER_ORIGIN_CHECKOUT', 'From the checkout'),
		);

		return isset($labels[$originKey]) ? $labels[$originKey] : $originKey;
	}

	/**
	 * Who the order is for, from its frozen billing address first; what the address does not hold, from the customer's
	 * party.
	 *
	 * @param object $row The order row
	 * @return array[] label, text, class
	 */
	protected function getCustomerFacts($row) {

		if (!empty($row->customer_undisclosed)) {
			return array();
		}

		$facts = array();
		$add = function($class, $label, $text) use (&$facts) {
			if ((string) $text !== '') {
				$facts[] = array('class' => $class, 'label' => $label, 'text' => (string) $text);
			}
		};

		$address = is_array($this->order['billingAddress']) ? $this->order['billingAddress'] : array();
		$party = $this->order['customer'] ? $this->order['customer'] : array();
		$value = function(array $source, $key) {
			return isset($source[$key]) ? trim((string) $source[$key]) : '';
		};

		$name = ($value($party, 'name') !== '') ? $value($party, 'name') : $value($address, 'recipient_name');
		$company = $value($address, 'organization');
		if ($company === '' && !empty($party['company'])) {
			$company = (string) $party['company'];
		}

		if ($company !== '' && $company !== $name) {
			$add('cb-order-customer-company', KText::_('QUOTE_FACT_COMPANY', 'Company'), $company);
		}
		$add('cb-order-customer-name', KText::_('QUOTE_FACT_NAME', 'Name'), $name);
		$add('cb-order-customer-email', KText::_('QUOTE_FACT_EMAIL', 'E-mail'), ($value($address, 'email') !== '') ? $value($address, 'email') : $value($party, 'email'));
		$add('cb-order-customer-phone', KText::_('QUOTE_FACT_PHONE', 'Phone'), ($value($address, 'phone') !== '') ? $value($address, 'phone') : $value($party, 'phone'));
		$add('cb-order-customer-vat', KText::_('QUOTE_FACT_VAT_ID', 'VAT ID'), ($value($address, 'tax_id') !== '') ? $value($address, 'tax_id') : $value($party, 'taxId'));

		return $facts;
	}

	/**
	 * The sales partner of the order and the commission rate frozen with it - not the partner's rate of today.
	 *
	 * @param object $row The order row
	 * @return array[] label, text, class
	 */
	protected function getPartnerFacts($row) {

		if (!(int) $row->sales_partner_id) {
			return array();
		}

		$partner = ConfigboxCommerce2Partner::getPartner((int) $row->sales_partner_id);
		$facts = array();

		$facts[] = array('class' => 'cb-order-partner-name', 'label' => KText::_('QUOTE_FACT_PARTNER', 'Sales partner'), 'text' => $partner ? (string) $partner->company_name : '#'.(int) $row->sales_partner_id);

		if ($partner && (string) $partner->partner_code !== '') {
			$facts[] = array('class' => 'cb-order-partner-code', 'label' => KText::_('QUOTE_FACT_PARTNER_CODE', 'Partner code'), 'text' => (string) $partner->partner_code);
		}

		if ($partner) {
			$contact = array_filter(array(trim((string) $partner->contact_name), (string) $partner->company_email, (string) $partner->company_phone), function($part) { return $part !== ''; });
			if ($contact) {
				$facts[] = array('class' => 'cb-order-partner-contact', 'label' => KText::_('QUOTE_FACT_PARTNER_CONTACT', 'Contact'), 'text' => implode("\n", $contact));
			}
		}

		if ($row->commission_pct !== null && $row->commission_pct !== '') {
			$facts[] = array('class' => 'cb-order-partner-commission', 'label' => KText::_('QUOTE_FACT_COMMISSION', 'Commission'), 'text' => ConfigboxCommerceHelper::getFormattedPercent($row->commission_pct));
		}

		return $facts;
	}

	/**
	 * The delivery method the buyer chose in the checkout, as the order froze it (its delivery line): part 'delivery'.
	 *
	 * @param object $row The order row
	 * @return array[] class, label, text; empty for an order without a delivery line
	 */
	protected function getDeliveryFacts($row) {

		$deliveryLines = Cbx::get(DeliveryLines::class);
		$delivery = null;
		foreach ($this->lineRows as $lineRow) {
			if ($deliveryLines->isDeliveryLine($lineRow)) {
				$delivery = $deliveryLines->fromLine(new Row(get_object_vars($lineRow)));
				break;
			}
		}
		// Taken without a method (Settings, Shipping: "When no method fits the address"): the cost is still owed to the buyer
		if (!$delivery && $deliveryLines->isCostToldLater($row)) {
			return array(
				array('class' => 'cb-order-delivery-method', 'label' => KText::_('CBX_DELIVERY_FACT_METHOD', 'Method'), 'text' => KText::_('CBX_DELIVERY_LATER_METHOD', 'None of your methods covers this address')),
				array('class' => 'cb-order-delivery-place', 'label' => KText::_('COMMERCE2_CHECKOUT_REVIEW_SHIP_TO'), 'text' => implode(', ', $this->shippingLines)),
				array('class' => 'cb-order-delivery-cost', 'label' => KText::_('CBX_DELIVERY_FACT_COST', 'Cost'), 'text' => KText::_('CBX_DELIVERY_LATER_COST', 'Not in the order. Tell the buyer the delivery cost before you ship.')),
			);
		}

		if (!$delivery) {
			return array();
		}

		$facts = array();
		$add = function($class, $label, $text) use (&$facts) {
			if ((string) $text !== '') {
				$facts[] = array('class' => $class, 'label' => $label, 'text' => (string) $text);
			}
		};

		$add('cb-order-delivery-method', KText::_('CBX_DELIVERY_FACT_METHOD', 'Method'), $delivery->title);
		$add('cb-order-delivery-carrier', KText::_('CBX_DELIVERY_FACT_CARRIER', 'Carrier'), $delivery->carrier);
		if ($delivery->isPickup) {
			$add('cb-order-delivery-place', KText::_('CBX_DELIVERY_PICKUP_AT', 'Pick-up at'), implode(' · ', array_filter(array($delivery->pickupAddress, $delivery->pickupNote))));
		}
		else {
			$add('cb-order-delivery-place', KText::_('COMMERCE2_CHECKOUT_REVIEW_SHIP_TO'), implode(', ', $this->shippingLines));
		}
		if ($delivery->weight > 0) {
			$add('cb-order-delivery-weight', KText::_('CBX_DELIVERY_FACT_WEIGHT', 'Weight'), rtrim(rtrim(number_format($delivery->weight, 2, '.', ''), '0'), '.').' '.Cbx::get(DeliverySettings::class)->getWeightUnit());
		}

		$currency = (string) $row->currency;
		$net = ConfigboxCurrencyHelper::getFormattedIn($delivery->net, $currency);
		if ($delivery->net == 0.0) {
			$cost = KText::_('CBX_DELIVERY_FREE', 'Free');
		}
		elseif ($delivery->tax == 0.0) {
			$cost = sprintf(KText::_('CBX_DELIVERY_COST_NET', '%s net'), $net);
		}
		else {
			$cost = sprintf(KText::_('CBX_DELIVERY_COST_NET_GROSS', '%1$s net · %2$s with %3$s VAT'), $net, ConfigboxCurrencyHelper::getFormattedIn($delivery->net + $delivery->tax, $currency), cbtaxrate(round($delivery->taxRate, 4)));
		}
		$add('cb-order-delivery-cost', KText::_('CBX_DELIVERY_FACT_COST', 'Cost'), $cost);
		// A carrier's own price and the parcels it was for (Rovexo\CbxCore\Sales\Shipping\Carriers)
		$extra = new Row($delivery->extra);
		if ($extra->string('carrierCurrency') !== '') {
			$price = ConfigboxCurrencyHelper::getFormattedIn($extra->float('carrierPrice'), $extra->string('carrierCurrency'));
			$add('cb-order-delivery-carrier-price', KText::_('CBX_DELIVERY_FACT_CARRIER_PRICE', 'The carrier\'s price at the time'), $extra->bool('carrierTest') ? sprintf(KText::_('CBX_DELIVERY_FACT_TEST_PRICE', '%s, from the test account'), $price) : $price);
			$add('cb-order-delivery-parcels', KText::_('CBX_DELIVERY_FACT_PARCELS', 'Parcels'), Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Carriers\FrozenParcels::class)->describe($delivery->extra[\Rovexo\CbxCore\Sales\Shipping\Carriers\FrozenParcels::FIELD] ?? null));
		}
		$add('cb-order-delivery-note', KText::_('CBX_DELIVERY_METHOD_NOTE', 'Note for the buyer'), $delivery->isPickup ? '' : $delivery->note);

		return $facts;
	}

	/**
	 * @param object $row The order row
	 * @return array[] class, label, text
	 */
	protected function getDateFacts($row) {

		$when = function($value) {
			return ($value && substr((string) $value, 0, 4) !== '0000') ? KenedoTimeHelper::getFormatted((string) $value) : '';
		};

		$facts = array();
		$add = function($class, $label, $text) use (&$facts) {
			if ((string) $text !== '') {
				$facts[] = array('class' => $class, 'label' => $label, 'text' => (string) $text);
			}
		};

		$add('cb-order-date-created', KText::_('ORDER_DATE_PLACED', 'Ordered'), $when($row->created_at));

		// Who raised it - where that is not the customer and not the sales partner the box beside names already.
		$raisedBy = $this->order['placedBy'];
		if ($raisedBy && (int) $row->author_party_id !== (int) $row->customer_party_id && (string) $raisedBy['name'] !== $this->partnerName) {
			$add('cb-order-raised-by', KText::_('COMMERCE2_DOC_LABEL_AUTHOR'), (string) $raisedBy['name']);
		}

		if (!empty($this->order['approvedBy']['name'])) {
			$add('cb-order-approved-by', KText::_('ORDER_APPROVED_BY', 'Approved by'), (string) $this->order['approvedBy']['name']);
		}

		if (!empty($row->shipped_at)) {
			$shipping = array_filter(array($when($row->shipped_at), trim((string) $row->carrier), trim((string) $row->tracking_number)), function($part) { return $part !== ''; });
			$add('cb-order-date-shipped', KText::_('ORDER_DATE_SHIPPED', 'Shipped'), implode(' · ', $shipping));
		}

		$add('cb-order-date-updated', KText::_('QUOTE_DATE_UPDATED', 'Last changed'), $when($row->updated_at));

		return $facts;
	}

	/**
	 * The way of payment, the payment's state and its attempts.
	 *
	 * @param object $row The order row
	 */
	protected function preparePayment($row) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `order_id` = :id ORDER BY `id`", array('id' => (int) $row->id));
		$attempts = $db->loadObjectList();
		$this->paymentAttempts = $attempts ? $attempts : array();

		$latest = $this->paymentAttempts ? end($this->paymentAttempts) : null;
		$settled = null;
		foreach ($this->paymentAttempts as $attempt) {
			if (in_array($attempt->status, array('paid', 'refunded'), true)) {
				$settled = $attempt;
			}
		}

		$this->paymentState = $this->getPaymentState($row, $latest);
		$states = $this->getPaymentStateLabels();
		$this->paymentStateLabel = isset($states[$this->paymentState]) ? $states[$this->paymentState] : $this->paymentState;

		$facts = array();
		$facts[] = array('class' => 'cb-order-payment-method', 'label' => KText::_('ORDER_PAYMENT_METHOD', 'Way of payment'), 'text' => $this->getPaymentMethodText($row, $latest));
		$facts[] = array('class' => 'cb-order-payment-state', 'label' => KText::_('ORDER_PAYMENT_STATE', 'Payment'), 'text' => $this->paymentStateLabel);

		if ((int) $row->paid === 1 && $row->paid_on) {
			$facts[] = array('class' => 'cb-order-payment-date', 'label' => KText::_('COMMERCE2_ORDER_LABEL_PAID_ON'), 'text' => KenedoTimeHelper::getFormatted((string) $row->paid_on));
		}
		elseif ($latest && $this->paymentState !== 'open') {
			$facts[] = array('class' => 'cb-order-payment-date', 'label' => KText::_('ORDER_PAYMENT_LAST_CHANGE', 'Last change'), 'text' => KenedoTimeHelper::getFormatted((string) ($latest->updated_at ?: $latest->created_at)));
		}

		$transaction = $settled ? (string) $settled->transaction_id : (string) $row->payment_transaction_id;
		if ($transaction === '' && $latest) {
			$transaction = (string) $latest->transaction_id;
		}
		if ($transaction !== '') {
			$facts[] = array('class' => 'cb-order-payment-transaction', 'label' => KText::_('ORDER_PAYMENT_TRANSACTION', 'Transaction number'), 'text' => $transaction);
		}

		if ((int) $row->paid !== 1 && $this->paymentState !== 'refunded') {
			$facts[] = array('class' => 'cb-order-payment-due', 'label' => KText::_('ORDER_PAYMENT_DUE', 'Amount due'), 'text' => ConfigboxCurrencyHelper::getFormattedIn($row->total_gross, $row->currency));
		}

		$this->paymentFacts = $facts;
		$this->paidTwiceText = ConfigboxCommerce2Provisional::getPaidTwiceText($row);

		if ((int) $row->paid !== 1) {
			$this->paymentNote = Commerce2PaymentService::getPaymentNote($row);
		}
	}

	/**
	 * @param object      $row    The order row
	 * @param object|null $latest The latest payment attempt
	 * @return string paid, refunded, failed, pending (an attempt under way), open (nothing paid yet)
	 */
	protected function getPaymentState($row, $latest) {

		if ($latest && $latest->status === 'refunded') {
			return 'refunded';
		}
		if ((int) $row->paid === 1) {
			return 'paid';
		}
		if ($latest && $latest->status === 'failed') {
			return 'failed';
		}
		// A payment under way is an online one; an invoice or bank transfer waits for the money - not paid yet
		if ($latest && in_array($latest->status, array('initiated', 'pending'), true) && !$this->isOfflineProvider($latest->provider_key)) {
			return 'pending';
		}

		return 'open';
	}

	/**
	 * @param string $providerKey
	 * @return bool The payment method takes the money outside the shop (invoice, bank transfer)
	 */
	protected function isOfflineProvider($providerKey) {
		try {
			$provider = Commerce2PaymentProviderRegistry::getProvider((string) $providerKey);
			return $provider ? (bool) $provider->isOffline() : false;
		}
		catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @return string[] state => label, see getPaymentState()
	 */
	protected function getPaymentStateLabels() {
		return array(
			'paid'     => KText::_('ORDER_PAYMENT_STATE_PAID', 'Paid'),
			'open'     => KText::_('ORDER_PAYMENT_STATE_OPEN', 'Not paid yet'),
			'pending'  => KText::_('ORDER_PAYMENT_STATE_PENDING', 'Payment under way'),
			'failed'   => KText::_('ORDER_PAYMENT_STATE_FAILED', 'Payment failed'),
			'refunded' => KText::_('ORDER_PAYMENT_STATE_REFUNDED', 'Refunded'),
		);
	}

	/**
	 * @return string[] state => badge kind, see getPaymentState()
	 */
	public function getPaymentStateBadges() {
		return array('paid' => 'success', 'open' => 'warning', 'pending' => 'info', 'failed' => 'danger', 'refunded' => 'secondary');
	}

	/**
	 * The way the order is paid, as it was placed: on account, a payment method by its title, or by hand.
	 *
	 * @param object      $row    The order row
	 * @param object|null $latest The latest payment attempt
	 * @return string
	 */
	protected function getPaymentMethodText($row, $latest) {

		if (isset($row->ordered_on_account) && (string) $row->ordered_on_account === '1') {
			return KText::_('ORDER_PAYMENT_ON_ACCOUNT', 'On account - an invoice follows');
		}

		$key = (string) $row->payment_provider_key;
		if ($key === '' && $latest) {
			$key = (string) $latest->provider_key;
		}

		if ($key === 'manual') {
			return KText::_('ORDER_PAYMENT_BY_HAND', 'Marked paid by hand');
		}

		if ($key !== '') {
			$title = KenedoModel::getModel('ConfigboxModelPaymentProvider')->getTitleForKey($key);
			return ($title !== '') ? $title : $key;
		}

		return KText::_('ORDER_PAYMENT_NOT_RECORDED', 'Not recorded');
	}

	/**
	 * @param object $attempt A cbx_payment row
	 * @return string The attempt's status in words
	 */
	public function getAttemptStatusLabel($attempt) {
		$labels = ConfigboxCommerceEnums::paymentStatus();
		return isset($labels[$attempt->status]) ? $labels[$attempt->status] : (string) $attempt->status;
	}

	/**
	 * The order's e-mails (ConfigboxCommerce2OrderMail) - which went out, to whom and when, and Send again.
	 * Not for an order that waits for its payment, nor where the host shop's checkout sends the mails.
	 *
	 * @param int $orderId
	 */
	protected function prepareMails($orderId) {

		if (ConfigboxCommerce2Provisional::isProvisional($this->orderRow) || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return;
		}

		$log = ConfigboxCommerce2OrderMail::getLog($orderId);

		foreach (ConfigboxCommerce2OrderMail::getKinds() as $kind => $label) {
			// A mail that does not fit the order (shipped for an open order) and never went out is no row
			if (!isset($log[$kind]) && !ConfigboxCommerce2OrderMail::appliesTo($this->orderRow, $kind)) {
				continue;
			}
			$this->orderMails[] = array(
				'kind'    => $kind,
				'label'   => $label,
				'row'     => isset($log[$kind]) ? $log[$kind] : null,
				'enabled' => ConfigboxCommerce2OrderMail::isEnabled($kind),
				'applies' => ConfigboxCommerce2OrderMail::appliesTo($this->orderRow, $kind),
			);
		}

		$this->urlResendMail = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=resendOrderMail', false);
	}

	/**
	 * The withdrawal card's actions (part 'withdrawal'): record a declaration by hand, mark the goods received back,
	 * and "Mark as refunded" (the refund card's form). Called after prepareInvoiceAndRefunds(). No card where the host
	 * shop owns the checkout (Magento): its credit memo handles withdrawals and refunds.
	 *
	 * @param int $orderId
	 */
	protected function prepareWithdrawalCard($orderId) {

		if (!$this->orderRow || ConfigboxCommerce2Provisional::isProvisional($this->orderRow) || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return;
		}
		$consumer = ConfigboxWithdrawal::isConsumerOrder($this->orderRow);
		if (!$this->withdrawal && (!$consumer || !ConfigboxWithdrawal::isEnabled())) {
			return;
		}

		$base = 'index.php?option=com_configbox&controller=salesorders&id='.(int) $orderId.'&task=';
		$refundState = $this->refundCard ? $this->refundCard['state'] : null;
		$this->withdrawalCard = array(
			'canRecord' => !$this->withdrawal,
			'canChange' => (Cbx::get(AccessCheck::class)->may('orders:manage') && !ConfigboxCommerce2ManagerScope::isRestricted()),
			'refundState' => $refundState,
			'canRefund' => ($refundState && $refundState->state !== 'full' && $this->refundCard['refusal'] === ''),
			'refundRefusal' => $this->refundCard ? $this->refundCard['refusal'] : '',
			'today' => KenedoTimeHelper::getFormattedOnly('NOW', 'Y-m-d'),
			'channels' => array(
				'email' => KText::_('WITHDRAWAL_CHANNEL_EMAIL', 'By e-mail'),
				'post'  => KText::_('WITHDRAWAL_CHANNEL_POST', 'By post'),
				'phone' => KText::_('WITHDRAWAL_CHANNEL_PHONE', 'By phone'),
				'other' => KText::_('WITHDRAWAL_CHANNEL_OTHER', 'Another way'),
			),
			'urlRecord' => KLink::getRoute($base.'recordWithdrawal', false),
			'urlGoodsReceived' => KLink::getRoute($base.'markWithdrawalGoodsReceived', false),
		);
	}

	/**
	 * The invoice card and the refund card (parts `invoice` and `refund`) - not for an order that waits for its payment.
	 * No refund card where the host shop owns the checkout (Magento): the order mirrors the host's, whose credit memo
	 * refunds or cancels it.
	 *
	 * @param int $orderId
	 */
	protected function prepareInvoiceAndRefunds($orderId) {

		if (ConfigboxCommerce2Provisional::isProvisional($this->orderRow) || !ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			return;
		}

		$base = 'index.php?option=com_configbox&controller=salesorders&id='.(int) $orderId.'&task=';
		$invoice = ConfigboxCommerceInvoice::getForOrder($orderId);
		$format = ConfigboxEInvoice::getActiveFormat();
		$stored = ($invoice && !empty($invoice->einvoice_format)) ? ConfigboxEInvoice::getFormat((string) $invoice->einvoice_format) : null;

		$this->invoiceCard = array(
			'mode' => ConfigboxCommerceInvoice::getMode(),
			'invoice' => $invoice,
			'refusal' => $invoice ? '' : ConfigboxCommerceInvoice::getRefusal($this->orderRow),
			'format' => $stored ? $stored->getLabel() : ($format ? $format->getLabel() : ''),
			'formatShort' => $stored ? $stored->getShortLabel() : ($format ? $format->getShortLabel() : ''),
			'formatEmbedded' => $stored ? $stored->isEmbedded() : ($format && $format->isEmbedded()),
			'hasXml' => ($invoice && (!empty($invoice->einvoice_file) || ($format && !$format->isEmbedded()))),
			'urlIssue' => KLink::getRoute($base.'issueInvoice', false),
			// view_only: a file, not a screen - without it WordPress puts its admin page around the download
			'urlPdf' => KLink::getRoute($base.'downloadInvoice&output_mode=view_only', false),
			'urlXml' => KLink::getRoute($base.'downloadInvoiceXml&output_mode=view_only', false),
			'urlHtml' => KLink::getRoute($base.'downloadInvoice&document_format=html&output_mode=view_only', false),
		);

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return;
		}

		$lines = ConfigboxOrderRefund::getRefundableLines($orderId);

		$this->refundCard = array(
			'state' => ConfigboxOrderRefund::getState($orderId),
			// Why "Mark as refunded" is not offered ('' when it is): not paid yet - cancel instead - or all paid back
			'refusal' => ConfigboxOrderRefund::getRefusal($this->orderRow),
			'paid' => ConfigboxOrderRefund::getPaidAmount($this->orderRow),
			'refundable' => ConfigboxOrderRefund::getRefundableAmount($this->orderRow),
			'refunds' => ConfigboxOrderRefund::getForOrder($orderId),
			'lines' => $lines,
			'titles' => array_column(array_map('get_object_vars', $lines), 'title', 'lineId'),
			'currency' => (string) $this->orderRow->currency,
			'today' => KenedoTimeHelper::getFormattedOnly('NOW', 'Y-m-d'),
			'urlMark' => KLink::getRoute($base.'markRefunded', false),
			'urlRemove' => KLink::getRoute($base.'removeRefund', false),
			'urlUpload' => KLink::getRoute($base.'uploadCreditNote', false),
			'urlRemoveCreditNote' => KLink::getRoute($base.'removeCreditNote', false),
			'urlCreditNote' => KLink::getRoute($base.'downloadCreditNote', false),
		);
	}

	/**
	 * The Materials section, the one classic orders have (views/adminorder, template 'materials'). Shown, not
	 * edited: its corrections, CSV downloads, production sheet and ERP hand-over work on classic orders.
	 *
	 * @return string HTML
	 */
	protected function getMaterialsHtml() {

		$view = KenedoView::getView('ConfigboxViewAdminorder');
		$view->materials = $this->materials;
		$view->materialsShowCosts = $this->materialsShowCosts;
		$view->materialsOrderId = (int) $this->record->id;
		$view->materialsReadOnly = true;

		return $view->getViewOutput('materials');

	}


	/**
	 * A line's selections as the customer's pages show them - the one-line summary and "Selections", every
	 * question with its answer by the product's pages, each answer's price
	 * (ConfigboxSelectionList::renderLineDetails(), view selectionlist, template line). Staff see the prices.
	 *
	 * @param int    $lineId
	 * @return string HTML ('' for a line without selections)
	 */
	public function getLineSelectionsHtml($lineId) {
		$items = isset($this->selectionsByLine[(int) $lineId]) ? $this->selectionsByLine[(int) $lineId] : array();
		if (count($items) === 0) {
			return '';
		}
		return ConfigboxSelectionList::renderLineDetails($items, array(
			'showPrices' => true,
			'doc' => $this->orderRow,
			'listClass' => 'small text-body-secondary cb-order-line-selections',
			'heading' => KText::_('BACKOFFICE_LINE_SELECTIONS', 'Selections'),
		));
	}

	/**
	 * The line's configuration code, or why there is none with "Generate the code again" (view configurationcodeline).
	 *
	 * @param int $lineId
	 * @return string HTML ('' for a line whose product has no code)
	 */
	public function getLineCodeHtml($lineId) {
		$lineRow = isset($this->lineRows[(int) $lineId]) ? $this->lineRows[(int) $lineId] : null;
		if (!$lineRow || ((string) $lineRow->configuration_code === '' && (string) $lineRow->configuration_code_problem === '')) {
			return '';
		}
		return ConfigboxViewConfigurationcodeline::render('order', $lineRow, ConfigboxPermissionHelper::canMakeConfigurationCodes());
	}

}
