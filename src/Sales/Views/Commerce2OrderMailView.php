<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use Commerce2PaymentProviderRegistry;
use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxAddressStoreFields;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Provisional;
use ConfigboxCountryHelper;
use ConfigboxInvitationHelper;
use ConfigboxLegalAcceptance;
use ConfigboxLegalPdf;
use ConfigboxMailHelper;
use ConfigboxSelectionList;
use ConfigboxStoreHelper;
use ConfigboxWithdrawal;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Delivery\DeliveryLines;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Delivery\DeliveryTexts;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Payment\Models\PaymentProviderModel as ConfigboxModelPaymentProvider;
use Rovexo\CbxCore\Sales\Views\Commerce2OrderMailView as ConfigboxViewCommerce2Ordermail;
use Rovexo\CbxCore\Store\Views\WithdrawalFormView as ConfigboxViewWithdrawalform;
use Throwable;

use function array_filter;
use function array_intersect_key;
use function array_map;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function html_entity_decode;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function method_exists;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function sprintf;
use function strip_tags;
use function strtr;
use function trim;

/**
 * ConfigboxViewCommerce2Ordermail - the body of a Commerce order's e-mails (ConfigboxCommerce2OrderMail). The frame
 * (logo, the store's address) is the e-mail template's (ConfigboxMailHelper::frame()).
 *
 * Templates:
 *   default    to the customer: ONE heading saying what happened, one sentence on what happens next, the number,
 *              date and total in one short line, the "View your order" button - then the lines, the totals, the
 *              addresses and the payment. On a phone the total and the button are in view without scrolling.
 *   store      to the store: short - who, how much, paid or open, a button to the order in the back office.
 * Parts (each overridable alone in the customization folder, $this->renderView()): summary, lines, totals,
 * addresses, payment.
 *
 * Built for mail clients: tables and inline styles, no stylesheet of its own (the frame's is the store's to
 * override). A line's amount stands beside the product and wraps under it on a narrow screen by itself (two
 * inline blocks), muted text stays muted in a forced dark scheme (opacity, not only a grey).
 *
 * Everything the templates need is on $this - prepareTemplateVars() reads the order fresh.
 */
#[LegacyName('ConfigboxViewCommerce2Ordermail')]
class Commerce2OrderMailView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2ordermail';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string ConfigboxCommerce2OrderMail kind (customer_received ...) - set from outside */
	public $kind = '';

	/** @var int Set from outside */
	public $orderId = 0;

	/** @var array partyId, email, name, language, zone - set from outside */
	public $recipient = array();

	/** @var array|null Why another mail stepped back for this one: reason (approval | agent), note */
	public $context;

	/** @var object The #__cbx_order row */
	public $order;

	/** @var object[] The frozen lines */
	public $lines = array();

	/** @var array[] line id => frozen config rows */
	public $configsByLine = array();

	/** @var array[] line id => the line's selections in the mail's language (ConfigboxSelectionList::resolveLineConfigs()) */
	public $selectionsByLine = array();

	/** @var array[] Commerce2QuoteService::getTaxesByRate() */
	public $taxesByRate = array();

	/** @var array|null The decoded billing and delivery address snapshots */
	public $billingSnapshot;
	public $shippingSnapshot;

	/** @var bool */
	public $isPaid = false;

	/** @var string The subject */
	public $subject = '';

	/** @var string The heading: what happened */
	public $heading = '';

	/** @var string What happens next - one or two sentences (the store's own text where it wrote one) */
	public $nextText = '';

	/**
	 * @var string The order confirmation's opening: whom it is for, which order, and that this mail confirms the contract -
	 * the confirmation on a durable medium the law asks for. Stays whatever text the store wrote for "what happens next".
	 */
	public $greetingText = '';

	/** @var string What delivery costs, as the checkout said it: "Included" or "plus shipping" (setting checkout_delivery_costs) */
	public $deliveryCostsText = '';
	/** @var DeliveryOption|null The order's delivery method as it was frozen (its delivery line), null for an order without one */
	public $delivery = null;
	/** @var int The id of the order's delivery line, 0 for none */
	public $deliveryLineId = 0;
	/** @var bool Whether the order was taken without a delivery method and the store tells the delivery cost later */
	public $deliveryLater = false;
	/** @var string The sentence under the totals of such an order: when the buyer learns the delivery cost. '' otherwise */
	public $deliveryLaterNote = '';

	/** @var string The approver or the store's acceptance of an AI agent's order, '' for none */
	public $contextText = '';

	/** @var string What the decider wrote with it */
	public $contextNote = '';

	/** @var string The order's date in the reader's zone */
	public $orderDate = '';

	/** @var string The total, formatted in the order's currency */
	public $totalFormatted = '';

	/** @var string The main button's address and text */
	public $buttonUrl = '';
	public $buttonLabel = '';

	/** @var string How it is paid (the method's name), '' for none known */
	public $paymentMethod = '';

	/** @var string paid | open */
	public $paymentState = 'open';

	/** @var array[] label, value - a bank transfer's details, for an open order */
	public $paymentDetails = array();

	/** @var string The method's sentence on how it is paid, for an open order */
	public $paymentNote = '';

	/** @var string That the same cart was ordered and paid twice (the store's mail), '' else */
	public $paidTwiceText = '';

	/** @var string Who ordered (the store's mail): name, company */
	public $customerLabel = '';

	/** @var string The person who placed it, '' when it is the reader */
	public $placedBy = '';

	/** @var string Who approved the order, '' for nobody */
	public $approvedBy = '';

	/** @var string Shipment: the carrier and the tracking number, '' for none */
	public $carrier = '';
	public $trackingNumber = '';
	/** @var string The carrier's tracking page for the number, '' when the carrier is not known */
	public $trackingUrl = '';

	/** @var \Rovexo\CbxCore\Sales\Shipping\Shipments\Shipment[] The order's parcels, all of them (part 'shipments') */
	public $shipments = array();

	/** @var array[] The parcels that have left, as they were packed: carrier, number, items ("2 × Desk, 1 × Lamp"). Empty for an order not packed in CBX */
	public $parcelContents = array();

	/** @var bool Whether something of the order is still to come */
	public $isPartlyShipped = false;

	/** @var string What is still to come, '' where that is not known */
	public $restFollows = '';

	/** @var bool The order confirmation carries the legal part (part 'legal'): the seller, the note about the attached
	 *            texts (ConfigboxLegalPdf), the made-to-spec notice */
	public $showLegal = false;
	/** @var bool A consumer's order (ConfigboxWithdrawal::isConsumerOrder()): the withdrawal policy, the model form and the
	 *            made-to-spec notice are for consumers only */
	public $isConsumer = false;
	/** @var string The heading of the legal part */
	public $legalHeading = '';
	/** @var string The line that says which texts are attached */
	public $legalAttachedNote = '';
	/** @var string[] The names of the attached PDFs (ConfigboxLegalPdf::getDocuments()), key => file name with .pdf */
	public $legalFileNames = array();
	/** @var string[] The seller: name, address, managing director, company register, VAT ID, contact - label => value (Store information) */
	public $sellerFacts = array();
	/** @var string[] The store's texts: terms, withdrawal => HTML (ConfigboxLegalAcceptance::getTexts()) - attached as PDFs,
	 *              no longer printed; kept for templates of a store that print them */
	public $legalTexts = array();
	/** @var string[] The pages of the texts, key => absolute URL */
	public $legalUrls = array();
	/** @var string The model withdrawal form as text (ConfigboxViewWithdrawalform::getFormText()), '' for a business order -
	 *            attached as a PDF, no longer printed; kept for templates of a store that print it */
	public $withdrawalFormText = '';
	/** @var string[] The lines made to the customer's specification, about which the checkout told them */
	public $madeToSpecTitles = array();
	/** @var int[] The ids of the lines made to the customer's specification (a consumer's order confirmation): part 'lines' marks them */
	public $madeToSpecLineIds = array();
	/** @var string The consumer's order confirmation: the sentence on withdrawing online, a pattern with %1$s for the days and %2$s for the
	 *              link to $withdrawalUrl; '' otherwise */
	public $withdrawalNote = '';
	/** @var string Where that is done: the order's page in the customer area */
	public $withdrawalUrl = '';

	/** @var string The colours of the mails, as ConfigboxMailHelper uses them */
	public $accent = ConfigboxMailHelper::ACCENT;
	public $muted = '#454C57';
	public $rule = '#D5D8CF';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$order = ConfigboxCommerce2OrderMail::getOrder($this->orderId);

		if (!$order) {
			throw new Exception('Commerce order '.(int) $this->orderId.' not found.');
		}

		$this->order = $order;
		$model = KenedoModel::getModel('ConfigboxModelSalesOrder');
		$this->lines = $model->getOrderLines((int) $order->id);
		$lineIds = array();
		foreach ($this->lines as $line) {
			$lineIds[] = (int) $line->id;
		}
		// The delivery method chosen in the checkout, where the order has one (Rovexo\CbxCore\Sales\Delivery)
		$deliveryLines = Cbx::get(DeliveryLines::class);
		foreach ($this->lines as $line) {
			if ($deliveryLines->isDeliveryLine($line)) {
				$this->delivery = $deliveryLines->fromLine(new Row(get_object_vars($line)));
				$this->deliveryLineId = (int) $line->id;
				break;
			}
		}
		// No method fitted the address and the store took the order: the mail says that the cost follows
		$this->deliveryLater = !$this->delivery && $deliveryLines->isCostToldLater($order);
		$this->configsByLine = $model->getOrderLineConfigs($lineIds);
		$this->selectionsByLine = ConfigboxSelectionList::resolveLineConfigs($this->configsByLine);
		$this->taxesByRate = Commerce2QuoteService::getTaxesByRate('order', (int) $order->id);
		$this->billingSnapshot = $this->decode($order->billing_address_snapshot);
		$this->shippingSnapshot = $this->decode($order->shipping_address_snapshot);
		$this->isPaid = ((int) $order->paid === 1);
		$this->paymentState = $this->isPaid ? 'paid' : 'open';
		$this->orderDate = KenedoTimeHelper::getFormatted((string) $order->created_at, 'date');
		$this->totalFormatted = cbdocprice((float) $order->total_gross, $order);
		$this->carrier = isset($order->carrier) ? trim((string) $order->carrier) : '';
		$this->trackingNumber = isset($order->tracking_number) ? trim((string) $order->tracking_number) : '';
		$this->trackingUrl = ConfigboxCommerce2OrderMail::getTrackingUrl($this->carrier, $this->trackingNumber, $order);

		$this->shipments = Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrder((int) $order->id);

		$this->prepareParcels((int) $order->id);

		$customer = Commerce2QuoteService::projectParty((int) $order->customer_party_id);
		$this->customerLabel = $customer ? trim($customer['name'].(!empty($customer['company']) ? ', '.$customer['company'] : '')) : '';

		if (!empty($order->approved_by_party_id)) {
			$approver = Commerce2QuoteService::projectParty((int) $order->approved_by_party_id);
			$this->approvedBy = !empty($approver['name']) ? (string) $approver['name'] : '';
		}

		$this->preparePayment();

		if (ConfigboxCommerce2OrderMail::isStoreKind($this->kind)) {
			$this->buttonUrl = ConfigboxCommerce2OrderMail::getBackOfficeUrl($order);
			$this->buttonLabel = KText::_('ORDER_MAIL_BUTTON_BACK_OFFICE', 'Open the order');
		}
		else {
			$this->buttonUrl = ConfigboxCommerce2OrderMail::getOrderUrl($order, isset($this->recipient['partyId']) ? (int) $this->recipient['partyId'] : 0);
			$this->buttonLabel = KText::_('ORDER_MAIL_BUTTON_VIEW', 'View your order');
		}

		$this->prepareTexts();

		if ($this->kind === ConfigboxCommerce2OrderMail::CUSTOMER_RECEIVED) {
			$this->prepareLegal();
		}
	}

	/**
	 * The order confirmation's legal part, a durable record of the contract for the customer: who the seller is, the
	 * terms and the withdrawal policy as they stood, the model withdrawal form (a consumer's order only), and the notice
	 * for products made to the customer's specification. The texts in the mail's language.
	 */
	protected function prepareLegal() {

		$this->showLegal = true;
		$store = ConfigboxStoreHelper::getStoreRecord();

		$address = array_filter(array(
			trim((string) $store->shopaddress1),
			trim((string) $store->shopaddress2),
			trim($store->shopzipcode.' '.$store->shopcity),
			$store->country_id ? (string) ConfigboxCountryHelper::getCountryName($store->country_id) : '',
		), 'strlen');

		$this->sellerFacts = array_filter(array(
			KText::_('ORDER_MAIL_SELLER_NAME', 'Seller') => ConfigboxStoreHelper::getLegalName($store),
			KText::_('ORDER_MAIL_SELLER_ADDRESS', 'Address') => implode(', ', $address),
			KText::_('SELLER_MANAGING_DIRECTOR', 'Managing director') => trim((string) $store->shopowner),
			KText::_('SELLER_COMPANY_REGISTER', 'Company register') => trim((string) $store->shopcomreg),
			KText::_('ORDER_MAIL_SELLER_VAT', 'VAT ID') => trim((string) $store->shopuid),
			KText::_('ORDER_MAIL_SELLER_EMAIL', 'E-mail') => trim((string) ($store->shopemailsupport ?: $store->shopemailsales)),
			KText::_('ORDER_MAIL_SELLER_PHONE', 'Phone') => trim((string) ($store->shopphonesupport ?: $store->shopphonesales)),
		), 'strlen');

		$texts = ConfigboxLegalAcceptance::getTexts();
		$this->legalTexts = array_intersect_key($texts, array('terms' => 1, 'withdrawal' => 1));
		$this->legalUrls = ConfigboxLegalAcceptance::getPageUrls(true);

		$isConsumer = ConfigboxWithdrawal::isConsumerOrder($this->order);
		$this->isConsumer = $isConsumer;
		$this->withdrawalFormText = $isConsumer ? ConfigboxViewWithdrawalform::getFormText() : '';
		if (!$isConsumer) {
			unset($this->legalTexts['withdrawal'], $this->legalUrls['withdrawal'], $this->legalUrls['withdrawalform']);
		}

		// The texts go as PDFs (ConfigboxLegalPdf, attached by ConfigboxCommerce2OrderMail) - the body says so
		$this->legalHeading = $isConsumer
			? KText::_('ORDER_MAIL_LEGAL_HEADING_CONSUMER', 'Terms and your right of withdrawal')
			: KText::_('Terms and conditions');
		$this->legalAttachedNote = $isConsumer
			? KText::_('ORDER_MAIL_LEGAL_ATTACHED_CONSUMER', 'Attached are the terms and conditions, the withdrawal policy and the model withdrawal form – the versions you accepted.')
			: KText::_('ORDER_MAIL_LEGAL_ATTACHED_BUSINESS', 'Attached are the terms and conditions – the version you accepted.');

		try {
			foreach (ConfigboxLegalPdf::getDocuments($this->order) as $key => $document) {
				$this->legalFileNames[$key] = ConfigboxLegalPdf::safeFileName((string) $document['fileName'], (string) $key).'.pdf';
			}
		}
		catch (Throwable $e) {
			KLog::logException($e);
		}

		if (!$isConsumer) {
			// Business customers have no right of withdrawal, so the notice about its exception says nothing to them
			return;
		}

		$acceptance = ConfigboxLegalAcceptance::getForDocument('order', (int) $this->order->id);
		$madeToSpec = ($acceptance && $acceptance->made_to_spec_products) ? (array) json_decode((string) $acceptance->made_to_spec_products, true) : array();
		foreach ($this->lines as $line) {
			if (in_array((int) $line->product_id, array_map('intval', $madeToSpec), true)) {
				// Each product named once, also when it is ordered in two configurations
				$title = $this->getLineTitle($line);
				if (!in_array($title, $this->madeToSpecTitles, true)) {
					$this->madeToSpecTitles[] = $title;
				}
				$this->madeToSpecLineIds[] = (int) $line->id;
			}
		}

		// Where the consumer withdraws: online on the order's page, while there is something to withdraw from
		// (the goods: the order's delivery line is none)
		if (ConfigboxWithdrawal::isEnabled() && count($this->madeToSpecLineIds) < count($this->lines) - ($this->deliveryLineId ? 1 : 0)) {
			$this->withdrawalUrl = $this->buttonUrl;
			// %s the days, {link}…{/link} the words that link to the order's page (part 'legal', ConfigboxLegalAcceptance::linkMarkedText())
			$this->withdrawalNote = $this->madeToSpecLineIds
				? KText::_('ORDER_MAIL_WITHDRAW_OTHERS_TEXT', 'You can withdraw from the contract for the other items within %s days of receiving them – online in {link}your customer area{/link}.')
				: KText::_('ORDER_MAIL_WITHDRAW_ALL_TEXT', 'You can withdraw from the contract within %s days of receiving the goods – online in {link}your customer area{/link}.');
		}
	}

	/**
	 * What is in the parcels that have left, and whether the rest follows - for orders packed in CBX.
	 *
	 * @param int $orderId
	 */
	protected function prepareParcels($orderId) {

		$this->isPartlyShipped = ((string) $this->order->status === 'partly_shipped');
		$dispatchOrder = ($this->kind === ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED) ? Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchOrders::class)->find($orderId) : null;

		if (!$dispatchOrder) {
			return;
		}

		$texts = Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchTexts::class);
		foreach ($dispatchOrder->getPackages('handed_over') as $package) {
			$this->parcelContents[] = array('number' => $package->trackingNumber, 'carrier' => $package->carrier, 'items' => $texts->getContents($dispatchOrder, $package->items));
		}
		$rest = $dispatchOrder->getPiecesToSend();
		$this->restFollows = ($this->isPartlyShipped && $rest) ? $texts->getContents($dispatchOrder, $rest) : '';
	}

	/**
	 * The method, and for an open order how it is paid: a bank transfer's details or the method's sentence.
	 */
	protected function preparePayment() {

		$key = (string) $this->order->payment_provider_key;
		$provider = ($key !== '') ? Commerce2PaymentProviderRegistry::getProvider($key) : null;
		$row = null;

		if ($key !== '') {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :key ORDER BY `published` DESC, `id` LIMIT 1", array('key' => $key));
			$row = $db->loadObject();
		}

		// The method's name in the recipient's language (the mail is written in it)
		$title = '';
		if ($row) {
			KenedoModel::getModel('ConfigboxModelPaymentProvider');
			$title = trim(ConfigboxModelPaymentProvider::getTitleForReader($row));
		}

		if ($title !== '') {
			$this->paymentMethod = $title;
		}
		elseif ($provider) {
			$this->paymentMethod = (string) $provider->getTitle();
		}
		elseif (!$this->isPaid && $key === '') {
			$this->paymentMethod = KText::_('COMMERCE2_CHECKOUT_ON_ACCOUNT_SHORT', 'On account');
		}

		if ($this->isPaid) {
			return;
		}

		// A bank transfer's details, as the order page shows them: from the latest attempt
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `raw_response` FROM `#__cbx_payment` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1", array('id' => (int) $this->order->id));
		$raw = $db->loadResult();
		$decoded = $raw ? json_decode((string) $raw, true) : null;

		if (is_array($decoded) && !empty($decoded['instructionsHtml'])) {
			$this->paymentDetails = $this->detailsFromHtml((string) $decoded['instructionsHtml']);
		}

		if (!$this->paymentDetails) {
			$note = ($provider && method_exists($provider, 'getPaymentNote')) ? (string) $provider->getPaymentNote($row ? Commerce2PaymentService::settingsOf($row) : new KStorage(array())) : '';
			if ($note === '' && $key === '') {
				$note = KText::_('ORDER_MAIL_ON_ACCOUNT', 'You pay on account – the invoice follows.');
			}
			// The store words it per method and order, as on the order page
			KenedoObserver::triggerEvent('onCbxPaymentNote', array(&$note, $key, $this->order));
			$this->paymentNote = (string) $note;
		}
	}

	/**
	 * A payment method's details (rows of label and value, ConfigboxPaymentProvider display()) as label/value pairs
	 * for a mail table; its free text as a first row without a label.
	 *
	 * @param string $html Provider-built, escaped
	 * @return array[] label, value - plain text
	 */
	protected function detailsFromHtml($html) {

		$details = array();
		$decode = function($text) {
			return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8'));
		};

		if (preg_match('#<p[^>]*class="commerce2-bank-intro"[^>]*>(.*?)</p>#s', $html, $match)) {
			$details[] = array('label' => '', 'value' => $decode($match[1]));
		}

		if (preg_match_all('#<span class="commerce2-bank-label">(.*?)</span>\s*<span class="commerce2-bank-value">(.*?)</span>#s', $html, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $m) {
				$details[] = array('label' => $decode($m[1]), 'value' => $decode($m[2]));
			}
		}

		if (!$details) {
			$text = $decode(preg_replace('#<(br|/p|/div)[^>]*>#i', "\n", $html));
			if ($text !== '') {
				$details[] = array('label' => '', 'value' => $text);
			}
		}

		return $details;
	}

	/**
	 * Subject, heading and what happens next - each in the order's state at sending, the store's own subject and
	 * text where it wrote them.
	 */
	protected function prepareTexts() {

		$number = (string) $this->order->order_number;

		switch ($this->kind) {

			case ConfigboxCommerce2OrderMail::CUSTOMER_RECEIVED:
				$subject = sprintf(KText::_('ORDER_MAIL_RECEIVED_SUBJECT', 'Your order %s'), $number);
				$name = isset($this->recipient['name']) ? trim((string) $this->recipient['name']) : '';
				$this->greetingText = ($name !== '')
					? sprintf(KText::_('ORDER_MAIL_CONFIRMS_CONTRACT_NAMED', 'Hello %1$s, we have received your order %2$s of %3$s. This e-mail confirms the contract.'), $name, $number, $this->orderDate)
					: sprintf(KText::_('ORDER_MAIL_CONFIRMS_CONTRACT', 'Hello, we have received your order %1$s of %2$s. This e-mail confirms the contract.'), $number, $this->orderDate);
				$this->deliveryCostsText = ((string) CbSettings::getInstance()->get('checkout_delivery_costs') === 'extra')
					? KText::_('CHECKOUT_DELIVERY_EXTRA', 'plus shipping')
					: KText::_('CHECKOUT_DELIVERY_INCLUDED', 'Included');
				// An order with a delivery method has its delivery among the lines, at its price
				if ($this->delivery) {
					$this->deliveryCostsText = '';
				}
				// Taken without a method (Settings, Shipping: "When no method fits the address"): the cost follows
				elseif ($this->deliveryLater) {
					$this->deliveryCostsText = KText::_('CHECKOUT_DELIVERY_EXTRA', 'plus shipping');
					$this->deliveryLaterNote = KText::_('CHECKOUT_DELIVERY_EXTRA_NOTE', 'We tell you the delivery cost before we ship, and you can still cancel then.');
				}
				if ($this->isPaid) {
					$this->heading = KText::_('ORDER_MAIL_RECEIVED_PAID_HEADING', 'Thank you for your order and your payment');
					$next = KText::_('ORDER_MAIL_RECEIVED_PAID_NEXT', 'We are preparing your order now and let you know when it is on its way.');
				}
				else {
					$this->heading = KText::_('ORDER_MAIL_RECEIVED_HEADING', 'Thank you for your order');
					$next = ($this->paymentDetails || $this->paymentNote === '')
						? KText::_('ORDER_MAIL_RECEIVED_OPEN_NEXT', 'Your payment is still open. We start on your order as soon as it has arrived – the details are below.')
						: $this->paymentNote.' '.KText::_('ORDER_MAIL_RECEIVED_OPEN_NOTE_NEXT', 'We let you know when your order is on its way.');
				}
				break;

			case ConfigboxCommerce2OrderMail::CUSTOMER_PAID:
				$subject = sprintf(KText::_('ORDER_MAIL_PAID_SUBJECT', 'Payment received for your order %s'), $number);
				$this->heading = KText::_('ORDER_MAIL_PAID_HEADING', 'Thank you – we have received your payment');
				$next = KText::_('ORDER_MAIL_PAID_NEXT', 'Your order is paid in full. We let you know when it is on its way.');
				break;

			case ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED:
				$subject = sprintf($this->isPartlyShipped ? KText::_('ORDER_MAIL_PARTLY_SHIPPED_SUBJECT', 'Part of your order %s is on its way') : KText::_('ORDER_MAIL_SHIPPED_SUBJECT', 'Your order %s is on its way'), $number);
				$this->heading = $this->isPartlyShipped ? KText::_('ORDER_MAIL_PARTLY_SHIPPED_HEADING', 'Part of your order is on its way') : KText::_('ORDER_MAIL_SHIPPED_HEADING', 'Your order is on its way');
				$next = ($this->trackingNumber !== '')
					? KText::_('ORDER_MAIL_SHIPPED_TRACKING_NEXT', 'It has left us. You can follow it with the tracking number below.')
					: KText::_('ORDER_MAIL_SHIPPED_NEXT', 'It has left us and will be with you soon.');
				break;

			case ConfigboxCommerce2OrderMail::CUSTOMER_CANCELLED:
				$subject = sprintf(KText::_('ORDER_MAIL_CANCELLED_SUBJECT', 'Your order %s is cancelled'), $number);
				$this->heading = KText::_('ORDER_MAIL_CANCELLED_HEADING', 'Your order is cancelled');
				$next = KText::_('ORDER_MAIL_CANCELLED_NEXT', 'We will not go on with it. If you have questions about it, please contact us.');
				break;

			case ConfigboxCommerce2OrderMail::STORE_PAID:
				$subject = sprintf(KText::_('ORDER_MAIL_STORE_PAID_SUBJECT', '%1$s: payment received, %2$s'), $number, $this->totalFormatted);
				$this->heading = sprintf(KText::_('ORDER_MAIL_STORE_PAID_HEADING', 'Order %s is paid'), $number);
				$next = '';
				break;

			default:
				$subject = sprintf(KText::_('ORDER_MAIL_STORE_NEW_SUBJECT', '%1$s: new order from %2$s, %3$s'), $number, ($this->customerLabel !== '') ? $this->customerLabel : '—', $this->totalFormatted);
				$this->heading = sprintf(KText::_('ORDER_MAIL_STORE_NEW_HEADING', 'New order %s'), $number);
				$next = '';
				break;
		}

		// Somebody approved it, or the store accepted an AI agent's order: said here, the other mail stepped back
		if ($this->context) {
			$this->contextText = ($this->context['reason'] === 'agent')
				? KText::_('ORDER_MAIL_CONTEXT_AGENT', 'We have accepted the order your AI agent placed.')
				: (($this->approvedBy !== '') ? sprintf(KText::_('ORDER_MAIL_CONTEXT_APPROVED', '%s approved it.'), $this->approvedBy) : '');
			$this->contextNote = (string) $this->context['note'];
		}

		// The store's mail alone says it, and says it whatever text the store wrote
		if (ConfigboxCommerce2OrderMail::isStoreKind($this->kind)) {
			$this->paidTwiceText = ConfigboxCommerce2Provisional::getPaidTwiceText($this->order);
		}

		// The store's own words, with its placeholders
		$language = KText::getLanguageTag();
		$values = array(
			'{order_number}' => $number,
			'{name}'         => isset($this->recipient['name']) ? (string) $this->recipient['name'] : '',
			'{customer}'     => $this->customerLabel,
			'{total}'        => $this->totalFormatted,
			'{shop_name}'    => ConfigboxInvitationHelper::getStoreName(),
		);

		$storeSubject = ConfigboxCommerce2OrderMail::getStoreText($this->kind, 'subject', $language);
		$storeText = ConfigboxCommerce2OrderMail::getStoreText($this->kind, 'text', $language);

		$this->subject = ($storeSubject !== '') ? strtr($storeSubject, $values) : $subject;
		$this->nextText = ($storeText !== '') ? ConfigboxMailHelper::fillPlaceholders($storeText, $values) : $next;
	}

	/**
	 * The mail as plain text - for the event and the test seam.
	 *
	 * @return string
	 */
	public function getPlainText() {

		$lines = array($this->heading);

		if ($this->greetingText !== '') {
			$lines[] = $this->greetingText;
		}
		if ($this->contextText !== '') {
			$lines[] = $this->contextText;
		}
		if ($this->contextNote !== '') {
			$lines[] = $this->contextNote;
		}
		if ($this->nextText !== '') {
			$lines[] = $this->nextText;
		}

		$lines[] = '';
		$lines[] = $this->order->order_number.' · '.$this->orderDate.' · '.$this->totalFormatted;
		if ($this->delivery) {
			$lines[] = Cbx::get(DeliveryLines::class)->getLineTitle($this->delivery).' · '.$this->getDeliveryPriceText();
			if ($this->delivery->isPickup && $this->delivery->pickupAddress !== '') {
				$lines[] = KText::_('CBX_DELIVERY_PICKUP_AT', 'Pick-up at').': '.implode(' · ', array_filter(array($this->delivery->pickupAddress, $this->delivery->pickupNote)));
			}
			elseif ($this->delivery->note !== '') {
				$lines[] = $this->delivery->note;
			}
		}
		elseif ($this->deliveryLaterNote !== '') {
			$lines[] = KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery').': '.$this->deliveryCostsText.'. '.$this->deliveryLaterNote;
		}

		if ($this->buttonUrl !== '') {
			$lines[] = $this->buttonLabel.': '.$this->buttonUrl;
		}

		if ($this->showLegal) {
			$lines[] = '';
			foreach ($this->sellerFacts as $label => $value) {
				$lines[] = $label.': '.$value;
			}
			if ($this->madeToSpecTitles) {
				$lines[] = KText::_('MADE_TO_SPEC_CHECKOUT_NOTICE', 'These products are made to your specification. The right of withdrawal doesn\'t apply to them:').' '.implode(', ', $this->madeToSpecTitles);
			}
			$lines[] = '';
			$lines[] = $this->legalHeading.': '.$this->legalAttachedNote;
			if ($this->legalFileNames) {
				$lines[] = implode(', ', $this->legalFileNames);
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * @param object $line
	 * @return bool Whether the line is the order's delivery (part 'lines': no quantity, the carrier and the time instead)
	 */
	public function isDeliveryLine($line) {
		return $this->deliveryLineId !== 0 && (int) $line->id === $this->deliveryLineId;
	}

	/**
	 * @return string What stands under the delivery line: the carrier and how long it takes, or where to pick up
	 */
	public function getDeliveryFactsText() {
		return $this->delivery ? implode(' · ', Cbx::get(DeliveryTexts::class)->getFacts($this->delivery)) : '';
	}

	/**
	 * @return string The delivery's price with tax as the order has it, "Free" for none
	 */
	public function getDeliveryPriceText() {
		if (!$this->delivery) {
			return '';
		}
		$gross = $this->delivery->net + $this->delivery->tax;
		return ($gross == 0.0) ? KText::_('CBX_DELIVERY_FREE', 'Free') : cbdocprice($gross, $this->order);
	}

	/**
	 * The address block of where the order goes (part 'addresses'): the delivery address, or for a pick-up where
	 * and when it is collected.
	 *
	 * @return array Label, lines
	 */
	public function getDeliveryAddressBlock() {
		if ($this->delivery && $this->delivery->isPickup && $this->delivery->pickupAddress !== '') {
			return array(KText::_('CBX_DELIVERY_PICKUP_AT', 'Pick-up at'), array_values(array_filter(array($this->delivery->pickupAddress, $this->delivery->pickupNote))));
		}
		return array(KText::_('ORDER_MAIL_DELIVERY', 'Delivery address'), $this->getAddressLines($this->shippingSnapshot));
	}

	/**
	 * @param object $line
	 * @return string The product's name as frozen with the line
	 */
	public function getLineTitle($line) {
		$snap = json_decode((string) $line->product_snapshot, true);
		return (is_array($snap) && !empty($snap['title'])) ? (string) $snap['title'] : ('#'.(int) $line->id);
	}

	/**
	 * @param object $line
	 * @return string "Ships in N days" as the checkout said it (frozen with the line), '' where the product named no time
	 */
	public function getLineDispatchText($line) {
		$snap = json_decode((string) $line->product_snapshot, true);
		$days = (is_array($snap) && isset($snap['dispatch_time'])) ? (int) $snap['dispatch_time'] : 0;
		return ($days > 0) ? sprintf(KText::_('PRICEBAR_DISPATCH_DAYS', 'Ships in %s days'), $days) : '';
	}

	/**
	 * @param object $line
	 * @return string The line's configuration code; '' for none, and in a customer's mail while the setting
	 *                `show_configuration_code` is off
	 */
	public function getLineCode($line) {
		if (!ConfigboxCommerce2OrderMail::isStoreKind($this->kind) && CbSettings::getInstance()->get('show_configuration_code') != '1') {
			return '';
		}
		return isset($line->configuration_code) ? (string) $line->configuration_code : '';
	}

	/**
	 * All codes of the order in one text, for the store's short mail: the codes alone, or with the products' names when
	 * there are several lines.
	 *
	 * @return string '' for none
	 */
	public function getCodesText() {
		$codes = array();
		foreach ($this->lines as $line) {
			$code = $this->getLineCode($line);
			if ($code !== '') {
				$codes[] = (count($this->lines) > 1) ? $this->getLineTitle($line).': '.$code : $code;
			}
		}
		return implode(', ', $codes);
	}

	/**
	 * The selections of a line the order page shows, as plain texts - the first ones up to the store's number, and
	 * how many more.
	 *
	 * @param object $line
	 * @return array shown (string[]), more (int)
	 */
	public function getLineSelections($line) {

		$texts = array();

		foreach (isset($this->selectionsByLine[$line->id]) ? $this->selectionsByLine[$line->id] : array() as $item) {
			$text = trim((string) $item['answer']);
			if ($text !== '') {
				$texts[] = $text;
			}
		}

		$limit = (int) ConfigboxSelectionList::getLimit();

		if ($limit > 0 && count($texts) > $limit) {
			return array('shown' => array_slice($texts, 0, $limit), 'more' => count($texts) - $limit);
		}

		return array('shown' => $texts, 'more' => 0);
	}

	/**
	 * @param array|null $snap A decoded address snapshot
	 * @return string[] Its lines, plain text
	 */
	public function getAddressLines($snap) {

		if (empty($snap)) {
			return array();
		}

		$lines = ConfigboxCountryHelper::getAddressNameLines(isset($snap['recipient_name']) ? $snap['recipient_name'] : '', isset($snap['organization']) ? $snap['organization'] : '');

		foreach (array('line1', 'line2') as $key) {
			if (!empty($snap[$key])) {
				$lines[] = (string) $snap[$key];
			}
		}

		$city = trim((isset($snap['postal_code']) ? $snap['postal_code'] : '').' '.(isset($snap['city']) ? $snap['city'] : ''));
		if ($city !== '') {
			$lines[] = $city;
		}

		$region = ConfigboxCountryHelper::getRegionLine(isset($snap['country_code']) ? $snap['country_code'] : '', isset($snap['subdivision_code']) ? $snap['subdivision_code'] : '');
		if ($region !== '') {
			$lines[] = $region;
		}

		// The fields the store added to the address
		$lines = array_merge($lines, ConfigboxAddressStoreFields::getSnapshotLines($snap));

		return array_values(array_filter($lines, 'strlen'));
	}

	/**
	 * @param mixed $json
	 * @return array|null
	 */
	protected function decode($json) {
		if (empty($json)) {
			return null;
		}
		$decoded = json_decode((string) $json, true);
		return is_array($decoded) ? $decoded : null;
	}

}
