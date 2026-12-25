<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2PaymentService — the one place that starts a payment and the one place that marks an order paid.
 *
 * Both the synchronous browser return AND the asynchronous webhook funnel through applyOutcome(), so the two
 * paths cannot diverge (the legacy bug-class where a return and an IPN marked "paid" differently). applyOutcome
 * is idempotent (a replayed webhook is a no-op) and verifies the reported amount/currency against the FROZEN
 * order before honouring `paid` — a spoofed or under-paid callback can never flip an order to paid.
 *
 * @see Commerce2PaymentProvider
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md §4
 */
class Commerce2PaymentService {

	/**
	 * Begin a payment for a freshly-frozen order: create the ledger row (cbx_payment, status 'initiated'),
	 * build the provider context from the FROZEN order, and call the provider's startPayment(). Records the
	 * chosen provider/txn on the order and returns the provider's Commerce2PaymentResult (what the checkout
	 * does next). On a provider-start failure returns a failed result; the caller decides how to surface it.
	 *
	 * @param object $providerRow   the enabled cbx_payment_provider row (id, provider_key, test_mode, settings)
	 * @param object $order         the frozen cbx_order row (id, order_number, total_gross, currency, snapshots)
	 * @param array  $urls          {returnUrl, webhookUrl, cancelUrl} absolute URLs the provider is handed
	 * @return Commerce2PaymentResult
	 */
	public static function startPayment($providerRow, $order, $urls) {

		$provider = Commerce2PaymentProviderRegistry::getProvider($providerRow->provider_key);
		if (!$provider) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$settings = self::settingsOf($providerRow);

		// Ledger row — one per attempt, append-only. The amount/currency are the FROZEN order's.
		$paymentId = self::createLedgerRow($order, $providerRow, 'initiated');

		$ctx = new Commerce2PaymentContext();
		$ctx->orderId     = (int) $order->id;
		$ctx->orderNumber = (string) $order->order_number;
		$ctx->amount      = (float) $order->total_gross;
		$ctx->currency    = (string) $order->currency;
		$ctx->paymentId   = $paymentId;
		$ctx->settings    = $settings;
		$ctx->testMode    = (bool) $providerRow->test_mode;
		$ctx->returnUrl   = isset($urls['returnUrl']) ? $urls['returnUrl'] : '';
		$ctx->webhookUrl  = isset($urls['webhookUrl']) ? $urls['webhookUrl'] : '';
		$ctx->cancelUrl   = isset($urls['cancelUrl']) ? $urls['cancelUrl'] : '';
		$ctx->billing     = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->billing_address_snapshot) ? $order->billing_address_snapshot : null);
		$ctx->shipping    = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : null);
		$ctx->payerEmail  = self::getPayerEmail($order);

		try {
			$result = $provider->startPayment($ctx);
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 payment start failed for provider "'.$providerRow->provider_key.'": '.$e->getMessage(), 'error');
			self::setLedgerStatus($paymentId, 'failed');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// Record the chosen provider on the order + stash the result payload (display instructions / embedded
		// client payload) on the ledger so the confirmation and bridge views can read it back without
		// re-invoking the provider.
		self::stampOrderProvider($order->id, $providerRow->provider_key);
		self::storeResultPayload($paymentId, $result);

		$settlesNow = ($result->action === Commerce2PaymentResult::ACTION_COMPLETE && $result->status === 'paid');

		// Advance the ledger to the provider-reported status — EXCEPT 'paid', which must go through
		// applyOutcome (setting it here first would make applyOutcome short-circuit on its already-paid
		// idempotency guard and never mark the ORDER paid).
		if (!empty($result->status) && !$settlesNow) {
			self::setLedgerStatus($paymentId, $result->status);
		}

		// An offline provider that settles inline (e.g. a paid-on-place method) → run the full money-truth
		// transition now: applyOutcome marks the ledger AND the order paid, amount-checked + idempotent.
		if ($settlesNow) {
			$outcome = Commerce2PaymentOutcome::paid(null, (float) $order->total_gross, (string) $order->currency);
			self::applyOutcome((int) $order->id, $outcome, $providerRow->provider_key, $paymentId);
		}

		return $result;
	}

	/**
	 * The sentence of an order's payment method on how it is paid (Commerce2PaymentProvider getPaymentNote(), "You
	 * will receive an invoice..."), as the customer's order page and the back office's show it. Read when it is
	 * shown, so a changed text holds for orders that exist. A store words it per method and order with the event
	 * onCbxPaymentNote(&$note, $providerKey, $order), or says nothing ('').
	 *
	 * @param object $order A cbx_order row
	 * @return string '' where the method has none or is gone
	 */
	public static function getPaymentNote($order) {

		$providerKey = (string) $order->payment_provider_key;
		$provider = ($providerKey !== '') ? Commerce2PaymentProviderRegistry::getProvider($providerKey) : null;
		$note = '';

		if ($provider && method_exists($provider, 'getPaymentNote')) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :key ORDER BY `published` DESC, `id` LIMIT 1",
				array('key' => $providerKey));
			$row = $db->loadObject();
			$note = (string) $provider->getPaymentNote($row ? self::settingsOf($row) : new KStorage(array()));
		}

		KenedoObserver::triggerEvent('onCbxPaymentNote', array(&$note, $providerKey, $order));

		return $note;
	}

	/**
	 * Marks an order paid by hand - the one door for it. The order screen's "Mark paid", the order
	 * form's Paid box, the API (`paid: true` on a sales order or an order) and the assistants all end
	 * here, so a by-hand payment is what a provider's is: a settled ledger row, pending moved on to
	 * confirmed, the transaction id, order.paid and the purchasing system's documents
	 * (applyOutcome()).
	 *
	 * @param int $orderId
	 * @return bool False when the order is missing or the outcome was refused (the log says why)
	 */
	public static function markPaidByHand($orderId) {

		$orderId = (int) $orderId;
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".$orderId);
		$order = $db->loadObject();

		if (!$order) {
			return false;
		}

		$providerKey = $order->payment_provider_key ? $order->payment_provider_key : 'manual';
		$raw = array('manual' => true, 'markedBy' => ConfigboxBackOfficeAccounts::getCurrentUserId());
		$outcome = Commerce2PaymentOutcome::paid('manual-'.$orderId, (float) $order->total_gross, (string) $order->currency, $raw);

		return self::applyOutcome($orderId, $outcome, $providerKey);
	}

	/**
	 * Apply a normalized outcome to an order — the SINGLE money-truth transition. Idempotent + amount-checked.
	 *
	 *  - Resolves/creates the ledger row (by paymentId, else by provider+transactionId — the UNIQUE makes a
	 *    replayed webhook a no-op).
	 *  - On 'paid': verifies the reported amount/currency against the FROZEN order (a mismatch is refused and
	 *    logged), then sets order.paid=1 / paid_on / provider+txn, advances status pending→confirmed, and marks
	 *    the ledger 'paid'. All inside one transaction.
	 *  - Already-paid order → no-op (returns true).
	 *
	 * @param int                     $orderId
	 * @param Commerce2PaymentOutcome $outcome
	 * @param string                  $providerKey
	 * @param int|null                $paymentId  the ledger row, when known (return/embedded); null for a webhook
	 * @return bool true if the outcome was applied (or was already applied); false on rejection/error
	 */
	public static function applyOutcome($orderId, Commerce2PaymentOutcome $outcome, $providerKey, $paymentId = null) {

		$orderId = (int) $orderId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".$orderId);
		$order = $db->loadObject();
		if (!$order) {
			KLog::log('Commerce 2 payment outcome for missing order "'.$orderId.'".', 'error');
			return false;
		}

		// Resolve the ledger row: prefer the explicit id; else the (provider_key, transaction_id) unique.
		$payment = self::resolveLedgerRow($paymentId, $providerKey, $outcome->transactionId, $orderId);

		// Idempotency: an already-paid order (or already-paid ledger row) is a no-op success.
		if ((int) $order->paid === 1) {
			return true;
		}
		if ($payment && $payment->status === 'paid') {
			return true;
		}

		// Non-paid outcomes just update the ledger; the order stays pending/unpaid.
		if ($outcome->status !== 'paid') {
			if ($payment) {
				self::updateLedger($payment->id, $outcome, $outcome->status);
			}
			return true;
		}

		// --- paid: verify amount + currency against the FROZEN order before honouring it. ---
		$expected = round((float) $order->total_gross, 2);
		$reported = ($outcome->amount !== null) ? round((float) $outcome->amount, 2) : $expected;
		$currencyOk = ($outcome->currency === null) || (strcasecmp((string) $outcome->currency, (string) $order->currency) === 0);
		if ($reported < $expected || !$currencyOk) {
			KLog::log('Commerce 2 payment amount/currency mismatch on order '.$orderId.' (expected '.$expected.' '.$order->currency.', got '.$reported.' '.$outcome->currency.') — refused.', 'error');
			if ($payment) {
				self::updateLedger($payment->id, $outcome, 'failed');
			}
			return false;
		}

		$promoted = false;

		$db->startTransaction();
		try {

			$now = self::now();

			// 0. Claimed first: of two outcomes arriving at once (the return and the webhook) only one marks the
			//    order paid, so the number, the events and the promotion happen once.
			$db->setPreparedQuery("UPDATE `#__cbx_order` SET `paid` = '1' WHERE `id` = :id AND `paid` != '1'", array('id' => $orderId));
			$db->query();
			if ((int) $db->getAffectedRows() !== 1) {
				$db->commitTransaction();
				return true;
			}

			// An order that waited for its online payment becomes the order now: its number, placed now
			// (ConfigboxCommerce2Provisional). A paid outcome always promotes - money never stays without its order.
			if (ConfigboxCommerce2Provisional::isProvisional($order)) {
				$promoted = ConfigboxCommerce2Provisional::claim($orderId);
			}

			// 1. The order becomes paid; pending advances to confirmed (payment is orthogonal to fulfilment,
			//    but a paid pending order is confirmed).
			$upd = new stdClass();
			$upd->id = $orderId;
			$upd->paid = 1;
			$upd->paid_on = $now;
			$upd->payment_provider_key = $providerKey;
			$upd->payment_transaction_id = $outcome->transactionId;
			if ($order->status === 'pending') {
				$upd->status = 'confirmed';
			}
			$db->updateObject('#__cbx_order', $upd, 'id');
			ConfigboxCommerceTouch::order($orderId);

			// 2. The ledger row records the settlement.
			if ($payment) {
				self::updateLedger($payment->id, $outcome, 'paid');
			}
			else {
				// No prior row (a pure webhook with no initiated row) — insert a settled one.
				self::insertSettledLedger($orderId, $providerKey, $outcome);
			}

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			KLog::log('Commerce 2 applyOutcome failed for order '.$orderId.': '.$e->getMessage(), 'error');
			return false;
		}

		if ($promoted) {
			ConfigboxCommerce2Provisional::finishPromotion($orderId);
		}

		$changes = array('paid' => array(false, true));
		if ($order->status === 'pending') {
			$changes['status'] = array('pending', 'confirmed');
		}
		$meta = array('providerKey' => (string) $providerKey, 'transactionId' => $outcome->transactionId);
		if (is_array($outcome->raw) && !empty($outcome->raw['manual'])) {
			$meta['markedByHand'] = true;
		}
		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_PAID, $orderId, $changes, $meta, 'paid');
		if ($order->status === 'pending') {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_STATUS_CHANGED, $orderId, array('status' => array('pending', 'confirmed')), array(), 'confirmed:'.$now);
		}

		// An order from a purchasing system: the confirmation and the invoice go back to it.
		ConfigboxPunchoutDocuments::onOrderChanged((int) $orderId, (string) $order->status, ($order->status === 'pending') ? 'confirmed' : (string) $order->status, false, true);

		// The payment mails - none of their own for an order that came with its payment (promoted above)
		ConfigboxCommerce2OrderMail::paymentReceived((int) $orderId, (string) $providerKey);

		// The invoice, when the store issues invoices on payment (ConfigboxCommerceInvoice) - never fails the payment
		ConfigboxCommerceInvoice::onOrderPaid((int) $orderId);

		KLog::log('Commerce 2 order '.$orderId.' marked paid via "'.$providerKey.'" (txn '.$outcome->transactionId.').', 'payment');
		return true;
	}

	/**
	 * The customer cancelled at the provider (its cancel link, nonce-checked by the caller): the order's open
	 * attempt (initiated or pending) is cancelled in the ledger, with who did it. A settled or closed attempt is left
	 * as it is - a cancel never undoes money.
	 *
	 * @param int    $orderId
	 * @param string $actor return (the customer's browser) | replaced (ordered in another window) - what the ledger
	 *                      row records as the cause
	 * @param bool   $withdrawn The provider took the payment back: no money can come in for it any more
	 * @return int The ledger row cancelled now, 0 for none
	 */
	public static function cancelOpenAttempt($orderId, $actor = 'return', $withdrawn = false) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `order_id` = :order AND `status` IN ('initiated', 'pending') ORDER BY `id` DESC LIMIT 1", array('order' => (int) $orderId));
		$payment = $db->loadObject();

		if (!$payment) {
			return 0;
		}

		$previous = json_decode((string) $payment->raw_response, true);
		$outcome = Commerce2PaymentOutcome::cancelled(($actor === 'replaced') ? 'Ordered in another window' : 'Customer cancelled at the provider');
		$outcome->raw = array_merge(is_array($previous) ? $previous : array(), array('cancelled' => array('actor' => (string) $actor, 'withdrawn' => (bool) $withdrawn, 'at' => self::now())));
		self::updateLedger((int) $payment->id, $outcome, 'cancelled');

		KLog::log('Commerce payment '.(int) $payment->id.' of order '.(int) $orderId.' cancelled ('.$actor.') at "'.$payment->provider_key.'".', 'payment');

		return (int) $payment->id;
	}

	/**
	 * Ends an order's open payment - what it was for is ordered already, or the customer cancelled: at the provider
	 * first, then in the ledger. The ledger says cancelled only when the provider took it back, so that a payment that
	 * may still come in is still asked about.
	 *
	 * @param object $order A cbx_order row
	 * @param string $actor replaced | return (the customer's cancel)
	 * @return int The ledger row that ended, 0 when it did not
	 */
	public static function withdraw($order, $actor = 'replaced') {

		$provider = Commerce2PaymentProviderRegistry::getProvider((string) $order->payment_provider_key);
		$ctx = $provider ? self::contextForOrder($order) : null;

		// A store's own provider need not have the base class
		if (!$ctx || !method_exists($provider, 'withdrawPayment') || !$provider->withdrawPayment($ctx)) {
			return 0;
		}

		return self::cancelOpenAttempt((int) $order->id, $actor, true);
	}

	/**
	 * The customer cancelled the payment (the caller checked the nonce). It ends at the provider too where that is
	 * possible, so that its page, still open somewhere, takes no money later. Where it can't end because it was paid a
	 * moment ago, the order is paid.
	 *
	 * @param object $order A cbx_order row
	 * @return int|null The ledger row cancelled now, 0 for none; null when the payment went through after all
	 */
	public static function cancelForCustomer($order) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_payment` WHERE `order_id` = :order AND `status` IN ('initiated', 'pending')", array('order' => (int) $order->id));
		if ((int) $db->loadResult() === 0) {
			return 0;
		}

		try {
			$paymentId = self::withdraw($order, 'return');
			if ($paymentId) {
				return $paymentId;
			}

			$provider = Commerce2PaymentProviderRegistry::getProvider((string) $order->payment_provider_key);
			$ctx = $provider ? self::contextForOrder($order) : null;
			$outcome = $ctx ? $provider->getPaymentStatus($ctx) : null;
			if ($outcome && $outcome->status === 'paid' && self::applyOutcome((int) $order->id, $outcome, (string) $order->payment_provider_key, $ctx->paymentId ?: null)) {
				return null;
			}
		}
		catch (Throwable $e) {
			KLog::log('Commerce: the cancelled payment of order '.(int) $order->id.' could not be ended at "'.$order->payment_provider_key.'": '.$e->getMessage(), 'error');
		}

		return self::cancelOpenAttempt((int) $order->id, 'return');
	}

	/**
	 * Whether an order's latest payment was taken back at the provider (withdraw()): no money can come in for it any more.
	 *
	 * @param object $order A cbx_order row
	 * @return bool
	 */
	public static function isWithdrawn($order) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status`, `raw_response` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1", array('order' => (int) $order->id));
		$payment = $db->loadObject();

		if (!$payment || $payment->status !== 'cancelled') {
			return false;
		}

		$raw = json_decode((string) $payment->raw_response, true);
		return !empty($raw['cancelled']['withdrawn']);
	}

	/**
	 * @param int $orderId
	 * @return bool Whether the order is paid as the database has it now, not as a request read it at its start
	 */
	public static function isPaidNow($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `paid` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		return ((int) $db->loadResult() === 1);
	}

	/**
	 * @param object $order A cbx_order row
	 * @return bool Whether its latest payment attempt is still open in the ledger (initiated or pending)
	 */
	public static function hasOpenAttempt($order) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1", array('order' => (int) $order->id));

		return in_array((string) $db->loadResult(), array('initiated', 'pending'), true);
	}

	/**
	 * Whether the payment page of an order may leave for the order its cart or quote became in another window
	 * (ConfigboxCommerce2Provisional::getReplacement()): not while its own payment is under way at the provider and
	 * can still bring money. A provider that cannot end an open payment page (PostFinance) may take the second
	 * window's money seconds after the first; that payment gets its own order, so the window waits for it instead
	 * of showing the other order and never asking again.
	 *
	 * A payment that stays pending for good (the visitor left at the bank) does not hold the window for ever: the page
	 * asks for about two minutes (POLL_TIMES in commerce2payment.js; longer where the provider sets config.waitSeconds), then says it takes longer, and its back link is
	 * there throughout. The housekeeping (ConfigboxModelCleanup::settleProvisionalOrders(),
	 * ConfigboxCommerce2Provisional::housekeeping()) asks the provider on; once the attempt is failed or cancelled
	 * (PostFinance ends an unpaid transaction after about 30 minutes) the page leads to the other order.
	 *
	 * @param object $order  A cbx_order row
	 * @param string $status What the provider says now (paid, pending, failed, cancelled); '' when it was not asked,
	 *                       then the ledger decides: an open attempt may still bring money
	 * @return bool
	 */
	public static function mayLeaveForReplacement($order, $status = '') {

		if (self::isWithdrawn($order)) {
			return true;
		}
		if ($status !== '') {
			return !in_array($status, array('paid', 'pending'), true);
		}

		return self::hasOpenAttempt($order) === false;
	}

	// ================================================================================================
	// Delegated payment (an AI agent pays with a credential its platform holds)
	// ================================================================================================

	/**
	 * Charges a delegated credential for a placed order: a ledger row of its own, the provider's charge,
	 * then the same applyOutcome every other channel goes through - amount-checked against the frozen
	 * order, order.paid and payment.status_changed included. The credential itself is never stored.
	 *
	 * @param object                        $providerRow The published provider row
	 * @param object                        $order       The frozen cbx_order row
	 * @param Commerce2DelegatedCredential $credential
	 * @param array                         $urls        {returnUrl, webhookUrl, cancelUrl}
	 * @return array {paymentId, status: paid|requires_action|failed, outcome: Commerce2PaymentOutcome}
	 */
	public static function chargeDelegated($providerRow, $order, Commerce2DelegatedCredential $credential, $urls) {

		$provider = Commerce2PaymentProviderRegistry::getProvider($providerRow->provider_key);
		$settings = self::settingsOf($providerRow);
		$settings->set('__test_mode', (string) (int) $providerRow->test_mode);

		$paymentId = self::createLedgerRow($order, $providerRow, 'initiated');
		self::stampOrderProvider($order->id, $providerRow->provider_key);

		$ctx = self::buildContext($order, $providerRow, $settings, $paymentId, $urls);

		Commerce2DelegatedHttp::setRedaction($credential);

		if (($provider instanceof Commerce2DelegatedPaymentProvider) == false
			|| !in_array($credential->type, $provider->getDelegatedCredentialTypes($settings), true)) {
			$outcome = Commerce2PaymentOutcome::declined('The payment method cannot charge this kind of credential.', 'unsupported_credential');
		}
		elseif ($credential->isExpired()) {
			$outcome = Commerce2PaymentOutcome::declined('The payment credential has expired.', 'expired_token');
		}
		elseif (isset($credential->allowance['max_amount']) && (int) $credential->allowance['max_amount'] < self::toMinor($ctx->amount, $ctx->currency)) {
			$outcome = Commerce2PaymentOutcome::declined('The payment credential allows less than the order total.', 'amount_exceeds_allowance');
		}
		elseif (!empty($credential->allowance['currency']) && strcasecmp((string) $credential->allowance['currency'], (string) $ctx->currency) !== 0) {
			$outcome = Commerce2PaymentOutcome::declined('The payment credential is for another currency.', 'currency_mismatch');
		}
		else {
			try {
				$outcome = $provider->chargeDelegatedCredential($ctx, $credential);
			}
			catch (Throwable $e) {
				KLog::log('Delegated payment on order '.(int) $order->id.' via "'.$providerRow->provider_key.'" errored: '.$credential->scrub($e->getMessage()), 'error');
				$outcome = Commerce2PaymentOutcome::declined('The payment service provider could not be reached.', 'processing_error');
			}
		}

		Commerce2DelegatedHttp::setRedaction(null);

		// What the ledger keeps: the provider's answer with the credential scrubbed out, and what the
		// credential was in words.
		$outcome->raw = array('delegated' => $credential->describe(), 'provider' => $credential->scrub($outcome->raw));
		if ($outcome->message !== null) {
			$outcome->message = $credential->scrub($outcome->message);
		}

		if ($outcome->status === 'paid') {
			$applied = self::applyOutcome((int) $order->id, $outcome, $providerRow->provider_key, $paymentId);
			$status = ($applied && self::ledgerStatus($paymentId) === 'paid') ? 'paid' : 'failed';
			if ($status === 'failed' && !$outcome->declineCode) {
				$outcome->declineCode = 'amount_mismatch';
				$outcome->message = 'The payment service provider reported another amount than the order total.';
			}
		}
		elseif ($outcome->status === 'requires_action') {
			self::updateLedger($paymentId, $outcome, 'pending');
			$status = 'requires_action';
		}
		else {
			if ($outcome->status !== 'failed') {
				$outcome->declineCode = $outcome->declineCode ?: 'processing_error';
			}
			self::updateLedger($paymentId, $outcome, 'failed');
			$status = 'failed';
		}

		KLog::log('Delegated payment '.$paymentId.' on order '.(int) $order->id.' via "'.$providerRow->provider_key.'" ('.$credential->type.'): '.$status
			.($outcome->declineCode ? ' ('.$outcome->declineCode.')' : ''), 'payment');

		return array('paymentId' => $paymentId, 'status' => $status, 'outcome' => $outcome);
	}

	/**
	 * Refunds a settled delegated payment at its provider; the ledger row becomes refunded.
	 *
	 * @param int $paymentId
	 * @return Commerce2PaymentOutcome
	 */
	public static function refundDelegated($paymentId) {
		return self::reverseDelegated($paymentId, 'paid', 'refunded');
	}

	/**
	 * Cancels a delegated payment that waits for 3-D Secure; the ledger row becomes cancelled.
	 *
	 * @param int $paymentId
	 * @return Commerce2PaymentOutcome
	 */
	public static function cancelDelegated($paymentId) {
		return self::reverseDelegated($paymentId, 'pending', 'cancelled');
	}

	/**
	 * @param int    $paymentId
	 * @param string $from The ledger status it must have
	 * @param string $to   refunded | cancelled
	 * @return Commerce2PaymentOutcome
	 */
	protected static function reverseDelegated($paymentId, $from, $to) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `id` = :id", array('id' => (int) $paymentId));
		$payment = $db->loadObject();

		if (!$payment) {
			return Commerce2PaymentOutcome::failed('There is no payment '.(int) $paymentId.'.');
		}
		if ($payment->status === $to) {
			return ($to === 'refunded') ? Commerce2PaymentOutcome::refunded($payment->transaction_id) : Commerce2PaymentOutcome::cancelled('already cancelled');
		}
		if ($payment->status !== $from || (string) $payment->transaction_id === '') {
			return Commerce2PaymentOutcome::failed('Payment '.(int) $paymentId.' is '.$payment->status.' - only a '.$from.' payment can be '.$to.'.');
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($payment->provider_key);
		if (($provider instanceof Commerce2DelegatedPaymentProvider) == false) {
			return Commerce2PaymentOutcome::failed('The payment method "'.$payment->provider_key.'" cannot '.(($to === 'refunded') ? 'refund' : 'cancel').' this payment.');
		}

		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :key ORDER BY `published` DESC, `id` LIMIT 1", array('key' => (string) $payment->provider_key));
		$providerRow = $db->loadObject();
		$settings = self::settingsOf($providerRow ?: new stdClass());
		$settings->set('__test_mode', $providerRow ? (string) (int) $providerRow->test_mode : '1');

		try {
			$outcome = ($to === 'refunded') ? $provider->refundDelegatedPayment($payment, $settings) : $provider->cancelDelegatedPayment($payment, $settings);
		}
		catch (Throwable $e) {
			$outcome = Commerce2PaymentOutcome::failed($e->getMessage());
		}

		if ($outcome->status === $to) {
			$previous = json_decode((string) $payment->raw_response, true);
			$outcome->raw = array_merge(is_array($previous) ? $previous : array(), array($to => $outcome->raw));
			$outcome->transactionId = $payment->transaction_id;
			self::updateLedger($payment->id, $outcome, $to);
			KLog::log('Delegated payment '.(int) $payment->id.' on order '.(int) $payment->order_id.' '.$to.' via "'.$payment->provider_key.'".', 'payment');
		}

		return $outcome;
	}

	/**
	 * The address of the person who pays: whoever is signed in, else the order's customer (an assistant or a
	 * provider's server starts the payment then). A customer who typed it in the checkout is not asked again.
	 *
	 * @param object $order
	 * @return string '' when there is none, or none a provider would take
	 */
	protected static function getPayerEmail($order) {

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$email = $partyId ? ConfigboxCommerce2Party::getContactEmail($partyId) : '';

		if ($email === '' && !empty($order->customer_party_id)) {
			$email = ConfigboxCommerce2Party::getContactEmail((int) $order->customer_party_id);
		}

		return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
	}

	/**
	 * @return Commerce2PaymentContext
	 */
	protected static function buildContext($order, $providerRow, $settings, $paymentId, $urls) {
		$ctx = new Commerce2PaymentContext();
		$ctx->orderId     = (int) $order->id;
		$ctx->orderNumber = (string) $order->order_number;
		$ctx->amount      = (float) $order->total_gross;
		$ctx->currency    = (string) $order->currency;
		$ctx->paymentId   = (int) $paymentId;
		$ctx->settings    = $settings;
		$ctx->testMode    = (bool) $providerRow->test_mode;
		$ctx->returnUrl   = isset($urls['returnUrl']) ? $urls['returnUrl'] : '';
		$ctx->webhookUrl  = isset($urls['webhookUrl']) ? $urls['webhookUrl'] : '';
		$ctx->cancelUrl   = isset($urls['cancelUrl']) ? $urls['cancelUrl'] : '';
		$ctx->billing     = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->billing_address_snapshot) ? $order->billing_address_snapshot : null);
		$ctx->shipping    = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : null);
		$ctx->payerEmail  = self::getPayerEmail($order);
		return $ctx;
	}

	/**
	 * An amount in the currency's smallest unit (cents; whole units for the zero-decimal currencies).
	 *
	 * @param float  $amount
	 * @param string $currency
	 * @return int
	 */
	public static function toMinor($amount, $currency = '') {
		$zeroDecimal = array('BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF');
		if (in_array(strtoupper((string) $currency), $zeroDecimal, true)) {
			return (int) round((float) $amount);
		}
		return (int) round((float) $amount * 100);
	}

	/**
	 * The idempotency key of a request to a payment service provider: the same whenever this payment sends this request,
	 * never the same in another store. The payment's id alone would not do - two stores on one provider account, or a copy
	 * of a store, reach the same id, and the provider takes the second payment for a repetition of the first.
	 *
	 * @param int    $paymentId #__cbx_payment id
	 * @param string $request   What is asked for: pay, capture, refund, ...
	 * @return string At most 45 characters for a request name of up to 12
	 */
	public static function getRequestKey($paymentId, $request = 'pay') {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `request_key` FROM `#__cbx_payment` WHERE `id` = :id", array('id' => (int) $paymentId));
		$random = (string) $db->loadResult();
		// Without one: a payment from before 3.8.374, which keeps the key it was sent with
		return 'cbx-'.$request.'-'.(int) $paymentId.($random !== '' ? '-'.$random : '');
	}

	// ================================================================================================
	// Ledger + helpers
	// ================================================================================================

	/** Create an 'initiated' (or given-status) ledger row for an attempt. Returns its id. */
	protected static function createLedgerRow($order, $providerRow, $status) {
		$db = KenedoPlatform::getDb();
		$row = new stdClass();
		$row->id = null;
		$row->order_id = (int) $order->id;
		$row->provider_key = (string) $providerRow->provider_key;
		$row->provider_id = (int) $providerRow->id;
		$row->status = $status;
		$row->amount = round((float) $order->total_gross, 4);
		$row->currency = (string) $order->currency;
		$row->currency_id = isset($order->currency_id) ? $order->currency_id : null;
		$row->transaction_id = null;
		$row->raw_response = null;
		$row->created_at = self::now();
		$row->updated_at = self::now();
		$row->request_key = bin2hex(random_bytes(8));
		$db->insertObject('#__cbx_payment', $row, 'id');
		// A payment of the order started: the order changed.
		ConfigboxCommerceTouch::order((int) $order->id);
		self::ledgerChanged((int) $row->id, null, $status);
		return (int) $row->id;
	}

	/** Insert an already-settled ledger row (a webhook that had no prior initiated row). */
	protected static function insertSettledLedger($orderId, $providerKey, Commerce2PaymentOutcome $outcome) {
		$db = KenedoPlatform::getDb();
		$row = new stdClass();
		$row->id = null;
		$row->order_id = (int) $orderId;
		$row->provider_key = (string) $providerKey;
		$row->provider_id = null;
		$row->status = 'paid';
		$row->amount = ($outcome->amount !== null) ? round((float) $outcome->amount, 4) : 0;
		$row->currency = (string) ($outcome->currency !== null ? $outcome->currency : '');
		// The currency's id where the store has the currency the provider reported.
		$reported = ($row->currency !== '') ? ConfigboxCurrencyHelper::getAnyCurrency($row->currency) : null;
		$row->currency_id = $reported ? (int) $reported->id : null;
		$row->transaction_id = $outcome->transactionId;
		$row->raw_response = ($outcome->raw !== null) ? json_encode($outcome->raw, JSON_UNESCAPED_SLASHES) : null;
		$row->created_at = self::now();
		$row->updated_at = self::now();
		$row->request_key = bin2hex(random_bytes(8));
		$db->insertObject('#__cbx_payment', $row, 'id');
		ConfigboxCommerceTouch::order((int) $orderId);
		self::ledgerChanged((int) $row->id, null, 'paid');
	}

	/** Update a ledger row's status + txn + raw payload. */
	protected static function updateLedger($paymentId, Commerce2PaymentOutcome $outcome, $status) {
		$from = self::ledgerStatus($paymentId);
		$db = KenedoPlatform::getDb();
		$upd = new stdClass();
		$upd->id = (int) $paymentId;
		$upd->status = $status;
		if ($outcome->transactionId !== null) {
			$upd->transaction_id = $outcome->transactionId;
		}
		if ($outcome->raw !== null) {
			$upd->raw_response = json_encode($outcome->raw, JSON_UNESCAPED_SLASHES);
		}
		$upd->updated_at = self::now();
		$db->updateObject('#__cbx_payment', $upd, 'id');
		ConfigboxCommerceTouch::child('#__cbx_payment', (int) $paymentId);
		self::ledgerChanged($paymentId, $from, $status);
	}

	/**
	 * Stash a start-result's client-facing payload on the ledger row so the confirmation page (offline
	 * instructions) and the bridge view (embedded / action_required client payload) can read it back without
	 * re-invoking the provider. Stored under known keys in raw_response.
	 */
	protected static function storeResultPayload($paymentId, Commerce2PaymentResult $result) {
		$payload = array('action' => $result->action);
		if ($result->instructionsHtml !== null) {
			$payload['instructionsHtml'] = $result->instructionsHtml;
		}
		if ($result->clientPayload !== null) {
			$payload['clientPayload'] = $result->clientPayload;
		}
		if ($result->message !== null) {
			$payload['message'] = $result->message;
		}
		$db = KenedoPlatform::getDb();
		$upd = new stdClass();
		$upd->id = (int) $paymentId;
		$upd->raw_response = json_encode($payload, JSON_UNESCAPED_SLASHES);
		$upd->updated_at = self::now();
		$db->updateObject('#__cbx_payment', $upd, 'id');
	}

	/** Set a ledger row's status (no txn/raw). */
	protected static function setLedgerStatus($paymentId, $status) {
		$from = self::ledgerStatus($paymentId);
		$db = KenedoPlatform::getDb();
		$upd = new stdClass();
		$upd->id = (int) $paymentId;
		$upd->status = $status;
		$upd->updated_at = self::now();
		$db->updateObject('#__cbx_payment', $upd, 'id');
		ConfigboxCommerceTouch::child('#__cbx_payment', (int) $paymentId);
		self::ledgerChanged($paymentId, $from, $status);
	}

	/**
	 * @param int $paymentId
	 * @return string|null The ledger row's status now
	 */
	protected static function ledgerStatus($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_payment` WHERE `id` = :id", array('id' => (int) $paymentId));
		$status = $db->loadResult();
		return ($status === null) ? null : (string) $status;
	}

	/**
	 * payment.status_changed, when the status did change (a new row changes from null).
	 *
	 * @param int         $paymentId
	 * @param string|null $from
	 * @param string      $to
	 */
	protected static function ledgerChanged($paymentId, $from, $to) {
		if ($from === $to) {
			return;
		}
		// The payments of an order that waits for its online payment are nobody's business yet: the store hears of
		// the one that settles it, once the order exists (ConfigboxCommerce2Provisional)
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT o.`awaiting_payment` FROM `#__cbx_payment` AS p JOIN `#__cbx_order` AS o ON o.`id` = p.`order_id` WHERE p.`id` = :id", array('id' => (int) $paymentId));
		if ((int) $db->loadResult() === 1) {
			return;
		}
		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::PAYMENT_STATUS_CHANGED, (int) $paymentId, array('status' => array($from, (string) $to)), array(), (string) $to);
	}

	/** Record the chosen provider on the order (the txn is stamped only when it settles). */
	protected static function stampOrderProvider($orderId, $providerKey) {
		$db = KenedoPlatform::getDb();
		$upd = new stdClass();
		$upd->id = (int) $orderId;
		$upd->payment_provider_key = (string) $providerKey;
		$db->updateObject('#__cbx_order', $upd, 'id');
		ConfigboxCommerceTouch::order($orderId);
	}

	/**
	 * Find the ledger row for an outcome: by explicit id, else by the (provider_key, transaction_id) unique
	 * (the webhook path), else the most recent non-terminal row for the order.
	 *
	 * @return object|null
	 */
	protected static function resolveLedgerRow($paymentId, $providerKey, $transactionId, $orderId) {
		$db = KenedoPlatform::getDb();

		if ($paymentId) {
			$db->setQuery("SELECT * FROM `#__cbx_payment` WHERE `id` = ".(int) $paymentId);
			$row = $db->loadObject();
			if ($row) { return $row; }
		}

		if ($transactionId !== null && $transactionId !== '') {
			$db->setQuery("SELECT * FROM `#__cbx_payment`
				WHERE `provider_key` = '".$db->getEscaped($providerKey)."' AND `transaction_id` = '".$db->getEscaped($transactionId)."' LIMIT 1");
			$row = $db->loadObject();
			if ($row) { return $row; }
		}

		// Fall back to the latest still-open attempt for this order (a webhook with no txn echoed on our side).
		$db->setQuery("SELECT * FROM `#__cbx_payment`
			WHERE `order_id` = ".(int) $orderId." AND `status` IN ('initiated','pending')
			ORDER BY `id` DESC LIMIT 1");
		return $db->loadObject();
	}

	/**
	 * Rebuild a Commerce2PaymentContext for an already-frozen order (for the on-page confirm / status
	 * endpoints, which act on an order that startPayment already began). The provider row is the one the payment
	 * was begun with (see providerRowForOrder). Returns null if the provider is unavailable.
	 *
	 * @param object $order  the frozen cbx_order row
	 * @param array  $urls   optional {returnUrl, cancelUrl, webhookUrl}
	 * @return Commerce2PaymentContext|null
	 */
	public static function contextForOrder($order, $urls = array()) {
		$db = KenedoPlatform::getDb();
		$providerRow = self::providerRowForOrder($order);
		if (!$providerRow) {
			return null;
		}

		$ctx = new Commerce2PaymentContext();
		$ctx->orderId     = (int) $order->id;
		$ctx->orderNumber = (string) $order->order_number;
		$ctx->amount      = (float) $order->total_gross;
		$ctx->currency    = (string) $order->currency;
		$ctx->settings    = self::settingsOf($providerRow);
		$ctx->testMode    = (bool) $providerRow->test_mode;
		$ctx->returnUrl   = isset($urls['returnUrl']) ? $urls['returnUrl'] : '';
		$ctx->webhookUrl  = isset($urls['webhookUrl']) ? $urls['webhookUrl'] : '';
		$ctx->cancelUrl   = isset($urls['cancelUrl']) ? $urls['cancelUrl'] : '';
		$ctx->billing     = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->billing_address_snapshot) ? $order->billing_address_snapshot : null);
		$ctx->shipping    = ConfigboxAddressStoreFields::getPublicSnapshot(isset($order->shipping_address_snapshot) ? $order->shipping_address_snapshot : null);
		$ctx->payerEmail  = self::getPayerEmail($order);

		// The latest attempt's ledger id, so confirm can resolve the right row.
		$db->setQuery("SELECT `id` FROM `#__cbx_payment` WHERE `order_id` = ".(int) $order->id." ORDER BY `id` DESC LIMIT 1");
		$ctx->paymentId = (int) $db->loadResult();

		return $ctx;
	}

	/**
	 * The published provider row an order's payment goes through: the row its latest attempt was begun with, so a
	 * store with two rows of one provider (two accounts, or one for agents and one for the checkout) settles with
	 * the keys the payment was made with. Without an attempt, the first published row of the order's provider.
	 *
	 * @param object $order the frozen cbx_order row
	 * @return object|null
	 */
	public static function providerRowForOrder($order) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `provider`.* FROM `#__cbx_payment` AS `payment`
			JOIN `#__cbx_payment_provider` AS `provider` ON `provider`.`id` = `payment`.`provider_id`
			WHERE `payment`.`order_id` = :order AND `provider`.`provider_key` = :providerKey AND `provider`.`published` = 1
			ORDER BY `payment`.`id` DESC LIMIT 1", array('order' => (int) $order->id, 'providerKey' => (string) $order->payment_provider_key));
		$providerRow = $db->loadObject();
		if ($providerRow) {
			return $providerRow;
		}
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :providerKey AND `published` = 1 ORDER BY `id` LIMIT 1",
			array('providerKey' => (string) $order->payment_provider_key));
		return $db->loadObject() ?: null;
	}

	/** Build a settings accessor (->get($key)) over a provider row's JSON settings. */
	public static function settingsOf($providerRow) {
		$data = array();
		if (!empty($providerRow->settings)) {
			$decoded = json_decode((string) $providerRow->settings, true);
			if (is_array($decoded)) {
				$data = Commerce2ProviderSecrets::decryptAll($decoded);
			}
		}
		return new KStorage($data);
	}

	protected static function now() {
		return KenedoTimeHelper::getFormattedOnly('now', 'datetime');
	}

}
