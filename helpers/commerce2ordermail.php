<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * ConfigboxCommerce2OrderMail - the e-mails of a Commerce order (#__cbx_order).
 *
 * WHICH MAILS (KINDS)
 *   customer_received   the order came in - always, at once, also for an invoice or a payment still open; with
 *                       the payment already in when it came with the order (then no second mail)
 *   customer_paid       the payment arrived later (bank transfer marked paid, Pay now on an order on account)
 *   customer_shipped    the order's status became `shipped`
 *   customer_cancelled  the order's status became `cancelled`
 *   store_new_order     to the store's "Email Sales" address: a new order, how much, paid or open
 *   store_paid          to the same address: the payment of an order arrived later
 * Each can be switched off and its subject and text changed in Settings, Order e-mails (ConfigboxCommerce2OrderMailSettings);
 * a switch nobody set is on - for new and for existing shops.
 *
 * WHEN - THE REAL MOMENTS. An order is reported where it becomes real: Commerce2FreezeService::freeze() for an
 * order (not a provisional one), Commerce2ConvertService::convert() (an accepted quote - by the buyer, an approver,
 * the store, an AI agent), and ConfigboxCommerce2Provisional::finishPromotion() (a provisional order whose online
 * payment succeeded). A provisional order (P- number, waiting for its money) gets no mail. The callers change the
 * order right after (the checkout's addresses, the approver, the payment method), so the mails are not written
 * there: the moments are collected and the mails written once the request is done (flush(), at shutdown), from
 * the order as it is then. An order that was made and paid in the same request (the online checkout) gets ONE
 * mail that says both.
 *
 * ONCE ONLY. #__cbx_order_mail holds a row per order and kind (UNIQUE): a mail is claimed by inserting its row,
 * so the confirm and the webhook of one payment cannot both send. A failed mail is logged and marked `failed`; it
 * never breaks or delays the order. Orders from before this feature have no rows and get no mails afterwards
 * (the later kinds go only to orders whose arrival was handled here).
 *
 * FOR WHOM (getCustomerRecipient())
 *   - the person who placed the order (its author): a buyer, a sales partner's person ordering for a customer (the
 *     partner's customer gets nothing), the requester of a company approval, the owner of an AI agent's account;
 *   - an order the store's staff placed for a customer: the customer;
 *   - an order from a purchasing system (source punchout): no customer mail - the purchasing system gets its own
 *     documents - but the store still gets its mail.
 * In the person's language and time zone; amounts in the order's currency, as the order shows them.
 *
 * SILENT. Orders a host shop's checkout places (Magento - the host mails them), imported orders, and while the
 * sample data is seeded ($suspended).
 *
 * NOT TWICE. The approval mail "quote X is ordered" and the AI agent's "your order is accepted" announce the same
 * moment: they step back while the order mail goes (takeOver()), and the order mail names who approved.
 *
 * CUSTOMIZABLE. The body is the view commerce2ordermail (templates default and store, parts summary, lines,
 * totals, addresses, payment); KenedoObserver events (docs/customization/com_configbox_events_and_observers.md):
 *   onConfigboxCommerceOrderCreated($orderId, $how)    how: order (checkout), quote (an accepted quote), paid (promoted)
 *   onConfigboxCommerceOrderPaid($orderId, $providerKey)
 *   onConfigboxCommerceBeforeOrderMail(&$mail)         $mail: kind, orderId, to (string[]), subject, html, text, send
 *                                                     (false: not sent), attachPdf (the order PDF), attachLegal (the
 *                                                     order confirmation's PDFs of the terms, the withdrawal policy and
 *                                                     the model form, ConfigboxLegalPdf), attachments (files of your
 *                                                     own) - change recipients, subject and text
 *
 * @see docs/technical/com_configbox_emails.md
 */
class ConfigboxCommerce2OrderMail {

	const CUSTOMER_RECEIVED  = 'customer_received';
	const CUSTOMER_PAID      = 'customer_paid';
	const CUSTOMER_SHIPPED   = 'customer_shipped';
	const CUSTOMER_CANCELLED = 'customer_cancelled';
	const STORE_NEW_ORDER    = 'store_new_order';
	const STORE_PAID         = 'store_paid';

	/** @var bool No order mails at all while true (the sample data seeder) */
	public static $suspended = false;

	/** @var array[] Every mail of this request, for the test seam: kind, orderId, to, subject, html, text, sent */
	public static $dispatched = array();

	/** @var array[] order id => what happened to it in this request: created (how), paid, status (to), takeOver */
	protected static $queue = array();

	/** @var bool */
	protected static $flushRegistered = false;

	// ================================================================================================
	// Vocabulary
	// ================================================================================================

	/**
	 * @return string[] kind => what it is, in the back office's words
	 */
	public static function getKinds() {
		return array(
			self::CUSTOMER_RECEIVED  => KText::_('ORDER_MAIL_KIND_CUSTOMER_RECEIVED', 'To the customer: order received'),
			self::CUSTOMER_PAID      => KText::_('ORDER_MAIL_KIND_CUSTOMER_PAID', 'To the customer: payment received'),
			self::CUSTOMER_SHIPPED   => KText::_('ORDER_MAIL_KIND_CUSTOMER_SHIPPED', 'To the customer: order shipped'),
			self::CUSTOMER_CANCELLED => KText::_('ORDER_MAIL_KIND_CUSTOMER_CANCELLED', 'To the customer: order cancelled'),
			self::STORE_NEW_ORDER    => KText::_('ORDER_MAIL_KIND_STORE_NEW_ORDER', 'To you: new order'),
			self::STORE_PAID         => KText::_('ORDER_MAIL_KIND_STORE_PAID', 'To you: payment received'),
		);
	}

	/**
	 * @param string $kind
	 * @return bool Whether the mail goes to the store (else to the customer)
	 */
	public static function isStoreKind($kind) {
		return strpos((string) $kind, 'store_') === 0;
	}

	/**
	 * @param string $kind
	 * @return bool Whether the store sends this mail (Settings, Order e-mails) - on unless switched off
	 */
	public static function isEnabled($kind) {
		return ConfigboxCommerce2Settings::get('order_mail_'.$kind, '1') !== '0';
	}

	/**
	 * The store's own subject or text of a mail in a language, '' for the built-in one.
	 *
	 * @param string $kind
	 * @param string $part subject | text
	 * @param string $languageTag
	 * @return string
	 */
	public static function getStoreText($kind, $part, $languageTag) {
		return trim((string) ConfigboxCommerce2Settings::get('order_mail_'.$kind.'_'.$part.'_'.$languageTag, ''));
	}

	/**
	 * The built-in subject of a mail, with its placeholders - what the settings show in grey.
	 *
	 * @param string $kind
	 * @return string
	 */
	public static function getDefaultSubject($kind) {
		switch ($kind) {
			case self::CUSTOMER_RECEIVED:  return sprintf(KText::_('ORDER_MAIL_RECEIVED_SUBJECT', 'Your order %s'), '{order_number}');
			case self::CUSTOMER_PAID:      return sprintf(KText::_('ORDER_MAIL_PAID_SUBJECT', 'Payment received for your order %s'), '{order_number}');
			case self::CUSTOMER_SHIPPED:   return sprintf(KText::_('ORDER_MAIL_SHIPPED_SUBJECT', 'Your order %s is on its way'), '{order_number}');
			case self::CUSTOMER_CANCELLED: return sprintf(KText::_('ORDER_MAIL_CANCELLED_SUBJECT', 'Your order %s is cancelled'), '{order_number}');
			case self::STORE_PAID:         return sprintf(KText::_('ORDER_MAIL_STORE_PAID_SUBJECT', '%1$s: payment received, %2$s'), '{order_number}', '{total}');
			default:                       return sprintf(KText::_('ORDER_MAIL_STORE_NEW_SUBJECT', '%1$s: new order from %2$s, %3$s'), '{order_number}', '{customer}', '{total}');
		}
	}

	/**
	 * A text under the heading to start from - what "Show the built-in text" in the settings puts into the field.
	 * The order-received mail's own sentence follows the order's payment (paid, open with its details, on
	 * account); a store's text stands in all of them, so this is the sentence that fits every one. '' for the
	 * store's mails, which have none.
	 *
	 * @param string $kind
	 * @return string
	 */
	public static function getDefaultText($kind) {
		switch ($kind) {
			// The one sentence that fits every state of the payment (the payment block below says the rest)
			case self::CUSTOMER_RECEIVED:  return KText::_('ORDER_MAIL_RECEIVED_OPEN_NOTE_NEXT', 'We let you know when your order is on its way.');
			case self::CUSTOMER_PAID:      return KText::_('ORDER_MAIL_PAID_NEXT', 'Your order is paid in full. We let you know when it is on its way.');
			case self::CUSTOMER_SHIPPED:   return KText::_('ORDER_MAIL_SHIPPED_NEXT', 'It has left us and will be with you soon.');
			case self::CUSTOMER_CANCELLED: return KText::_('ORDER_MAIL_CANCELLED_NEXT', 'We will not go on with it. If you have questions about it, please contact us.');
			// The store's mails have no text under the heading
			default:                       return '';
		}
	}

	/**
	 * Runs something in another language and comes back to the current one.
	 *
	 * @param string   $languageTag
	 * @param callable $callback
	 * @return mixed What the callback returned
	 */
	public static function inLanguage($languageTag, $callback) {

		$current = (string) KText::getLanguageTag();

		if ((string) $languageTag === '' || (string) $languageTag === $current) {
			return $callback();
		}

		KText::setLanguage((string) $languageTag);

		try {
			return $callback();
		}
		finally {
			KText::setLanguage($current);
		}
	}

	/**
	 * The placeholders a store's subject and text may hold.
	 *
	 * @return string[] placeholder => meaning
	 */
	public static function getPlaceholders() {
		return array(
			'{order_number}' => KText::_('ORDER_MAIL_PLACEHOLDER_NUMBER', 'the order number'),
			'{name}'         => KText::_('ORDER_MAIL_PLACEHOLDER_NAME', 'the name of the person the mail goes to'),
			'{customer}'     => KText::_('ORDER_MAIL_PLACEHOLDER_CUSTOMER', 'who ordered, with the company'),
			'{total}'        => KText::_('ORDER_MAIL_PLACEHOLDER_TOTAL', 'the order total'),
			'{shop_name}'    => KText::_('ORDER_MAIL_PLACEHOLDER_SHOP', 'the name of your shop'),
		);
	}

	// ================================================================================================
	// The moments
	// ================================================================================================

	/**
	 * An order became real. Its mails are written once the request is done (flush()); inside a transaction only
	 * once that is committed - a rollback takes the moment back.
	 *
	 * @param int    $orderId
	 * @param string $how order | quote | paid
	 */
	public static function orderCreated($orderId, $how) {
		self::note((int) $orderId, 'created', (string) $how);
		self::afterCommit(function() use ($orderId, $how) {
			KenedoObserver::triggerEvent('onConfigboxCommerceOrderCreated', array((int) $orderId, (string) $how));
		});
	}

	/**
	 * An order's payment arrived (Commerce2PaymentService::applyOutcome(), after its commit).
	 *
	 * @param int    $orderId
	 * @param string $providerKey
	 */
	public static function paymentReceived($orderId, $providerKey) {
		self::note((int) $orderId, 'paid', (string) $providerKey);
		KenedoObserver::triggerEvent('onConfigboxCommerceOrderPaid', array((int) $orderId, (string) $providerKey));
	}

	/**
	 * An order's status changed (ConfigboxModelSalesOrder::store()). Shipped and cancelled have mails.
	 *
	 * @param int    $orderId
	 * @param string $from
	 * @param string $to
	 */
	public static function statusChanged($orderId, $from, $to) {
		if ($from !== $to && in_array($to, array('shipped', 'cancelled'), true)) {
			self::note((int) $orderId, 'status', (string) $to);
		}
	}

	/**
	 * Another mail about the same moment asks whether the order mail says it already - the approval's "quote X is
	 * ordered", the AI agent's "your order is accepted". When the order mail goes to that person, it carries the
	 * other mail's facts (who approved, their note) and the other mail is not sent.
	 *
	 * @param int    $orderId
	 * @param int    $partyId The party the other mail would go to
	 * @param string $reason  approval | agent
	 * @param string $note    What the decider wrote, '' for nothing
	 * @return bool true: the order mail tells them - do not send yours
	 */
	public static function takeOver($orderId, $partyId, $reason, $note = '') {

		try {

			$order = self::getOrder($orderId);

			if (!$order || self::isSilent($order) || !self::isEnabled(self::CUSTOMER_RECEIVED) || self::hasRow((int) $orderId, self::CUSTOMER_RECEIVED)) {
				return false;
			}

			$recipient = self::getCustomerRecipient($order);

			if (!$recipient || (int) $recipient['partyId'] !== (int) $partyId) {
				return false;
			}

			self::note((int) $orderId, 'takeOver', array('reason' => (string) $reason, 'note' => trim((string) $note)));

			return true;
		}
		catch (Throwable $e) {
			KLog::log('Could not check the order mail of order '.(int) $orderId.': '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * @param callable $work Runs once the outermost transaction is committed (at once without one)
	 */
	protected static function afterCommit($work) {
		KenedoPlatform::getDb()->deferUntilCommit($work);
	}

	/**
	 * @param int    $orderId
	 * @param string $what created | paid | status | takeOver
	 * @param mixed  $value
	 */
	protected static function note($orderId, $what, $value) {

		if (self::$suspended || $orderId <= 0) {
			return;
		}

		$add = function() use ($orderId, $what, $value) {

			if (!isset(self::$queue[$orderId])) {
				self::$queue[$orderId] = array();
			}

			self::$queue[$orderId][$what] = $value;

			// The kernel's queue, which the platforms' registerShutdownFunction() feeds too, but under a name.
			// KSession does the same. Under its name it waits once, however many orders this request touches.
			self::$flushRegistered = true;
			Cbx::get(Kernel::class)->atEndOfRequest(array('ConfigboxCommerce2OrderMail', 'flush'), 'order mails');
		};

		// The creation inside a transaction counts once it is committed; everything else at once
		if ($what === 'created') {
			self::afterCommit($add);
		}
		else {
			$add();
		}
	}

	// ================================================================================================
	// Writing and sending
	// ================================================================================================

	/**
	 * Sends the mails of everything that happened to orders in this request. Runs at the end of the request; may be called
	 * earlier (the CLI, tests) - what it sent is not sent again.
	 */
	public static function flush() {

		$queue = self::$queue;
		self::$queue = array();

		foreach ($queue as $orderId => $events) {

			try {
				self::sendForEvents((int) $orderId, $events);
			}
			catch (Throwable $e) {
				KLog::log('The e-mails of Commerce order '.(int) $orderId.' failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine(), 'error');
			}
		}
	}

	/**
	 * @param int   $orderId
	 * @param array $events
	 */
	protected static function sendForEvents($orderId, array $events) {

		$order = self::getOrder($orderId);

		// Every new order has its record of the texts that applied: an assistant's or an integration's order gets it
		// here, the checkout has written its own already (ConfigboxLegalAcceptance::recordIfMissing())
		if ($order && isset($events['created'])) {
			ConfigboxLegalAcceptance::recordIfMissing($order);
		}

		if (!$order || self::isSilent($order)) {
			return;
		}

		$context = isset($events['takeOver']) ? $events['takeOver'] : null;

		if (isset($events['created'])) {
			// The access e-mail of an account made in the checkout (nothing for anybody else)
			ConfigboxGuestAccount::sendOwedMail((int) $order->customer_party_id);
			// The payment that came with the order is in this mail - no second one.
			self::send($order, self::CUSTOMER_RECEIVED, $context);
			self::send($order, self::STORE_NEW_ORDER);
		}
		elseif (isset($events['paid']) && self::isKnown($orderId)) {
			self::send($order, self::CUSTOMER_PAID);
			self::send($order, self::STORE_PAID);
		}

		if (isset($events['status']) && self::isKnown($orderId)) {
			self::send($order, ($events['status'] === 'shipped') ? self::CUSTOMER_SHIPPED : self::CUSTOMER_CANCELLED);
		}
	}

	/**
	 * Sends a mail of an order again, from the back office - whatever the switch says, to whom it goes now.
	 *
	 * @param int    $orderId
	 * @param string $kind
	 * @return array ok (bool), message (string, for the back office)
	 */
	public static function resend($orderId, $kind) {

		$order = self::getOrder($orderId);

		if (!$order || !isset(self::getKinds()[$kind])) {
			return array('ok' => false, 'message' => KText::_('ORDER_MAIL_RESEND_UNKNOWN', 'There is no such e-mail for this order.'));
		}

		if (ConfigboxCommerce2Provisional::isProvisional($order)) {
			return array('ok' => false, 'message' => KText::_('ORDER_MAIL_RESEND_PROVISIONAL', 'This order waits for its payment - there is nothing to send yet.'));
		}

		if (!self::appliesTo($order, $kind)) {
			return array('ok' => false, 'message' => KText::_('ORDER_MAIL_RESEND_NOT_NOW', 'This e-mail does not fit the order as it is now.'));
		}

		$result = self::send($order, $kind, null, true);

		if ($result === 'sent') {
			return array('ok' => true, 'message' => KText::_('ORDER_MAIL_RESENT', 'The e-mail was sent again.'));
		}

		return array('ok' => false, 'message' => ($result === 'nobody')
			? KText::_('ORDER_MAIL_RESEND_NOBODY', 'This e-mail has nobody to go to - the person has no e-mail address, or the order came from a purchasing system.')
			: KText::_('ORDER_MAIL_RESEND_FAILED', 'The e-mail could not be sent. The log says why.'));
	}

	/**
	 * Whether a mail fits the order as it is - the payment mails a paid order, the shipping mail a shipped one.
	 * The back office offers Send again only for these.
	 *
	 * @param object $order
	 * @param string $kind
	 * @return bool
	 */
	public static function appliesTo($order, $kind) {
		switch ($kind) {
			case self::CUSTOMER_PAID:
			case self::STORE_PAID:
				return (int) $order->paid === 1;
			case self::CUSTOMER_SHIPPED:
				// A part of the order may be on its way before the whole order counts as shipped
				return in_array((string) $order->status, array('partly_shipped', 'shipped', 'completed'), true)
					|| ((string) $order->status !== 'cancelled' && Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrder((int) $order->id));
			case self::CUSTOMER_CANCELLED:
				return (string) $order->status === 'cancelled';
			default:
				return true;
		}
	}

	/**
	 * Writes and sends one mail of an order, once.
	 *
	 * @param object     $order   The #__cbx_order row
	 * @param string     $kind
	 * @param array|null $context takeOver(): reason, note
	 * @param bool       $again   The back office's Send again: no claim, no switch
	 * @return string sent | failed | off | nobody | taken
	 */
	protected static function send($order, $kind, $context = null, $again = false) {

		$orderId = (int) $order->id;
		$isStore = self::isStoreKind($kind);

		$recipient = $isStore ? self::getStoreRecipient() : self::getCustomerRecipient($order);
		$address = $recipient ? (string) $recipient['email'] : '';

		if (!$again) {

			// The claim: one row per order and kind, whoever comes first
			if (!self::claim($orderId, $kind, $address)) {
				return 'taken';
			}

			if (!self::isEnabled($kind)) {
				self::finish($orderId, $kind, 'skipped', 'switched off');
				return 'off';
			}
		}

		if (!$recipient) {
			if (!$again) {
				self::finish($orderId, $kind, 'skipped', ($order->source === 'punchout') ? 'purchasing system' : 'no address');
			}
			return 'nobody';
		}

		$sent = false;
		$languageBefore = KText::getLanguageTag();

		try {

			if ($recipient['language'] !== '' && $recipient['language'] !== $languageBefore) {
				KText::setLanguage($recipient['language']);
			}

			$zone = (string) $recipient['zone'];
			KenedoTimeHelper::setOutputTimeZoneResolver(function() use ($zone) {
				return $zone;
			});

			$mail = self::compose($order, $kind, $recipient, $context);
			$mail['to'] = array($address);
			$mail['send'] = true;
			$mail['attachments'] = array();
			// The order confirmation as a PDF, where the customer's group gets its quotes as PDFs by e-mail
			$mail['attachPdf'] = ($kind === self::CUSTOMER_RECEIVED) && self::groupAttachesPdf((int) $recipient['partyId']);
			// The legal texts the customer accepted, as PDFs - the durable copy of the contract terms (ConfigboxLegalPdf)
			$mail['attachLegal'] = ($kind === self::CUSTOMER_RECEIVED);

			// A store changes the recipients, the subject or the text - or sends nothing (send = false)
			KenedoObserver::triggerEvent('onConfigboxCommerceBeforeOrderMail', array(&$mail));

			if (empty($mail['send']) || !$mail['to']) {
				if (!$again) {
					self::finish($orderId, $kind, 'skipped', 'stopped by an observer');
				}
				return 'off';
			}

			$sent = self::dispatch($mail);
		}
		catch (Throwable $e) {
			KLog::log('The "'.$kind.'" e-mail of Commerce order '.$orderId.' failed: '.$e->getMessage(), 'error');
		}
		finally {
			if (KText::getLanguageTag() !== $languageBefore) {
				KText::setLanguage($languageBefore);
			}
			ConfigboxTimeZoneHelper::resetCache();
		}

		if ($again) {
			self::noteResent($orderId, $kind, $address, $sent);
		}
		else {
			self::finish($orderId, $kind, $sent ? 'sent' : 'failed', '');
		}

		return $sent ? 'sent' : 'failed';
	}

	/**
	 * The mail: subject, the framed HTML and a plain text, from the view commerce2ordermail.
	 *
	 * @param object     $order
	 * @param string     $kind
	 * @param array      $recipient
	 * @param array|null $context
	 * @return array kind, orderId, subject, html, text
	 */
	public static function compose($order, $kind, array $recipient, $context = null) {

		$view = KenedoView::getView('ConfigboxViewCommerce2Ordermail');
		$view->kind = $kind;
		$view->orderId = (int) $order->id;
		$view->recipient = $recipient;
		$view->context = $context;
		$view->prepareTemplateVars();

		$html = $view->getViewOutput(self::isStoreKind($kind) ? 'store' : 'default');

		return array(
			'kind'    => $kind,
			'orderId' => (int) $order->id,
			'subject' => $view->subject,
			// A business order has no right of withdrawal: every one of its mails leaves the policy out of the footer, as the
			// confirmation's body does (ConfigboxWithdrawal::isConsumerOrder(), the buyer type the order was placed with)
			'html'    => ConfigboxMailHelper::frame($html, ConfigboxWithdrawal::isConsumerOrder(!empty($view->order) ? $view->order : $order) ? null : array('terms', 'privacy')),
			'text'    => $view->getPlainText(),
		);
	}

	/**
	 * @param array $mail
	 * @return bool Whether every recipient's mail went out
	 */
	protected static function dispatch(array $mail) {

		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$fromEmail = ($shopData && !empty($shopData->shopemailsales)) ? $shopData->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = ($shopData && !empty($shopData->shopname)) ? $shopData->shopname : KenedoPlatform::p()->getMailerFromName();

		if (empty($fromEmail)) {
			KLog::log('This site has no sender address configured - the order e-mail "'.$mail['subject'].'" was not sent.', 'error');
			return false;
		}

		$all = true;
		$attachment = !empty($mail['attachPdf']) ? self::writePdf((int) $mail['orderId']) : null;
		$legalFiles = !empty($mail['attachLegal']) ? self::writeLegalPdfs((int) $mail['orderId']) : array();
		// The store's own files (attachments in onConfigboxCommerceBeforeOrderMail) stay where they are
		$files = array_values(array_filter(array_merge(array($attachment), $legalFiles, isset($mail['attachments']) ? (array) $mail['attachments'] : array())));

		foreach ((array) $mail['to'] as $to) {

			$sent = false;

			try {
				$sent = (bool) KenedoPlatform::p()->sendEmail($fromEmail, $fromName, (string) $to, (string) $mail['subject'], (string) $mail['html'], true, NULL, NULL, $files ? $files : NULL);
			}
			catch (Throwable $e) {
				KLog::log('The order e-mail "'.$mail['subject'].'" to '.$to.' failed: '.$e->getMessage(), 'error');
			}

			if (!$sent) {
				KLog::log('The mailer did not accept the order e-mail "'.$mail['subject'].'" to '.$to.'.', 'error');
				$all = false;
			}

			self::$dispatched[] = array('kind' => $mail['kind'], 'orderId' => $mail['orderId'], 'to' => (string) $to, 'subject' => $mail['subject'], 'html' => $mail['html'], 'text' => $mail['text'], 'sent' => $sent, 'attachment' => $attachment ? basename($attachment) : '', 'legalAttachments' => array_map('basename', $legalFiles));
		}

		// Our own files and their folders (the legal PDFs share one): the files first, then each folder once
		$ownFiles = array_values(array_filter(array_merge(array($attachment), $legalFiles)));
		foreach ($ownFiles as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		foreach (array_unique(array_map('dirname', $ownFiles)) as $folder) {
			if (is_dir($folder) && !(new FilesystemIterator($folder))->valid()) {
				rmdir($folder);
			}
		}

		return $all;
	}

	/**
	 * Whether the person's customer group gets its documents as PDFs by e-mail (Customer groups: "Quote PDF attachment in notification", quotation_email) - the switch the classic notifications attach their PDF by.
	 *
	 * @param int $partyId
	 * @return bool
	 */
	protected static function groupAttachesPdf($partyId) {

		$cbUserIds = $partyId ? ConfigboxCommerce2Party::getCbUserIdsForParty((int) $partyId) : array();

		if (!$cbUserIds) {
			return false;
		}

		$group = ConfigboxUserHelper::getGroupData(ConfigboxUserHelper::getGroupId((int) reset($cbUserIds)));

		return $group && !empty($group->quotation_email);
	}

	/**
	 * The order confirmation's PDF in a folder of its own, named after the order number - removed after sending.
	 *
	 * @param int $orderId
	 * @return string|null Its path, null when it could not be made (the mail goes without it)
	 */
	protected static function writePdf($orderId) {

		try {
			$order = self::getOrder($orderId);
			$dir = KenedoPlatform::p()->getTmpPath().'/cbx-order-mail-'.bin2hex(random_bytes(8));
			if (!mkdir($dir, 0700, true)) {
				return null;
			}
			$path = $dir.'/'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $order->order_number).'.pdf';
			file_put_contents($path, Commerce2QuoteDocument::getOrderPdf($orderId));
			return $path;
		}
		catch (Throwable $e) {
			KLog::log('The PDF of Commerce order '.(int) $orderId.' could not be made for its e-mail: '.$e->getMessage(), 'error');
			return null;
		}
	}

	/**
	 * The order's PDFs of the legal texts (ConfigboxLegalPdf) in a folder of their own - removed after sending.
	 *
	 * @param int $orderId
	 * @return string[] Their paths; none when they could not be made (the mail goes without them)
	 */
	protected static function writeLegalPdfs($orderId) {

		try {
			$dir = KenedoPlatform::p()->getTmpPath().'/cbx-order-legal-'.bin2hex(random_bytes(8));
			if (!mkdir($dir, 0700, true)) {
				return array();
			}
			$paths = ConfigboxLegalPdf::writeFiles(self::getOrder($orderId), $dir);
			if (!$paths) {
				@rmdir($dir);
			}
			return $paths;
		}
		catch (Throwable $e) {
			KLog::log('The PDFs of the legal texts of Commerce order '.(int) $orderId.' could not be made for its e-mail: '.$e->getMessage(), 'error');
			return array();
		}
	}

	// ================================================================================================
	// Who
	// ================================================================================================

	/**
	 * Whom the customer's mails go to.
	 *
	 * @param object $order
	 * @return array|null partyId, email, name, language, zone - null for nobody (a purchasing system's order, no address)
	 */
	public static function getCustomerRecipient($order) {

		if ((string) $order->source === 'punchout') {
			return null;
		}

		$partyId = (int) $order->author_party_id;

		// Placed by the store's staff for a customer: the customer hears of it
		if ((int) $order->customer_party_id && (int) $order->customer_party_id !== $partyId && ConfigboxCommerce2Party::isStaffParty($partyId)) {
			$partyId = (int) $order->customer_party_id;
		}

		$party = Commerce2QuoteService::projectParty($partyId);
		$email = ($party && !empty($party['email'])) ? trim((string) $party['email']) : '';

		if ($email === '') {
			KLog::log('Commerce order '.$order->order_number.': the person it is for has no e-mail address - no customer e-mail.', 'warning');
			return null;
		}

		// Their account's language and time zone, when the address is their account's
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
		$userId = (int) $db->loadResult();
		$account = $userId ? ConfigboxApprovalRecipients::forAccountId($userId) : null;
		if (!$account || strcasecmp($account->email, $email) !== 0) {
			$account = ConfigboxApprovalRecipients::forAddress($email);
		}

		$language = (string) $account->language;
		if ($language === '') {
			$language = self::getShopLanguageOfParty($partyId);
		}

		return array(
			'partyId'  => $partyId,
			'email'    => $email,
			'name'     => (string) $party['name'],
			'language' => $language,
			'zone'     => (string) $account->zone,
		);
	}

	/**
	 * The store's mails: to "Send the copies to" (Store information), else to "Email Sales", in the back office's
	 * language.
	 *
	 * @return array|null partyId (0), email, name, language, zone
	 */
	public static function getStoreRecipient() {

		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$email = ConfigboxStoreHelper::getCopiesEmail($shopData);

		if ($email === '') {
			return null;
		}

		return array(
			'partyId'  => 0,
			'email'    => $email,
			'name'     => (string) $shopData->shopname,
			'language' => (string) CbSettings::getInstance()->get('language_tag'),
			'zone'     => ConfigboxTimeZoneHelper::getZoneForEmail($email),
		);
	}

	/**
	 * @param int $partyId
	 * @return string The language of the person's shop account, '' for none
	 */
	protected static function getShopLanguageOfParty($partyId) {

		$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty((int) $partyId);

		if (!$cbUserIds) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `language_tag` FROM `#__cbx_users` WHERE `id` IN (".implode(',', array_map('intval', $cbUserIds)).") AND `language_tag` != '' ORDER BY `id` LIMIT 1");

		return (string) $db->loadResult();
	}

	// ================================================================================================
	// The order and its mail rows
	// ================================================================================================

	/**
	 * @param int $orderId
	 * @return object|null
	 */
	public static function getOrder($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		$order = $db->loadObject();
		return $order ? $order : null;
	}

	/**
	 * Orders that get no mails from here: provisional ones, those a host shop's checkout places (the host mails
	 * them), imported ones - and none while the sample data is seeded.
	 *
	 * @param object $order
	 * @return bool
	 */
	public static function isSilent($order) {
		return self::$suspended
			|| ConfigboxCommerce2Provisional::isProvisional($order)
			|| ConfigboxCommerce2Settings::hostOwnsCheckout()
			|| (string) $order->source === 'legacy_import';
	}

	/**
	 * The mails of an order so far, for the back office.
	 *
	 * @param int $orderId
	 * @return object[] kind => row (recipient, status, note, created_at, sent_at, resent_count, resent_at)
	 */
	public static function getLog($orderId) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_mail')) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_mail` WHERE `order_id` = :id ORDER BY `id`", array('id' => (int) $orderId));

		$log = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$log[(string) $row->kind] = $row;
		}

		return $log;
	}

	/**
	 * @param int $orderId
	 * @return bool Whether the order's arrival was handled here (it has mail rows) - only those get later mails
	 */
	protected static function isKnown($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_order_mail` WHERE `order_id` = :id", array('id' => (int) $orderId));
		return (int) $db->loadResult() > 0;
	}

	/**
	 * @param int    $orderId
	 * @param string $kind
	 * @return bool
	 */
	protected static function hasRow($orderId, $kind) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_order_mail` WHERE `order_id` = :id AND `kind` = :kind", array('id' => (int) $orderId, 'kind' => (string) $kind));
		return (int) $db->loadResult() > 0;
	}

	/**
	 * Whether a mail of an order will not come: switched off, stopped by the store's observer, nobody to send it to, or
	 * it failed. One not tried yet is still on its way.
	 *
	 * @param int    $orderId
	 * @param string $kind
	 * @return bool
	 */
	public static function didNotGoOut($orderId, $kind) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_order_mail` WHERE `order_id` = :id AND `kind` = :kind", array('id' => (int) $orderId, 'kind' => (string) $kind));
		return in_array((string) $db->loadResult(), array('skipped', 'failed'), true);
	}

	/**
	 * @param int    $orderId
	 * @param string $kind
	 * @param string $address
	 * @return bool Whether this request has the mail (it inserted the row)
	 */
	protected static function claim($orderId, $kind, $address) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_order_mail` (`order_id`, `kind`, `recipient`, `status`, `created_at`) VALUES (:order, :kind, :recipient, 'sending', :now)",
			array('order' => (int) $orderId, 'kind' => (string) $kind, 'recipient' => mb_substr((string) $address, 0, 255), 'now' => gmdate('Y-m-d H:i:s')));
		$db->query();
		return (int) $db->getAffectedRows() === 1;
	}

	/**
	 * @param int    $orderId
	 * @param string $kind
	 * @param string $status sent | failed | skipped
	 * @param string $note
	 */
	protected static function finish($orderId, $kind, $status, $note) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order_mail` SET `status` = :status, `note` = :note, `sent_at` = :sent WHERE `order_id` = :order AND `kind` = :kind",
			array('status' => $status, 'note' => mb_substr((string) $note, 0, 255), 'sent' => ($status === 'sent') ? gmdate('Y-m-d H:i:s') : null, 'order' => (int) $orderId, 'kind' => (string) $kind));
		$db->query();
	}

	/**
	 * @param int    $orderId
	 * @param string $kind
	 * @param string $address
	 * @param bool   $sent
	 */
	protected static function noteResent($orderId, $kind, $address, $sent) {

		$db = KenedoPlatform::getDb();
		$now = gmdate('Y-m-d H:i:s');

		if (!self::hasRow($orderId, $kind)) {
			self::claim($orderId, $kind, $address);
			self::finish($orderId, $kind, $sent ? 'sent' : 'failed', 'sent from the back office');
			return;
		}

		if ($sent) {
			$db->setPreparedQuery("UPDATE `#__cbx_order_mail` SET `resent_count` = `resent_count` + 1, `resent_at` = :now, `recipient` = :recipient, `status` = 'sent', `sent_at` = COALESCE(`sent_at`, :now2) WHERE `order_id` = :order AND `kind` = :kind",
				array('now' => $now, 'recipient' => mb_substr((string) $address, 0, 255), 'now2' => $now, 'order' => (int) $orderId, 'kind' => (string) $kind));
			$db->query();
		}
	}

	// ================================================================================================
	// Addresses
	// ================================================================================================

	/**
	 * The carriers whose tracking page the shipped mail links to: a name as stores write it in the order's Carrier
	 * field (compared without case, spaces or punctuation: "DHL Express" is dhlexpress) => the page, with {number}
	 * for the tracking number. A store adds or changes one in getTrackingUrl()'s event.
	 *
	 * @return string[]
	 */
	public static function getTrackingPages() {
		return array(
			'dhl'         => 'https://www.dhl.com/global-en/home/tracking/tracking-parcel.html?submit=1&tracking-id={number}',
			'dhlexpress'  => 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?submit=1&tracking-id={number}',
			'ups'         => 'https://www.ups.com/track?tracknum={number}',
			'dpd'         => 'https://tracking.dpd.de/status/en_US/parcel/{number}',
			'gls'         => 'https://gls-group.com/track/{number}',
			'usps'        => 'https://tools.usps.com/go/TrackConfirmAction?tLabels={number}',
			'canadapost'  => 'https://www.canadapost-postescanada.ca/track-reperage/en#/details/{number}',
			'fedex'       => 'https://www.fedex.com/fedextrack/?trknbr={number}',
			'post'        => 'https://www.post.at/s/sendungsdetails?snr={number}',
			'postat'      => 'https://www.post.at/s/sendungsdetails?snr={number}',
			'austrianpost'=> 'https://www.post.at/s/sendungsdetails?snr={number}',
			'osterreichischepost' => 'https://www.post.at/s/sendungsdetails?snr={number}',
		);
	}

	/**
	 * The carrier's tracking page for a shipment, '' when the carrier is not known (the mail shows the number
	 * without a link then).
	 *
	 * Event `onConfigboxCommerceTrackingUrl` (&$url, $carrier, $trackingNumber, $order): set or change the address,
	 * '' takes the link away.
	 *
	 * @param string $carrier
	 * @param string $trackingNumber
	 * @param object|null $order
	 * @return string
	 */
	public static function getTrackingUrl($carrier, $trackingNumber, $order = null) {

		$trackingNumber = trim((string) $trackingNumber);
		$url = '';

		if ($trackingNumber !== '') {
			$name = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower(trim((string) $carrier)));
			$name = preg_replace('#[^a-z0-9]#', '', $name);
			$pages = self::getTrackingPages();
			if ($name !== '' && isset($pages[$name])) {
				$url = str_replace('{number}', rawurlencode($trackingNumber), $pages[$name]);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxCommerceTrackingUrl', array(&$url, (string) $carrier, $trackingNumber, $order));

		return preg_match('#^https?://#i', (string) $url) ? (string) $url : '';
	}

	/**
	 * @param object $order
	 * @param int    $partyId Whose view of it
	 * @return string The order's storefront page, absolute, in the current language
	 */
	public static function getOrderUrl($order, $partyId) {
		return ConfigboxInvitationHelper::getStorefrontUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty('order', (int) $order->id, '', (int) $partyId), KText::getLanguageTag());
	}

	/**
	 * @param object $order
	 * @return string The order in the back office, absolute - '' where this platform's back-office address is not known here
	 */
	public static function getBackOfficeUrl($order) {

		$link = 'index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $order->id;

		return ConfigboxMailHelper::toSiteBase(Cbx::get(Urls::class)->getBackOfficeUrl($link));
	}

}
