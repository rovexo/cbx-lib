<?php
defined('CB_VALID_ENTRY') or die();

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
class ConfigboxViewCommerce2Ordermail extends KenedoView {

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
				$note = KText::_('ORDER_MAIL_ON_ACCOUNT', 'You pay on account - the invoice follows.');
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
				if ($this->isPaid) {
					$this->heading = KText::_('ORDER_MAIL_RECEIVED_PAID_HEADING', 'Thank you - we have received your order and your payment');
					$next = KText::_('ORDER_MAIL_RECEIVED_PAID_NEXT', 'We are preparing your order now and let you know when it is on its way.');
				}
				else {
					$this->heading = KText::_('ORDER_MAIL_RECEIVED_HEADING', 'Thank you - we have received your order');
					$next = ($this->paymentDetails || $this->paymentNote === '')
						? KText::_('ORDER_MAIL_RECEIVED_OPEN_NEXT', 'Your payment is still open. We start on your order as soon as it has arrived - the details are below.')
						: $this->paymentNote.' '.KText::_('ORDER_MAIL_RECEIVED_OPEN_NOTE_NEXT', 'We let you know when your order is on its way.');
				}
				break;

			case ConfigboxCommerce2OrderMail::CUSTOMER_PAID:
				$subject = sprintf(KText::_('ORDER_MAIL_PAID_SUBJECT', 'Payment received for your order %s'), $number);
				$this->heading = KText::_('ORDER_MAIL_PAID_HEADING', 'Thank you - we have received your payment');
				$next = KText::_('ORDER_MAIL_PAID_NEXT', 'Your order is paid in full. We let you know when it is on its way.');
				break;

			case ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED:
				$subject = sprintf(KText::_('ORDER_MAIL_SHIPPED_SUBJECT', 'Your order %s is on its way'), $number);
				$this->heading = KText::_('ORDER_MAIL_SHIPPED_HEADING', 'Your order is on its way');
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

		if ($this->buttonUrl !== '') {
			$lines[] = $this->buttonLabel.': '.$this->buttonUrl;
		}

		return implode("\n", $lines);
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
