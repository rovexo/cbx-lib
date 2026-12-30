<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentOutcome;
use Exception;
use KLog;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The one place that marks an order paid.
 *
 * The synchronous browser return AND the asynchronous webhook both end in apply(), so the two paths cannot
 * diverge (the bug class where a return and a notification marked "paid" differently). apply() is idempotent (a
 * replayed webhook is a no-op) and verifies the reported amount and currency against the FROZEN order before
 * honouring `paid` - a spoofed or under-paid callback can never flip an order to paid.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentOutcomes`.
 *
 * @see docs/internal/specs/com_configbox_commerce2_payment_plan.md
 */
class PaymentOutcomes
{
    public function __construct(
        protected Database $database,
        protected PaymentLedger $ledger,
        protected ProvisionalOrders $provisional,
        protected PaidOrderFollowUps $followUps,
        protected DocumentChangeTimes $changeTimes,
        protected WebhookEmitter $webhooks,
        protected BackOfficeAccounts $backOfficeAccounts
    ) {
    }

    /**
     * Applies a normalized outcome to an order - the SINGLE money-truth transition. Idempotent and amount-checked.
     *
     *  - Finds the ledger row (by its id, else by the provider's transaction, else the order's open attempt).
     *  - On 'paid': verifies the reported amount and currency against the FROZEN order (a mismatch is refused and
     *    logged), then sets the order paid with the time, the provider and the transaction, moves a pending order
     *    on to confirmed and marks the ledger row paid. All inside one transaction.
     *  - An order that is paid already: nothing happens (true).
     *  - An outcome that is not 'paid' only updates the ledger; the order stays as it is.
     *
     * @param string|null $providerKey The provider the outcome comes from; null leaves the order's provider as it is
     * @param int|null    $paymentId   The ledger row when it is known (a return, card fields on the page); null
     *                                 for a webhook
     * @return bool True when the outcome was applied or had been applied before; false when it was refused or failed
     */
    #[LegacyName('Commerce2PaymentService::applyOutcome')]
    public function apply(int $orderId, Commerce2PaymentOutcome $outcome, ?string $providerKey, ?int $paymentId = null): bool
    {
        $found = $this->database->getRow('SELECT * FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]);

        if ($found === null) {
            KLog::log('Commerce 2 payment outcome for missing order "' . $orderId . '".', 'error');

            return false;
        }

        $order = new Row($found);
        $key = (string) $providerKey;
        $payment = $this->ledger->resolve($paymentId, $key, $outcome->transactionId, $orderId);

        // Idempotency: an order that is paid already (or a ledger row that is) is a success with nothing to do
        if ($order->int('paid') === 1) {
            return true;
        }

        if ($payment !== null && $payment->string('status') === 'paid') {
            return true;
        }

        // Outcomes that are not paid just update the ledger; the order stays pending or unpaid
        if ($outcome->status !== 'paid') {
            if ($payment !== null) {
                $this->ledger->update($payment->int('id'), $outcome, \is_scalar($outcome->status) ? (string) $outcome->status : null);
            }

            return true;
        }

        // Paid: the amount and the currency against the FROZEN order before it is honoured
        $expected = \round($order->float('total_gross'), 2);
        $reported = ($outcome->amount !== null) ? \round(\is_scalar($outcome->amount) ? (float) $outcome->amount : 0.0, 2) : $expected;
        $currency = \is_scalar($outcome->currency) ? (string) $outcome->currency : '';
        $currencyOk = ($outcome->currency === null) || (\strcasecmp($currency, $order->string('currency')) === 0);

        if ($reported < $expected || !$currencyOk) {
            KLog::log('Commerce 2 payment amount/currency mismatch on order ' . $orderId . ' (expected ' . $expected . ' ' . $order->string('currency') . ', got ' . $reported . ' ' . $currency . ') — refused.', 'error');

            if ($payment !== null) {
                $this->ledger->update($payment->int('id'), $outcome, 'failed');
            }

            return false;
        }

        $now = $this->ledger->now();
        $wasPending = ($order->string('status') === 'pending');
        $promoted = false;

        try {
            $claimed = $this->database->transaction(function () use ($orderId, $outcome, $providerKey, $key, $payment, $found, $now, $wasPending, &$promoted): bool {
                // Claimed first: of two outcomes arriving at once (the return and the webhook) only one marks the
                // order paid, so the number, the events and the promotion happen once
                if ($this->database->run("UPDATE `#__cbx_order` SET `paid` = '1' WHERE `id` = :id AND `paid` != '1'", ['id' => $orderId]) !== 1) {
                    return false;
                }

                // An order that waited for its online payment becomes the order now: its number, placed now. A paid
                // outcome always promotes - money never stays without its order
                if ($this->provisional->isProvisional((object) $found)) {
                    $promoted = $this->provisional->claim($orderId);
                }

                // The order becomes paid; pending advances to confirmed (payment is orthogonal to fulfilment, but
                // a paid pending order is confirmed)
                $columns = ['paid' => '1', 'paid_on' => $now];

                if ($providerKey !== null) {
                    $columns['payment_provider_key'] = $providerKey;
                }

                if (\is_scalar($outcome->transactionId)) {
                    $columns['payment_transaction_id'] = (string) $outcome->transactionId;
                }

                if ($wasPending) {
                    $columns['status'] = 'confirmed';
                }

                $set = [];

                foreach (\array_keys($columns) as $column) {
                    $set[] = '`' . $column . '` = :' . $column;
                }

                $this->database->run('UPDATE `#__cbx_order` SET ' . \implode(', ', $set) . ' WHERE `id` = :id', $columns + ['id' => $orderId]);
                $this->changeTimes->touchOrders([$orderId]);

                // The ledger row records the settlement
                if ($payment !== null) {
                    $this->ledger->update($payment->int('id'), $outcome, 'paid');
                } else {
                    // No row before (a webhook alone, without an attempt's row): a settled one
                    $this->ledger->insertSettled($orderId, $key, $outcome);
                }

                return true;
            });
        } catch (Exception $e) {
            KLog::log('Commerce 2 applyOutcome failed for order ' . $orderId . ': ' . $e->getMessage(), 'error');

            return false;
        }

        if (!$claimed) {
            return true;
        }

        if ($promoted) {
            $this->provisional->finishPromotion($orderId);
        }

        $changes = ['paid' => [false, true]];

        if ($wasPending) {
            $changes['status'] = ['pending', 'confirmed'];
        }

        $meta = ['providerKey' => $key, 'transactionId' => $outcome->transactionId];

        if (\is_array($outcome->raw) && !empty($outcome->raw['manual'])) {
            $meta['markedByHand'] = true;
        }

        $this->webhooks->emit(WebhookEvents::ORDER_PAID, $orderId, $changes, $meta, 'paid');

        if ($wasPending) {
            $this->webhooks->emit(WebhookEvents::ORDER_STATUS_CHANGED, $orderId, ['status' => ['pending', 'confirmed']], [], 'confirmed:' . $now);
        }

        // An order from a purchasing system: the confirmation and the invoice go back to it
        $this->followUps->tellPurchasingSystem($orderId, $order->string('status'), $wasPending ? 'confirmed' : $order->string('status'));

        // The payment mails - none of their own for an order that came with its payment (promoted above)
        $this->followUps->notePaymentReceived($orderId, $key);

        // The invoice, when the store issues invoices on payment - never fails the payment
        $this->followUps->issueInvoice($orderId);

        KLog::log('Commerce 2 order ' . $orderId . ' marked paid via "' . $key . '" (txn ' . (\is_scalar($outcome->transactionId) ? (string) $outcome->transactionId : '') . ').', 'payment');

        return true;
    }

    /**
     * Marks an order paid by hand - the one door for it. The order screen's "Mark paid", the order form's Paid
     * box, the API (`paid: true` on a sales order or an order) and the assistants all end here, so a by-hand
     * payment is what a provider's is: a settled ledger row, pending moved on to confirmed, the transaction id,
     * order.paid and the purchasing system's documents (apply()).
     *
     * @return bool False when the order is missing or the outcome was refused (the log says why)
     */
    #[LegacyName('Commerce2PaymentService::markPaidByHand')]
    public function markPaidByHand(int $orderId): bool
    {
        $order = Row::of($this->database->getRow('SELECT * FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]));

        if ($order === null) {
            return false;
        }

        $providerKey = $order->string('payment_provider_key');
        // '0' counts as no provider, as it always did
        $providerKey = $providerKey ? $providerKey : 'manual';
        $raw = ['manual' => true, 'markedBy' => $this->backOfficeAccounts->getCurrentUserId()];
        $outcome = Commerce2PaymentOutcome::paid('manual-' . $orderId, $order->float('total_gross'), $order->string('currency'), $raw);

        return $this->apply($orderId, $outcome, $providerKey);
    }
}
