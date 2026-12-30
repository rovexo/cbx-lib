<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Commerce\Payments\DelegatedPayments;
use Rovexo\CbxCore\Sales\Commerce\Payments\MinorUnits;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentCancellations;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentContexts;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentNotes;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentOutcomes;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentRecords;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentRequestKeys;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentStarts;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentStates;
use Rovexo\CbxCore\Sales\Commerce\Payments\ProviderSettings;

/**
 * Commerce2PaymentService - the name from before the namespaces: the one place that starts a payment and the one
 * place that marks an order paid. Every method forwards to a service; new code asks for that.
 *
 * Both the synchronous browser return AND the asynchronous webhook funnel through applyOutcome(), so the two
 * paths cannot diverge (the legacy bug-class where a return and an IPN marked "paid" differently). applyOutcome
 * is idempotent (a replayed webhook is a no-op) and verifies the reported amount/currency against the FROZEN
 * order before honouring `paid` - a spoofed or under-paid callback can never flip an order to paid.
 *
 * Rovexo\CbxCore\Sales\Commerce\Payments:
 *   PaymentStarts         begins a payment for a frozen order at its provider
 *   PaymentOutcomes       applies a provider's outcome to an order (the single money-truth transition), and marks
 *                         an order paid by hand
 *   PaymentCancellations  ends an order's open payment: in the ledger, and at the provider where it can
 *   PaymentStates         paid now, an open attempt, withdrawn, whether the payment page may leave
 *   PaymentNotes          the sentence of an order's payment method on how it is paid
 *   PaymentContexts       what a provider is handed about an order's payment
 *   PaymentRecords        the provider row an order's payment goes through
 *   ProviderSettings      a provider row's settings as its provider reads them
 *   DelegatedPayments     an AI agent pays with a credential its platform holds: charge, refund, cancel
 *   PaymentRequestKeys    the idempotency key of a request to a provider
 *   MinorUnits            an amount in the currency's smallest unit
 *   PaymentLedger         every write of `#__cbx_payment` (no old name led here: the protected methods are gone)
 *
 * The payment providers themselves are not part of it: `payment_providers/<key>/provider.php` in the component or
 * in the customization folder, found by Commerce2PaymentProviderRegistry as before.
 *
 * Orders and provider rows are taken as callers always passed them (rows of the database class, with ids as text
 * or as numbers); ids as numbers or as text.
 *
 * @see Commerce2PaymentProvider
 * @see docs/internal/modernization/old-and-new-names.md
 */
class Commerce2PaymentService {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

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
	 * @see PaymentStarts::start()
	 */
	public static function startPayment($providerRow, $order, $urls) {
		return Cbx::get(PaymentStarts::class)->start(is_object($providerRow) ? $providerRow : new stdClass(), is_object($order) ? $order : new stdClass(), is_array($urls) ? $urls : array());
	}

	/**
	 * The sentence of an order's payment method on how it is paid (Commerce2PaymentProvider getPaymentNote(), "You
	 * will receive an invoice..."), as the customer's order page and the back office's show it. Read when it is
	 * shown, so a changed text holds for orders that exist. A store words it per method and order with the event
	 * onCbxPaymentNote(&$note, $providerKey, $order), or says nothing ('').
	 *
	 * @param object $order A cbx_order row
	 * @return string '' where the method has none or is gone
	 * @see PaymentNotes::getNote()
	 */
	public static function getPaymentNote($order) {
		return Cbx::get(PaymentNotes::class)->getNote(is_object($order) ? $order : new stdClass());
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
	 * @see PaymentOutcomes::markPaidByHand()
	 */
	public static function markPaidByHand($orderId) {
		return Cbx::get(PaymentOutcomes::class)->markPaidByHand((int) $orderId);
	}

	/**
	 * Apply a normalized outcome to an order - the SINGLE money-truth transition. Idempotent + amount-checked.
	 *
	 *  - Resolves/creates the ledger row (by paymentId, else by provider+transactionId - the UNIQUE makes a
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
	 * @see PaymentOutcomes::apply()
	 */
	public static function applyOutcome($orderId, Commerce2PaymentOutcome $outcome, $providerKey, $paymentId = null) {
		return Cbx::get(PaymentOutcomes::class)->apply((int) $orderId, $outcome, is_scalar($providerKey) ? (string) $providerKey : null, $paymentId ? (int) $paymentId : null);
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
	 * @see PaymentCancellations::cancelOpenAttempt()
	 */
	public static function cancelOpenAttempt($orderId, $actor = 'return', $withdrawn = false) {
		return Cbx::get(PaymentCancellations::class)->cancelOpenAttempt((int) $orderId, (string) $actor, (bool) $withdrawn);
	}

	/**
	 * Ends an order's open payment - what it was for is ordered already, or the customer cancelled: at the provider
	 * first, then in the ledger. The ledger says cancelled only when the provider took it back, so that a payment that
	 * may still come in is still asked about.
	 *
	 * @param object $order A cbx_order row
	 * @param string $actor replaced | return (the customer's cancel)
	 * @return int The ledger row that ended, 0 when it did not
	 * @see PaymentCancellations::withdraw()
	 */
	public static function withdraw($order, $actor = 'replaced') {
		return Cbx::get(PaymentCancellations::class)->withdraw(is_object($order) ? $order : new stdClass(), (string) $actor);
	}

	/**
	 * The customer cancelled the payment (the caller checked the nonce). It ends at the provider too where that is
	 * possible, so that its page, still open somewhere, takes no money later. Where it can't end because it was paid a
	 * moment ago, the order is paid.
	 *
	 * @param object $order A cbx_order row
	 * @return int|null The ledger row cancelled now, 0 for none; null when the payment went through after all
	 * @see PaymentCancellations::cancelForCustomer()
	 */
	public static function cancelForCustomer($order) {
		return Cbx::get(PaymentCancellations::class)->cancelForCustomer(is_object($order) ? $order : new stdClass());
	}

	/**
	 * Whether an order's latest payment was taken back at the provider (withdraw()): no money can come in for it any more.
	 *
	 * @param object $order A cbx_order row
	 * @return bool
	 * @see PaymentStates::isWithdrawn()
	 */
	public static function isWithdrawn($order) {
		return Cbx::get(PaymentStates::class)->isWithdrawn((int) ($order->id ?? 0));
	}

	/**
	 * @param int $orderId
	 * @return bool Whether the order is paid as the database has it now, not as a request read it at its start
	 * @see PaymentStates::isPaidNow()
	 */
	public static function isPaidNow($orderId) {
		return Cbx::get(PaymentStates::class)->isPaidNow((int) $orderId);
	}

	/**
	 * @param object $order A cbx_order row
	 * @return bool Whether its latest payment attempt is still open in the ledger (initiated or pending)
	 * @see PaymentStates::hasOpenAttempt()
	 */
	public static function hasOpenAttempt($order) {
		return Cbx::get(PaymentStates::class)->hasOpenAttempt((int) ($order->id ?? 0));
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
	 * @see PaymentStates::mayLeaveForReplacement()
	 */
	public static function mayLeaveForReplacement($order, $status = '') {
		// What is no text is neither paid nor pending, as it always counted
		return Cbx::get(PaymentStates::class)->mayLeaveForReplacement((int) ($order->id ?? 0), is_string($status) ? $status : 'other');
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
	 * @see DelegatedPayments::charge()
	 */
	public static function chargeDelegated($providerRow, $order, Commerce2DelegatedCredential $credential, $urls) {
		return Cbx::get(DelegatedPayments::class)->charge(is_object($providerRow) ? $providerRow : new stdClass(), is_object($order) ? $order : new stdClass(), $credential, is_array($urls) ? $urls : array());
	}

	/**
	 * Refunds a settled delegated payment at its provider; the ledger row becomes refunded.
	 *
	 * @param int $paymentId
	 * @return Commerce2PaymentOutcome
	 * @see DelegatedPayments::refund()
	 */
	public static function refundDelegated($paymentId) {
		return Cbx::get(DelegatedPayments::class)->refund((int) $paymentId);
	}

	/**
	 * Cancels a delegated payment that waits for 3-D Secure; the ledger row becomes cancelled.
	 *
	 * @param int $paymentId
	 * @return Commerce2PaymentOutcome
	 * @see DelegatedPayments::cancel()
	 */
	public static function cancelDelegated($paymentId) {
		return Cbx::get(DelegatedPayments::class)->cancel((int) $paymentId);
	}

	/**
	 * An amount in the currency's smallest unit (cents; whole units for the zero-decimal currencies).
	 *
	 * @param float  $amount
	 * @param string $currency
	 * @return int
	 * @see MinorUnits::of()
	 */
	public static function toMinor($amount, $currency = '') {
		return Cbx::get(MinorUnits::class)->of((float) $amount, is_scalar($currency) ? (string) $currency : '');
	}

	/**
	 * The idempotency key of a request to a payment service provider: the same whenever this payment sends this request,
	 * never the same in another store. The payment's id alone would not do - two stores on one provider account, or a copy
	 * of a store, reach the same id, and the provider takes the second payment for a repetition of the first.
	 *
	 * @param int    $paymentId #__cbx_payment id
	 * @param string $request   What is asked for: pay, capture, refund, ...
	 * @return string At most 45 characters for a request name of up to 12
	 * @see PaymentRequestKeys::get()
	 */
	public static function getRequestKey($paymentId, $request = 'pay') {
		return Cbx::get(PaymentRequestKeys::class)->get((int) $paymentId, (string) $request);
	}

	/**
	 * Rebuild a Commerce2PaymentContext for an already-frozen order (for the on-page confirm / status
	 * endpoints, which act on an order that startPayment already began). The provider row is the one the payment
	 * was begun with (see providerRowForOrder). Returns null if the provider is unavailable.
	 *
	 * @param object $order  the frozen cbx_order row
	 * @param array  $urls   optional {returnUrl, cancelUrl, webhookUrl}
	 * @return Commerce2PaymentContext|null
	 * @see PaymentContexts::forOrder()
	 */
	public static function contextForOrder($order, $urls = array()) {
		return Cbx::get(PaymentContexts::class)->forOrder(is_object($order) ? $order : new stdClass(), is_array($urls) ? $urls : array());
	}

	/**
	 * The published provider row an order's payment goes through: the row its latest attempt was begun with, so a
	 * store with two rows of one provider (two accounts, or one for agents and one for the checkout) settles with
	 * the keys the payment was made with. Without an attempt, the first published row of the order's provider.
	 *
	 * @param object $order the frozen cbx_order row
	 * @return object|null
	 * @see PaymentRecords::getProviderRowOfOrder()
	 */
	public static function providerRowForOrder($order) {
		$providerKey = $order->payment_provider_key ?? '';
		return Cbx::get(PaymentRecords::class)->getProviderRowOfOrder((int) ($order->id ?? 0), is_scalar($providerKey) ? (string) $providerKey : '');
	}

	/**
	 * Build a settings accessor (->get($key)) over a provider row's JSON settings.
	 *
	 * @param object $providerRow A cbx_payment_provider row
	 * @return KStorage
	 * @see ProviderSettings::of()
	 */
	public static function settingsOf($providerRow) {
		return Cbx::get(ProviderSettings::class)->of(is_object($providerRow) ? $providerRow : new stdClass());
	}

}
