<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Provisional - in the Commerce checkout, an order paid online exists only once the money is in.
 *
 * "Pay" with an online method (a provider that is not isOffline(): card, Stripe, PayPal, the sandbox ...) freezes
 * the cart into a PROVISIONAL order: a cbx_order row with `awaiting_payment` = 1, a placeholder number (P-...,
 * never one of the store's order numbers) and the cart left open. Nobody sees it: every list, count, sum, API
 * answer and the customer's pages leave it out (sqlVisible()). The payment providers still get an order id to
 * carry, and the frozen lines are exactly what the customer pays for.
 *
 * When a PAID outcome arrives - the return, the webhook, the on-page confirm or the status poll, whichever comes
 * first - Commerce2PaymentService::applyOutcome() promotes it (claim()): the next order number, `awaiting_payment`
 * = 0, created now. Then finishPromotion() sends the webhook order.created (before applyOutcome()'s order.paid - the
 * order did not exist before, so nothing announced it), closes the cart (when it is still what was paid for) and fires
 * onConfigboxCommerceOrderPlaced. A paid outcome ALWAYS promotes, also after a cancel: paid money never stays
 * without its order.
 *
 * Cancel, decline, failure, expiry: the row stays provisional and hidden; the customer is back in the checkout with
 * the cart as it was. The housekeeping (ConfigboxModelCleanup) asks the provider about open attempts (a customer who
 * paid and closed the tab on a store without webhooks gets the order this way too) and drops provisional rows older
 * than getRetentionDays() that never saw money - no ledger row paid or pending.
 *
 * A quote accepted in the checkout (ConfigboxControllerCommerce2Checkout with quote_id) goes the same way: Pay copies
 * the quote into a provisional order (Commerce2ConvertService::convert() with $provisional) and the quote stays open;
 * the promotion makes it the quote's order and the quote accepted (Commerce2QuoteService::finishPaidQuote()).
 *
 * Methods that do not pay online (invoice, bank transfer, cash on delivery) place the order at once, as before.
 * Orders an AI assistant places (MCP, ACP, UCP) stay orders first: placing them is the assistant's explicit act.
 *
 * KenedoObserver events (documented in docs/customization/com_configbox_events_and_observers.md):
 *  - onConfigboxCommerceBeforePlaceOrder(&$spec, $providerRow, $paysOnline) - ConfigboxControllerCommerce2Checkout
 *  - onConfigboxCommerceOrderPlaced($orderId, $how)  how: 'offline' (Place order) or 'paid' (promoted here)
 *  - onConfigboxCommercePaymentCancelled($orderId, $paymentId, $provisional)
 *
 * @see Commerce2PaymentService::applyOutcome()
 * @see ConfigboxControllerCommerce2Checkout::placeOrder()
 * @see ConfigboxControllerCommerce2Payment::cancel()
 */
class ConfigboxCommerce2Provisional {

	/** Days a never-paid provisional order is kept before the housekeeping drops it (the setting below wins) */
	const RETENTION_DAYS = 7;

	/** The Commerce setting (cbx_commerce2_sysvar) a store changes the retention with, in days */
	const SETTING_RETENTION = 'provisional_order_retention_days';

	/** Ledger states that mean money moved or may still move: such a provisional order is never dropped */
	const MONEY_STATES = array('paid', 'pending');

	/**
	 * The condition that leaves provisional orders out. Every read of orders that people, the API or a sum see uses it.
	 *
	 * @param string $alias The order table's alias with its dot ('o.'), or ''
	 * @return string SQL
	 */
	public static function sqlVisible($alias = '') {
		return $alias."`awaiting_payment` = 0";
	}

	/**
	 * @param object|null $order A cbx_order row
	 * @return bool Whether it is a provisional order (not paid yet, invisible)
	 */
	public static function isProvisional($order) {
		return $order && !empty($order->awaiting_payment);
	}

	/**
	 * Whether a payment method pays online, so its order waits for the money: every provider that is not offline.
	 *
	 * @param object $providerRow A cbx_payment_provider row
	 * @return bool
	 */
	public static function paysOnline($providerRow) {
		$provider = $providerRow ? Commerce2PaymentProviderRegistry::getProvider($providerRow->provider_key) : null;
		return $provider && $provider->isOffline() == false;
	}

	/**
	 * @return int Days a never-paid provisional order is kept (at least 1)
	 */
	public static function getRetentionDays() {
		$days = (int) ConfigboxCommerce2Settings::get(self::SETTING_RETENTION, self::RETENTION_DAYS);
		return max(1, $days);
	}

	/**
	 * @return string A number for a provisional order: unique, and plainly not one of the store's order numbers
	 */
	public static function placeholderNumber() {
		return 'P-'.strtoupper(bin2hex(random_bytes(6)));
	}

	/**
	 * What a provisional order keeps about its checkout: the cart (or the quote accepted in the checkout), the cancel
	 * link's nonce and the cart's fingerprint when the customer pressed Pay.
	 *
	 * @param int $cartId
	 * @param int $quoteId The quote the order is copied from (a quote's checkout), 0 for a cart's
	 * @return string JSON for cbx_order.checkout_state
	 */
	public static function buildState($cartId, $quoteId = 0) {
		// The keys stay in this order: getOpenForCart() and getOpenForQuote() look for '"cartId":12,' and '"quoteId":12,'
		return json_encode(array(
			'cartId'      => (int) $cartId,
			'quoteId'     => (int) $quoteId,
			'nonce'       => bin2hex(random_bytes(16)),
			'fingerprint' => $cartId ? self::cartFingerprint((int) $cartId) : '',
		));
	}

	/**
	 * @param object $order A cbx_order row
	 * @return array cartId, quoteId, nonce, fingerprint ('' / 0 where not known)
	 */
	public static function getState($order) {
		$state = json_decode((string) ($order->checkout_state ?? ''), true);
		$state = is_array($state) ? $state : array();
		return array(
			'cartId'      => (int) ($state['cartId'] ?? 0),
			'quoteId'     => (int) ($state['quoteId'] ?? 0),
			'nonce'       => (string) ($state['nonce'] ?? ''),
			'fingerprint' => (string) ($state['fingerprint'] ?? ''),
		);
	}

	/**
	 * The checkout a provisional order came from - the cart's, or the quote's - for the way back after a payment that
	 * did not go through.
	 *
	 * @param object $order   A provisional cbx_order row
	 * @param string $payment cancelled | failed: the checkout says so above the form; '' says nothing
	 * @return string internal URL (not routed), '' when the order knows no checkout
	 */
	public static function checkoutLink($order, $payment = '') {
		$state = self::getState($order);
		if ($state['quoteId']) {
			return ConfigboxStepAddresses::getQuoteCheckoutLink($state['quoteId'], $payment);
		}
		if ($state['cartId']) {
			return ConfigboxStepAddresses::getCheckoutLink($state['cartId'], $payment);
		}
		return '';
	}

	/**
	 * What a cart holds now, in one hash: its positions, their quantities, selections and prices. Pay takes it; the
	 * promotion closes the cart only when it still matches - a cart edited while paying keeps the edits.
	 *
	 * @param int $cartId
	 * @return string
	 */
	public static function cartFingerprint($cartId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.`id`, p.`quantity`, p.`prod_id`,
				(SELECT GROUP_CONCAT(c.`question_id`, ':', c.`selection` ORDER BY c.`question_id` SEPARATOR '|') FROM `#__configbox_cart_position_configurations` AS c WHERE c.`cart_position_id` = p.`id`) AS `selections`
			FROM `#__configbox_cart_positions` AS p WHERE p.`cart_id` = :cart ORDER BY p.`id`", array('cart' => (int) $cartId));

		return hash('sha256', json_encode($db->loadAssocList()));
	}

	/**
	 * The cancel link a provider is handed for an order: commerce2payment.cancel with the order's nonce.
	 *
	 * @param object $order A cbx_order row (with checkout_state for a provisional one)
	 * @return string internal URL (not routed)
	 */
	public static function cancelLink($order) {
		$state = self::getState($order);
		return 'index.php?option=com_configbox&controller=commerce2payment&task=cancel&order_id='.(int) $order->id.'&nonce='.rawurlencode(self::nonceOf($order, $state));
	}

	/**
	 * Whether a nonce from a cancel link is the order's.
	 *
	 * @param object $order
	 * @param string $nonce
	 * @return bool
	 */
	public static function nonceMatches($order, $nonce) {
		$expected = self::nonceOf($order, self::getState($order));
		return is_string($nonce) && $nonce !== '' && $expected !== '' && hash_equals($expected, $nonce);
	}

	/**
	 * A provisional order has a stored nonce; a real order (an assistant's, "Pay now") one derived from its id and its
	 * frozen data, so no column has to be written for it.
	 *
	 * @param object $order
	 * @param array  $state getState()
	 * @return string
	 */
	protected static function nonceOf($order, array $state) {
		if ($state['nonce'] !== '') {
			return $state['nonce'];
		}
		return hash('sha256', 'cbx-cancel|'.(int) $order->id.'|'.(string) $order->order_number.'|'.(string) $order->created_at.'|'.(string) $order->total_gross);
	}

	/**
	 * Claims a provisional order for its promotion, inside the caller's transaction: only ONE of several outcomes
	 * arriving at once (return and webhook) wins it. The order gets the store's next number and is placed now.
	 *
	 * @param int $orderId
	 * @return bool true when this call promoted it; false when it was no (longer a) provisional order
	 */
	public static function claim($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `awaiting_payment` = 0 WHERE `id` = :id AND `awaiting_payment` = 1", array('id' => (int) $orderId));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			return false;
		}

		$upd = new stdClass();
		$upd->id = (int) $orderId;
		$upd->order_number = Commerce2FreezeService::nextOrderNumber();
		$upd->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$db->updateObject('#__cbx_order', $upd, 'id');

		return true;
	}

	/**
	 * After a promotion is committed: the cart closes when it is still what was paid for, the store hears of the
	 * order (onConfigboxCommerceOrderPlaced), the change feed sees it.
	 *
	 * @param int $orderId
	 */
	public static function finishPromotion($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		$order = $db->loadObject();
		if (!$order) {
			return;
		}

		$state = self::getState($order);

		// A quote accepted in the checkout: the order is the quote's now, and the quote accepted (order.created with
		// the quote goes out there - Commerce2ConvertService::linkPaidCopy())
		if ($state['quoteId']) {
			Commerce2QuoteService::finishPaidQuote((int) $orderId, $state['quoteId']);
		}

		// The order exists now: order.created, before the order.paid applyOutcome() sends next. For a cart's order;
		// a quote's was announced just above (the call is a no-op then), unless its quote had become another order
		// meanwhile and this one stands alone.
		ConfigboxWebhookEvents::orderCreated((int) $orderId);

		self::lock($order);

		if ($state['cartId']) {
			$db->setPreparedQuery("SELECT `cbx_closed_at` FROM `#__configbox_carts` WHERE `id` = :id", array('id' => $state['cartId']));
			$closedAt = $db->loadResult();
			if ($closedAt === null && self::cartFingerprint($state['cartId']) === $state['fingerprint']) {
				Commerce2FreezeService::closeCart($state['cartId'], 'order', (int) $orderId);
			}
			elseif ($closedAt === null) {
				KLog::log('Commerce order '.(int) $orderId.' was paid; its cart '.$state['cartId'].' changed while paying and stays open.', 'payment');
			}
		}

		self::unlock($order);

		// The same cart or quote open for payment somewhere else (a second window) is not paid there any more
		$twin = self::getOrderPaidTwice($order);
		if ($twin) {
			KLog::log('Commerce order '.(int) $orderId.' was paid, but what it holds is order '.$twin->order_number.' already.', 'error');
			KenedoObserver::triggerEvent('onConfigboxCommercePaidTwice', array((int) $orderId, (int) $twin->id));
		}
		elseif ($state['quoteId'] || self::isCartClosedAs($state['cartId'], (int) $orderId)) {
			self::withdrawOthers((int) $orderId, $state['cartId'], (int) $order->customer_party_id, $state['quoteId']);
		}

		ConfigboxCommerceTouch::order((int) $orderId);

		KLog::log('Commerce order '.(int) $orderId.' placed as '.$order->order_number.' - its online payment succeeded.', 'payment');

		KenedoObserver::triggerEvent('onConfigboxCommerceOrderPlaced', array((int) $orderId, 'paid'));

		// Its e-mails: one that says the order and its payment came in (ConfigboxCommerce2OrderMail)
		ConfigboxCommerce2OrderMail::orderCreated((int) $orderId, 'paid');
	}

	/**
	 * The document the cart or quote of an order became without this order: a customer with the checkout open twice
	 * orders once, and the payment page of the other window leads there instead of taking money again.
	 *
	 * @param object $order A cbx_order row that came from the checkout
	 * @return ConfigboxCommerceAlreadyOrdered|null null while it can still become this order, or did
	 */
	public static function getReplacement($order) {

		$state = self::getState($order);
		$document = null;

		if ($state['quoteId']) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT o.`id`, o.`order_number` FROM `#__cbx_quote` AS q JOIN `#__cbx_order` AS o ON o.`id` = q.`converted_order_id` WHERE q.`id` = :quote", array('quote' => $state['quoteId']));
			$other = $db->loadObject();
			$document = $other ? new ConfigboxCommerceAlreadyOrdered('order', (int) $other->id, (string) $other->order_number) : null;
		}
		elseif ($state['cartId']) {
			$became = Commerce2FreezeService::getCartClosure($state['cartId']);
			$document = $became ? new ConfigboxCommerceAlreadyOrdered($became['type'], $became['id'], $became['number']) : null;
		}

		if (!$document || ($document->documentType === 'order' && $document->documentId === (int) $order->id)) {
			return null;
		}

		return $document;
	}

	/**
	 * The other order for the same thing, for an order that was paid although its cart or quote had become that order:
	 * both payments were under way at once. The money keeps its order, and the store is told so that it can ask the
	 * customer and refund one (the order's page in the back office, the store's e-mail).
	 *
	 * @param object $order A cbx_order row
	 * @return object|null id, order_number; null where there is none
	 */
	public static function getOrderPaidTwice($order) {

		$state = self::getState($order);
		$other = self::getReplacement($order);

		if (!$other || $other->documentType !== 'order') {
			return null;
		}
		// A cart edited while paying holds something else now: two orders, both meant
		if (!$state['quoteId'] && self::cartFingerprint($state['cartId']) !== $state['fingerprint']) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `order_number` FROM `#__cbx_order` WHERE `id` = :id AND (SELECT me.`paid` FROM `#__cbx_order` AS me WHERE me.`id` = :me) = '1'",
			array('id' => $other->documentId, 'me' => (int) $order->id));

		return $db->loadObject() ?: null;
	}

	/**
	 * What the store reads about such an order (getOrderPaidTwice()).
	 *
	 * @param object $order A cbx_order row
	 * @return string '' where there is nothing to say
	 */
	public static function getPaidTwiceText($order) {
		$other = self::getOrderPaidTwice($order);
		if (!$other) {
			return '';
		}
		return sprintf(KText::_('ORDER_PAID_TWICE_NOTE', 'The customer has probably ordered and paid twice by mistake, in two windows: order %s holds the same products. Please ask the customer and refund one of the two.'), $other->order_number);
	}

	/**
	 * @param int $cartId
	 * @param int $orderId
	 * @return bool Whether the cart became this order
	 */
	protected static function isCartClosedAs($cartId, $orderId) {
		$became = $cartId ? Commerce2FreezeService::getCartClosure($cartId) : null;
		return $became && $became['type'] === 'order' && $became['id'] === (int) $orderId;
	}

	/**
	 * Ends the other open payments of a cart or a quote once it is ordered, at the provider where it can do that
	 * (Commerce2PaymentService::withdraw()). One it cannot end stays open: the housekeeping keeps asking about it.
	 *
	 * @param int $orderId The order it became
	 * @param int $cartId
	 * @param int $partyId
	 * @param int $quoteId The quote, 0 for a cart
	 */
	public static function withdrawOthers($orderId, $cartId, $partyId, $quoteId = 0) {

		$others = $quoteId ? self::getOpenForQuote($quoteId) : self::getOpenForCart($cartId, $partyId);

		foreach ($others as $other) {
			if ((int) $other->id === (int) $orderId) {
				continue;
			}
			try {
				Commerce2PaymentService::withdraw($other);
			}
			catch (Exception $e) {
				KLog::log('Commerce: the open payment of provisional order '.(int) $other->id.' could not be ended: '.$e->getMessage(), 'error');
			}
		}
	}

	/**
	 * One payment at a time for a cart or a quote: whoever holds the lock charges, the next one sees what became of it.
	 * A database without named locks goes on without.
	 *
	 * @param object $order A cbx_order row that came from the checkout
	 */
	public static function lock($order) {
		self::callLock("SELECT GET_LOCK(?, 15)", $order);
	}

	/**
	 * @param object $order
	 */
	public static function unlock($order) {
		self::callLock("SELECT RELEASE_LOCK(?)", $order);
	}

	/**
	 * @param string $sql
	 * @param object $order
	 */
	protected static function callLock($sql, $order) {

		$state = self::getState($order);
		if (!$state['quoteId'] && !$state['cartId']) {
			return;
		}

		try {
			$db = KenedoPlatform::getDb();
			// Named locks are the server's, not the database's: the site's own name is in it
			$name = 'cbx-pay-'.($state['quoteId'] ? 'q'.$state['quoteId'] : 'c'.$state['cartId']).'-'.substr(md5(KenedoPlatform::p()->getUrlBase()), 0, 12);
			$db->setPreparedQuery($sql, array($name));
			$db->loadResult();
		}
		catch (Throwable $e) {
			KLog::log('Commerce: no lock for the payment of order '.(int) $order->id.': '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * The provisional orders of a cart whose payment is still open (a ledger row initiated or pending).
	 *
	 * @param int $cartId
	 * @param int $partyId Only the ones this person ordered
	 * @return object[] cbx_order rows, newest first
	 */
	public static function getOpenForCart($cartId, $partyId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT o.* FROM `#__cbx_order` AS o
			WHERE o.`awaiting_payment` = 1 AND o.`customer_party_id` = :party AND o.`checkout_state` LIKE :cart
			AND EXISTS (SELECT 1 FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` AND p.`status` IN ('initiated', 'pending'))
			ORDER BY o.`id` DESC LIMIT 10", array('party' => (int) $partyId, 'cart' => '%"cartId":'.(int) $cartId.',%'));

		return $db->loadObjectList() ?: array();
	}

	/**
	 * The provisional orders copied from a quote in its checkout whose payment is still open (a ledger row initiated
	 * or pending).
	 *
	 * A quote's are the quote's, whoever of its readers pressed Pay (the caller checked the reader may accept it).
	 *
	 * @param int $quoteId
	 * @return object[] cbx_order rows, newest first
	 */
	public static function getOpenForQuote($quoteId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT o.* FROM `#__cbx_order` AS o
			WHERE o.`awaiting_payment` = 1 AND o.`checkout_state` LIKE :quote
			AND EXISTS (SELECT 1 FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` AND p.`status` IN ('initiated', 'pending'))
			ORDER BY o.`id` DESC LIMIT 10", array('quote' => '%"quoteId":'.(int) $quoteId.',%'));

		return $db->loadObjectList() ?: array();
	}

	/**
	 * The latest provisional order copied from a quote in its checkout - for the checkout to choose its addresses and
	 * method again.
	 *
	 * @param int $quoteId
	 * @return object|null
	 */
	public static function getLatestForQuote($quoteId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `awaiting_payment` = 1 AND `checkout_state` LIKE :quote ORDER BY `id` DESC LIMIT 1",
			array('quote' => '%"quoteId":'.(int) $quoteId.',%'));
		return $db->loadObject() ?: null;
	}

	/**
	 * Asks the provider how an open payment of a provisional order stands, and applies a definite answer: paid
	 * promotes it (Commerce2PaymentService::applyOutcome()), failed or cancelled closes the attempt.
	 *
	 * @param object $order A provisional cbx_order row
	 * @return string paid | pending | failed | cancelled
	 */
	public static function reconcile($order, $settle = false) {

		$provider = Commerce2PaymentProviderRegistry::getProvider((string) $order->payment_provider_key);
		$ctx = $provider ? Commerce2PaymentService::contextForOrder($order) : null;
		if (!$provider || !$ctx) {
			return 'pending';
		}

		try {
			$outcome = ($settle && method_exists($provider, 'settleOpenPayment')) ? $provider->settleOpenPayment($ctx) : $provider->getPaymentStatus($ctx);
		}
		catch (Exception $e) {
			KLog::log('Commerce provisional order '.(int) $order->id.': the payment status could not be read: '.$e->getMessage(), 'error');
			return 'pending';
		}

		if (!$outcome || !$outcome->status || $outcome->status === 'pending') {
			return 'pending';
		}

		// A ledger-only answer of the base provider repeats the ledger; applying it again changes nothing
		Commerce2PaymentService::applyOutcome((int) $order->id, $outcome, (string) $order->payment_provider_key, $ctx->paymentId ?: null);

		return (string) $outcome->status;
	}

	/**
	 * The job "Check on open payments" (ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL, through
	 * ConfigboxPaymentService::pollPending()): the open payments that have not changed for $minutes are settled by their
	 * provider (settleOpenPayment()), which may take money the customer approved where nothing else would - PayPal's card
	 * fields, whose approval no webhook reports. Only the job calls this, never a customer's request and never the
	 * in-request cleanup.
	 *
	 * @param int $minutes Only payments unchanged for at least this long: the customer's own page goes first
	 * @param int $limit At most this many payments per run
	 * @return array[] one row per payment asked about: {id, order_id, provider, from, to}
	 */
	public static function settleOpen($minutes = 30, $limit = 50) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT o.*, p.`id` AS settle_payment_id, p.`status` AS settle_status FROM `#__cbx_order` AS o
			JOIN `#__cbx_payment` AS p ON p.`id` = (SELECT MAX(l.`id`) FROM `#__cbx_payment` AS l WHERE l.`order_id` = o.`id`)
			WHERE o.`awaiting_payment` = 1 AND p.`status` IN ('initiated', 'pending')
			AND COALESCE(p.`updated_at`, p.`created_at`) <= :cutoff
			ORDER BY p.`id` LIMIT ".(int) $limit,
			array('cutoff' => KenedoTimeHelper::nowUtc('Y-m-d H:i:s', time() - max(0, (int) $minutes) * 60)));

		$results = array();
		foreach ($db->loadObjectList() ?: array() as $order) {
			self::reconcile($order, true);
			$db->setPreparedQuery("SELECT `status` FROM `#__cbx_payment` WHERE `id` = :id", array('id' => (int) $order->settle_payment_id));
			$results[] = array(
				'id' => (int) $order->settle_payment_id, 'order_id' => (int) $order->id, 'provider' => (string) $order->payment_provider_key,
				'from' => (string) $order->settle_status, 'to' => (string) $db->loadResult(),
			);
		}
		return $results;
	}

	/**
	 * The housekeeping: asks the providers about the open payments of provisional orders (a payment made without a
	 * webhook reaching us becomes its order here), then drops the provisional orders older than getRetentionDays()
	 * that never saw money - none of their ledger rows is paid or pending.
	 *
	 * @param int $limit At most this many open payments asked about per run
	 * @return array settled (promoted now), dropped
	 */
	public static function housekeeping($limit = 50) {

		$db = KenedoPlatform::getDb();
		$report = array('settled' => 0, 'dropped' => 0);

		$db->setQuery("SELECT o.* FROM `#__cbx_order` AS o
			WHERE o.`awaiting_payment` = 1
			AND EXISTS (SELECT 1 FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` AND p.`status` IN ('initiated', 'pending'))
			ORDER BY o.`id` DESC LIMIT ".(int) $limit);

		foreach ($db->loadObjectList() ?: array() as $order) {
			if (self::reconcile($order) === 'paid') {
				$report['settled']++;
			}
		}

		$report['dropped'] = self::dropAbandoned(self::getRetentionDays());

		return $report;
	}

	/**
	 * Drops the provisional orders older than so many days that never saw money (no ledger row paid or pending).
	 * Their lines, tax rows and ledger rows go with them (foreign keys).
	 *
	 * @param int $days
	 * @return int How many were dropped
	 */
	public static function dropAbandoned($days) {

		$db = KenedoPlatform::getDb();
		$before = gmdate('Y-m-d H:i:s', time() - max(0, (int) $days) * 86400);

		$db->setPreparedQuery("SELECT o.`id` FROM `#__cbx_order` AS o
			WHERE o.`awaiting_payment` = 1 AND o.`created_at` < :before
			AND NOT EXISTS (SELECT 1 FROM `#__cbx_payment` AS p WHERE p.`order_id` = o.`id` AND p.`status` IN (:money))
			LIMIT 500", array('before' => $before, 'money' => self::MONEY_STATES));
		$ids = array_map('intval', (array) $db->loadResultList());

		if (!$ids) {
			return 0;
		}

		// Still provisional at the moment of deleting (a promotion in between wins)
		$db->setPreparedQuery("DELETE FROM `#__cbx_order` WHERE `id` IN (:ids) AND `awaiting_payment` = 1", array('ids' => $ids));
		$db->query();
		$dropped = (int) $db->getAffectedRows();

		KLog::log('Commerce: '.$dropped.' provisional order(s) older than '.(int) $days.' days and never paid dropped ('.implode(', ', $ids).').', 'payment');

		return $dropped;
	}

	/**
	 * Drops one provisional order that has no ledger row yet (the checkout made it, then found it must go another
	 * way - an approval). Never one a payment was started for.
	 *
	 * @param int $orderId
	 */
	public static function discard($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_order` WHERE `id` = :id AND `awaiting_payment` = 1
			AND NOT EXISTS (SELECT 1 FROM `#__cbx_payment` AS p WHERE p.`order_id` = :id2)", array('id' => (int) $orderId, 'id2' => (int) $orderId));
		$db->query();
	}

}
