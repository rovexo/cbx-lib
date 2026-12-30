<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxWithdrawal - the consumer's right of withdrawal for Commerce orders (EU Directive 2023/2673, the
 * "withdrawal function": since 19 June 2026 an online contract must be withdrawable with a clearly labelled button).
 *
 * WHERE: the customer area's order page offers "Withdraw from contract" (part 'withdrawal' of views/commerce2order) for
 * an order that getBlocker() lets through; a confirmation step comes first (the customer may add their own words), then
 * declareWithdrawal() records the declaration (#__cbx_order_withdrawal, one per order), confirms it to the customer by e-mail (a
 * durable medium) and tells the store. The back office shows it on the order (part 'withdrawal' of views/salesorder).
 * Nothing else happens by itself: the store handles the return and the refund.
 *
 * WHEN (getBlocker()): the store offers it (setting withdrawal_enabled), the order is a real one (not waiting for its
 * payment, not cancelled), not withdrawn already, not refunded in full (isRefundedInFull() - a partial refund keeps it
 * open), the buyer is a consumer (isConsumerOrder()), at least one line is not
 * made to the customer's specification (isProductMadeToSpec()), and the period has not ended: withdrawal_period_days
 * (14) from the order's dispatch plus the days for delivery (withdrawal_period_start 'delivery', getDeliveryDays() - before
 * dispatch the period has not started yet, withdrawing is possible all the same) or from the order's date ('order').
 *
 * THE DAYS FOR DELIVERY: for goods the law starts the period on the day the customer (or a person they name, not the
 * carrier) takes possession of them - Art. 9(2)(b) Directive 2011/83/EU, § 356(2) BGB, § 11(2) FAGG, reg. 30 UK CCR. No
 * rule sets a number of days for the way there; the store does not know the day of receipt, so it adds its own estimate
 * (setting withdrawal_delivery_days, 7) to the day the order was marked as shipped. An observer can decide it per order
 * from the carrier's data.
 *
 * MADE TO SPECIFICATION (Art. 16(c) CRD): a product's own choice (Products, "Made to the customer's specification": yes,
 * no, the store's default) or the store's default (setting made_to_spec_default, off). Lines of such products are not
 * part of a withdrawal; the checkout says so before the order (ConfigboxLegalAcceptance records that it did).
 *
 * Events (KenedoObserver, docs/customization/com_configbox_legal_checkout.md):
 *   onConfigboxWithdrawalIsConsumer (&$isConsumer, $order)          decide who counts as a consumer
 *   onConfigboxWithdrawalDeliveryDays (&$days, $order)               the days for delivery added to the dispatch (e.g. the carrier's real ones)
 *   onConfigboxWithdrawalBlocker (&$blocker, $order)                 offer or refuse the button ('' offers it)
 *   onConfigboxBeforeWithdrawal (&$row, $order)                      change the declaration, or refuse it with a KenedoValidationException
 *   onConfigboxAfterWithdrawal ($row, $order)                        after it is stored and the e-mails went out
 *   onConfigboxWithdrawalMail (&$mail)                               the two e-mails (kind: customer | store) before they go out
 *   onConfigboxWithdrawalGoodsReceived ($row, $orderId)              the store marked the goods as received back
 */
class ConfigboxWithdrawal {

	const START_DELIVERY = 'delivery';
	const START_ORDER = 'order';

	/**
	 * @return bool Whether the store offers the withdrawal button (setting withdrawal_enabled). Never where the host shop
	 *              owns the checkout (Magento, ConfigboxComplianceRules::isOwnCheckout()): its credit memo handles
	 *              withdrawals and refunds there.
	 */
	public static function isEnabled() {
		return ConfigboxComplianceRules::isOwnCheckout() && ((string) CbSettings::getInstance()->get('withdrawal_enabled') !== '0');
	}

	/**
	 * @return int The period in days (setting withdrawal_period_days, 14 when not set)
	 */
	public static function getPeriodDays() {
		$days = (int) CbSettings::getInstance()->get('withdrawal_period_days');
		return ($days > 0) ? $days : 14;
	}

	/**
	 * @return string delivery | order
	 */
	public static function getPeriodStart() {
		return ((string) CbSettings::getInstance()->get('withdrawal_period_start') === self::START_ORDER) ? self::START_ORDER : self::START_DELIVERY;
	}

	/**
	 * The days added to the day an order was marked as shipped before its withdrawal period starts (the way to the
	 * customer): setting withdrawal_delivery_days (7 while not set), 0 where the period starts with the order. The event
	 * onConfigboxWithdrawalDeliveryDays (&$days, $order) decides it per order - with the carrier's delivery day, say.
	 *
	 * @param object|null $order A #__cbx_order row; null: the store's setting
	 * @return int 0 or more
	 */
	public static function getDeliveryDays($order = null) {

		if (self::getPeriodStart() === self::START_ORDER) {
			return 0;
		}

		$setting = CbSettings::getInstance()->get('withdrawal_delivery_days');
		$days = ($setting === null || $setting === '') ? 7 : (int) $setting;

		if ($order !== null) {
			KenedoObserver::triggerEvent('onConfigboxWithdrawalDeliveryDays', array(&$days, $order));
		}

		return max(0, (int) $days);
	}

	/**
	 * @param int $productId
	 * @return bool Whether the product is made to the customer's specification (its own choice, else the store's default)
	 */
	public static function isProductMadeToSpec($productId) {

		static $memo = array();
		$productId = (int) $productId;

		if (!array_key_exists($productId, $memo)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `made_to_spec` FROM `#__cbx_products` WHERE `id` = :id", array('id' => $productId));
			$own = $db->loadResult();
			$own = ($own === null) ? 2 : (int) $own;
			$memo[$productId] = ($own === 2) ? ((string) CbSettings::getInstance()->get('made_to_spec_default') === '1') : ($own === 1);
		}

		return $memo[$productId];
	}

	/**
	 * @param int[] $productIds
	 * @return int[] Those made to the customer's specification, each once
	 */
	public static function filterMadeToSpec(array $productIds) {
		$out = array();
		foreach ($productIds as $productId) {
			if ((int) $productId && self::isProductMadeToSpec((int) $productId)) {
				$out[(int) $productId] = (int) $productId;
			}
		}
		return array_values($out);
	}

	/**
	 * Whether the person an order is for bought as a consumer. The buyer said so ("I'm buying as", ConfigboxBuyerType):
	 * the order's frozen buyer_type decides - a private person is a consumer, a company is not. An order from before
	 * that was recorded (buyer_type empty) keeps the old guess (ConfigboxBuyerType::guess()): not for a company or as a
	 * sales partner, no VAT ID and no company name on the billing address, not taxed as an EU business delivery, not
	 * from a purchasing system. The event onConfigboxWithdrawalIsConsumer (&$isConsumer, $order) has the last word.
	 *
	 * @param object $order A #__cbx_order row (or a stand-in with its columns, the checkout's)
	 * @return bool
	 */
	public static function isConsumerOrder($order) {

		$buyerType = ConfigboxBuyerType::normalize(isset($order->buyer_type) ? $order->buyer_type : '');

		if ($buyerType !== '') {
			$isConsumer = ($buyerType === ConfigboxBuyerType::TYPE_PRIVATE);
		}
		else {
			$isConsumer = ConfigboxBuyerType::guess($order)->consumer;
		}

		KenedoObserver::triggerEvent('onConfigboxWithdrawalIsConsumer', array(&$isConsumer, $order));

		return (bool) $isConsumer;
	}

	/**
	 * @param object $order
	 * @return string The last moment of the period ('Y-m-d H:i:s', UTC), '' while it has not started (not dispatched yet):
	 *                the order's date plus the period, or the day it was marked as shipped plus the days for delivery
	 *                (getDeliveryDays()) plus the period
	 */
	public static function getDeadline($order) {

		$fromOrder = (self::getPeriodStart() === self::START_ORDER);
		$start = $fromOrder ? (string) $order->created_at : (string) $order->shipped_at;

		if ($start === '' || strpos($start, '0000') === 0) {
			return '';
		}

		$days = self::getPeriodDays() + ($fromOrder ? 0 : self::getDeliveryDays($order));

		return gmdate('Y-m-d H:i:s', strtotime($start.' UTC') + $days * 86400);
	}

	/**
	 * @param int $orderId
	 * @return object[] The order's lines with made_to_spec (bool) and title
	 */
	public static function getLines($orderId) {

		$db = KenedoPlatform::getDb();
		// The goods: the order's delivery line (Rovexo\CbxCore\Sales\Delivery) is nothing to send back
		$db->setPreparedQuery("SELECT `id`, `product_id`, `quantity`, `product_snapshot` FROM `#__cbx_order_line` WHERE `order_id` = :id AND (`line_kind` IS NULL OR `line_kind` <> 'delivery') ORDER BY `ordering`, `id`", array('id' => (int) $orderId));
		$lines = (array) $db->loadObjectList();

		foreach ($lines as $line) {
			$snap = json_decode((string) $line->product_snapshot, true);
			$line->title = (is_array($snap) && !empty($snap['title'])) ? (string) $snap['title'] : '#'.(int) $line->id;
			// As frozen with the order; orders from before the freeze read the product as it is now
			$line->made_to_spec = (is_array($snap) && array_key_exists('made_to_spec', $snap)) ? (bool) $snap['made_to_spec'] : self::isProductMadeToSpec((int) $line->product_id);
			unset($line->product_snapshot);
		}

		return $lines;
	}

	/**
	 * @param int $orderId
	 * @return object|null The declaration
	 */
	public static function getForOrder($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_withdrawal` WHERE `order_id` = :id", array('id' => (int) $orderId));
		$row = $db->loadObject();
		return $row ?: null;
	}

	/**
	 * Whether the store refunded the whole order (ConfigboxOrderRefund::getState() 'full'): nothing is left to withdraw
	 * from. A partial refund keeps the withdrawal open.
	 *
	 * @param object $order A #__cbx_order row
	 * @return bool
	 */
	public static function isRefundedInFull($order) {
		return ConfigboxOrderRefund::getState((int) $order->id)->state === 'full';
	}

	/**
	 * Why the order cannot be withdrawn from with the button now.
	 *
	 * @param object $order A #__cbx_order row
	 * @return string '' when it can, else the reason in the customer's words
	 */
	public static function getBlocker($order) {

		$blocker = '';

		if (!self::isEnabled()) {
			$blocker = KText::_('WITHDRAWAL_BLOCKER_OFF', 'This shop doesn\'t offer the withdrawal online. Please contact us.');
		}
		elseif ((int) $order->awaiting_payment === 1 || (string) $order->status === 'cancelled') {
			$blocker = KText::_('WITHDRAWAL_BLOCKER_STATE', 'This order can\'t be withdrawn from.');
		}
		elseif (self::getForOrder((int) $order->id)) {
			$blocker = KText::_('WITHDRAWAL_BLOCKER_DONE', 'You have withdrawn from this contract.');
		}
		elseif (self::isRefundedInFull($order)) {
			$blocker = KText::_('WITHDRAWAL_BLOCKER_REFUNDED', 'This order has been refunded in full, so there is nothing left to withdraw from.');
		}
		elseif (!self::isConsumerOrder($order)) {
			$blocker = KText::_('WITHDRAWAL_BLOCKER_BUSINESS', 'The right of withdrawal applies to consumers only.');
		}
		else {
			$withdrawable = array_filter(self::getLines((int) $order->id), function($line) { return !$line->made_to_spec; });
			$deadline = self::getDeadline($order);
			if (!$withdrawable) {
				$blocker = KText::_('WITHDRAWAL_BLOCKER_MADE_TO_SPEC', 'The products of this order are made to your specification. The right of withdrawal doesn\'t apply to them.');
			}
			elseif ($deadline !== '' && gmdate('Y-m-d H:i:s') > $deadline) {
				$blocker = KText::_('WITHDRAWAL_BLOCKER_PERIOD', 'The withdrawal period for this order has ended.');
			}
		}

		KenedoObserver::triggerEvent('onConfigboxWithdrawalBlocker', array(&$blocker, $order));

		return (string) $blocker;
	}

	/**
	 * Records the customer's declaration and sends the confirmation and the store's notice.
	 *
	 * @param object $order     A #__cbx_order row the person may see
	 * @param int    $partyId   Who declares it
	 * @param string $statement Their own words, may be empty
	 * @param array  $options   For a declaration the store records by hand (recordByHand()): byHand (true: no blocker but
	 *                          an earlier withdrawal, no notice to the store), declaredAt (UTC), channel, recordedByName,
	 *                          notify (send the customer the confirmation)
	 * @return object The stored row
	 * @throws KenedoValidationException when getBlocker() refuses, or an observer does
	 */
	public static function declareWithdrawal($order, $partyId, $statement = '', $options = array()) {

		// Where the host shop owns the checkout its credit memo handles withdrawals - whatever an observer of the blocker says
		if (!ConfigboxComplianceRules::isOwnCheckout()) {
			throw new KenedoValidationException(KText::_('WITHDRAWAL_BLOCKER_OFF', 'This shop doesn\'t offer the withdrawal online. Please contact us.'));
		}

		$byHand = !empty($options['byHand']);
		if ($byHand) {
			if (self::getForOrder((int) $order->id)) {
				throw new KenedoValidationException(KText::_('WITHDRAWAL_ADMIN_ALREADY', 'A withdrawal is recorded for this order already.'));
			}
		}
		else {
			$blocker = self::getBlocker($order);
			if ($blocker !== '') {
				throw new KenedoValidationException($blocker);
			}
		}

		$recipient = ConfigboxCommerce2OrderMail::getCustomerRecipient($order);

		$row = new stdClass();
		$row->order_id = (int) $order->id;
		$row->party_id = $partyId ? (int) $partyId : null;
		$row->declared_at = ($byHand && !empty($options['declaredAt'])) ? (string) $options['declaredAt'] : gmdate('Y-m-d H:i:s');
		$row->statement = mb_substr(trim((string) $statement), 0, 4000);
		$row->email = $recipient ? (string) $recipient['email'] : '';
		$row->language_tag = KText::getLanguageTag();
		$row->confirmation_sent = 0;
		$row->store_notified = 0;
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order_withdrawal', 'channel')) {
			$row->channel = $byHand ? (string) (isset($options['channel']) ? $options['channel'] : 'other') : 'online';
			$row->recorded_by_name = $byHand && !empty($options['recordedByName']) ? mb_substr((string) $options['recordedByName'], 0, 190) : null;
		}

		KenedoObserver::triggerEvent('onConfigboxBeforeWithdrawal', array(&$row, $order));

		$db = KenedoPlatform::getDb();
		try {
			$db->insertObject('#__cbx_order_withdrawal', $row, 'id');
		}
		catch (Exception $e) {
			// Two clicks at once: the first one counts
			if (self::getForOrder((int) $order->id)) {
				throw new KenedoValidationException(KText::_('WITHDRAWAL_BLOCKER_DONE', 'You have withdrawn from this contract.'));
			}
			throw $e;
		}

		$notify = $byHand ? !empty($options['notify']) : true;
		$row->confirmation_sent = ($notify && self::sendMail('customer', $order, $row, $recipient)) ? 1 : 0;
		// Recorded by the store's staff: the store knows already
		$row->store_notified = $byHand ? 1 : (self::sendMail('store', $order, $row, ConfigboxCommerce2OrderMail::getStoreRecipient()) ? 1 : 0);

		$db->setPreparedQuery("UPDATE `#__cbx_order_withdrawal` SET `confirmation_sent` = :c, `store_notified` = :s WHERE `id` = :id",
			array('c' => $row->confirmation_sent, 's' => $row->store_notified, 'id' => (int) $row->id));
		$db->query();
		ConfigboxCommerceTouch::order((int) $order->id);

		KenedoObserver::triggerEvent('onConfigboxAfterWithdrawal', array($row, $order));

		return $row;
	}

	/** How a declaration came - the back office's choice when recording one by hand */
	const CHANNELS = array('email', 'post', 'phone', 'other');

	/**
	 * A declaration the customer made by e-mail, post or phone, recorded by the store's staff: stored like one made
	 * online (with the same events), dated when it came, and the customer gets the confirmation if $notify.
	 *
	 * @param object $order      A #__cbx_order row
	 * @param string $receivedOn Y-m-d, when the declaration came ('' = today)
	 * @param string $channel    One of CHANNELS
	 * @param string $statement  What the customer wrote, may be empty
	 * @param bool   $notify     Send the customer the confirmation
	 * @param int    $userId     The staff member
	 * @return object The stored row
	 * @throws KenedoValidationException
	 */
	public static function recordByHand($order, $receivedOn, $channel, $statement, $notify, $userId) {
		if ($receivedOn !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $receivedOn)) {
			throw new KenedoValidationException(KText::_('WITHDRAWAL_ADMIN_BAD_DATE', 'Please give the date the withdrawal came in.'));
		}
		$declaredAt = ($receivedOn === '' || $receivedOn === gmdate('Y-m-d')) ? gmdate('Y-m-d H:i:s') : $receivedOn.' 12:00:00';
		if ($declaredAt > gmdate('Y-m-d H:i:s', time() + 86400)) {
			throw new KenedoValidationException(KText::_('WITHDRAWAL_ADMIN_FUTURE_DATE', 'The date lies in the future.'));
		}
		return self::declareWithdrawal($order, (int) $order->customer_party_id, $statement, array(
			'byHand'         => true,
			'declaredAt'     => $declaredAt,
			'channel'        => in_array($channel, self::CHANNELS, true) ? $channel : 'other',
			'recordedByName' => $userId ? ConfigboxBackOfficeAccounts::getFullName($userId) : '',
			'notify'         => (bool) $notify,
		));
	}

	/**
	 * "Mark goods as received back": when the returned goods arrived. Event onConfigboxWithdrawalGoodsReceived($row,
	 * $orderId) after it is stored.
	 *
	 * @param int    $orderId
	 * @param string $receivedOn Y-m-d ('' = today)
	 * @param int    $userId
	 * @return object The withdrawal row
	 * @throws KenedoValidationException
	 */
	public static function markGoodsReceived($orderId, $receivedOn, $userId) {
		$row = self::getForOrder((int) $orderId);
		if (!$row) {
			throw new KenedoValidationException(KText::_('WITHDRAWAL_ADMIN_NONE', 'There is no withdrawal for this order.'));
		}
		if ($receivedOn !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $receivedOn)) {
			throw new KenedoValidationException(KText::_('WITHDRAWAL_ADMIN_BAD_RECEIVED_DATE', 'Please give the date the goods came back.'));
		}
		$at = ($receivedOn === '' || $receivedOn === gmdate('Y-m-d')) ? gmdate('Y-m-d H:i:s') : $receivedOn.' 12:00:00';
		$name = $userId ? mb_substr(ConfigboxBackOfficeAccounts::getFullName($userId), 0, 190) : null;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order_withdrawal` SET `goods_received_at` = :at, `goods_received_by_name` = :name WHERE `id` = :id",
			array('at' => $at, 'name' => $name, 'id' => (int) $row->id));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);
		$row = self::getForOrder((int) $orderId);
		KenedoObserver::triggerEvent('onConfigboxWithdrawalGoodsReceived', array($row, (int) $orderId));
		return $row;
	}

	/**
	 * What happens after a withdrawal - how to send the goods back, when the refund comes: the store's text in the
	 * customer's language (Store information, field withdrawal_after, versioned as text key "withdrawalafter"), or the
	 * standard wording. Shown when the customer withdraws on the order's page, after it, and in the confirmation.
	 *
	 * The standard wording takes its deadlines from the law of the store's country (ConfigboxComplianceRules::
	 * getWithdrawalTerms(): returnDays, refundDays); where the country rules have no figure it names none.
	 *
	 * An order the customer has not paid for yet (ConfigboxOrderRefund::getPaidAmount() is 0) has no payment to refund:
	 * it gets its own wording - nothing to refund, nothing more to pay, send back what arrived - in place of the store's
	 * text, which is written for a paid order. Keys WITHDRAWAL_AFTER_UNPAID_DAYS / WITHDRAWAL_AFTER_UNPAID (overrides.ini).
	 *
	 * @param object|null $order The cbx_order row the withdrawal is about; null: the wording for a paid order
	 * @return string HTML
	 */
	public static function getAfterHtml($order = null) {
		if ($order && ConfigboxOrderRefund::getPaidAmount($order) <= 0) {
			$terms = ConfigboxComplianceRules::getWithdrawalTerms();
			$text = ($terms['returnDays'] !== null)
				? sprintf(KText::_('WITHDRAWAL_AFTER_UNPAID_DAYS', 'You have not paid for this order yet, so there is nothing to refund and nothing more to pay. If goods have reached you already, please send them back to us within %s days.'), $terms['returnDays'])
				: KText::_('WITHDRAWAL_AFTER_UNPAID', 'You have not paid for this order yet, so there is nothing to refund and nothing more to pay. If goods have reached you already, please send them back to us without undue delay.');
			return '<p>'.hsc($text).'</p>';
		}
		$shop = ConfigboxStoreHelper::getStoreRecord();
		$html = isset($shop->withdrawal_after) ? trim((string) $shop->withdrawal_after) : '';
		if (trim(strip_tags($html)) !== '') {
			return $html;
		}
		$terms = ConfigboxComplianceRules::getWithdrawalTerms();
		if ($terms['returnDays'] !== null && $terms['refundDays'] !== null) {
			$text = sprintf(KText::_('WITHDRAWAL_AFTER_DAYS', 'Please send the goods back to us within %1$s days. We refund your payment, including the standard delivery cost, within %2$s days of receiving your withdrawal; we may wait until we have the goods back.'), $terms['returnDays'], $terms['refundDays']);
		}
		else {
			$text = KText::_('WITHDRAWAL_AFTER_PROMPTLY', 'Please send the goods back to us without undue delay. We refund your payment, including the standard delivery cost, without undue delay after receiving your withdrawal; we may wait until we have the goods back.');
		}
		return '<p>'.hsc($text).'</p>';
	}

	/**
	 * The text of the two e-mails (and of the page after the declaration): the order, the moment, the lines it covers
	 * and the ones it does not, and the customer's words.
	 *
	 * @param object $order
	 * @param object $row
	 * @return string Plain text
	 */
	public static function getConfirmationText($order, $row) {

		$lines = self::getLines((int) $order->id);
		$covered = array();
		$excluded = array();
		foreach ($lines as $line) {
			$entry = '- '.ConfigboxCurrencyHelper::getFormattedInteger($line->quantity).' x '.$line->title;
			if ($line->made_to_spec) {
				$excluded[] = $entry;
			}
			else {
				$covered[] = $entry;
			}
		}

		$parts = array();
		$parts[] = sprintf(KText::_('WITHDRAWAL_CONFIRM_TEXT', 'We have received your withdrawal from the contract of order %s on %s.'),
			(string) $order->order_number, KenedoTimeHelper::getFormatted($row->declared_at, ''));
		$parts[] = KText::_('WITHDRAWAL_CONFIRM_COVERED', 'It covers:')."\n".implode("\n", $covered);
		if ($excluded) {
			$parts[] = KText::_('WITHDRAWAL_CONFIRM_EXCLUDED', 'Made to your specification, without a right of withdrawal:')."\n".implode("\n", $excluded);
		}
		if (trim((string) $row->statement) !== '') {
			$parts[] = KText::_('WITHDRAWAL_CONFIRM_STATEMENT', 'Your message:')."\n".$row->statement;
		}
		// What happens now: the store's own text (Store information, "What happens after a withdrawal"), else the default
		$parts[] = trim(html_entity_decode(strip_tags(str_replace(array('</p>', '<br>', '<br />', '</li>'), "\n", self::getAfterHtml($order))), ENT_QUOTES, 'UTF-8'));

		return implode("\n\n", $parts);
	}

	/**
	 * @param string     $kind customer | store
	 * @param object     $order
	 * @param object     $row
	 * @param array|null $recipient
	 * @return bool Whether it went out
	 */
	protected static function sendMail($kind, $order, $row, $recipient) {

		if (!$recipient || empty($recipient['email'])) {
			return false;
		}

		$text = self::getConfirmationText($order, $row);

		if ($kind === 'store') {
			$subject = sprintf(KText::_('WITHDRAWAL_STORE_SUBJECT', 'Withdrawal from order %s'), (string) $order->order_number);
			$text = sprintf(KText::_('WITHDRAWAL_STORE_INTRO', 'A customer has withdrawn from the contract of order %s.'), (string) $order->order_number)."\n\n".$text;
		}
		else {
			$subject = sprintf(KText::_('WITHDRAWAL_CUSTOMER_SUBJECT', 'Your withdrawal from order %s'), (string) $order->order_number);
		}

		$mail = ConfigboxMailHelper::askStore('onConfigboxWithdrawalMail', array(
			'kind'    => $kind,
			'orderId' => (int) $order->id,
			'to'      => array((string) $recipient['email']),
			'subject' => $subject,
			'html'    => ConfigboxMailHelper::frameText($text),
			'text'    => $text,
		));

		if (!$mail) {
			return false;
		}

		$dispatched = array();
		return ConfigboxMailHelper::sendToAll($mail, $dispatched);
	}

}
