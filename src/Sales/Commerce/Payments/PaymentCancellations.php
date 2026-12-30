<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentOutcome;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Throwable;

/**
 * Ending an order's open payment: in the ledger, and at the provider where the provider can take it back.
 *
 * A cancel never undoes money: a settled or closed attempt is left as it is.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentCancellations`.
 */
class PaymentCancellations
{
    public function __construct(
        protected PaymentLedger $ledger,
        protected PaymentProviders $providers,
        protected PaymentContexts $contexts,
        protected PaymentOutcomes $outcomes
    ) {
    }

    /**
     * The customer cancelled at the provider (its cancel link, nonce-checked by the caller): the order's open
     * attempt (initiated or pending) is cancelled in the ledger, with who did it.
     *
     * @param string $actor     return (the customer's browser) | replaced (ordered in another window) - what the
     *                          ledger row records as the cause
     * @param bool   $withdrawn The provider took the payment back: no money can come in for it any more
     * @return int The ledger row cancelled now, 0 for none
     */
    #[LegacyName('Commerce2PaymentService::cancelOpenAttempt')]
    public function cancelOpenAttempt(int $orderId, string $actor = 'return', bool $withdrawn = false): int
    {
        $payment = $this->ledger->getOpenAttempt($orderId);

        if ($payment === null) {
            return 0;
        }

        $paymentId = $payment->int('id');
        $previous = \json_decode($payment->string('raw_response'), true);
        $outcome = Commerce2PaymentOutcome::cancelled(($actor === 'replaced') ? 'Ordered in another window' : 'Customer cancelled at the provider');
        $outcome->raw = \array_merge(\is_array($previous) ? $previous : [], ['cancelled' => ['actor' => $actor, 'withdrawn' => $withdrawn, 'at' => $this->ledger->now()]]);
        $this->ledger->update($paymentId, $outcome, 'cancelled');

        KLog::log('Commerce payment ' . $paymentId . ' of order ' . $orderId . ' cancelled (' . $actor . ') at "' . $payment->string('provider_key') . '".', 'payment');

        return $paymentId;
    }

    /**
     * Ends an order's open payment - what it was for is ordered already, or the customer cancelled: at the
     * provider first, then in the ledger. The ledger says cancelled only when the provider took it back, so that
     * a payment that may still come in is still asked about.
     *
     * @param object $order A row of `#__cbx_order`
     * @param string $actor replaced | return (the customer's cancel)
     * @return int The ledger row that ended, 0 when it did not
     */
    #[LegacyName('Commerce2PaymentService::withdraw')]
    public function withdraw(object $order, string $actor = 'replaced'): int
    {
        $row = new Row(\get_object_vars($order));
        $provider = $this->providers->get($row->string('payment_provider_key'));
        $ctx = ($provider !== null) ? $this->contexts->forOrder($order) : null;

        // A store's own provider need not have the base class
        if ($provider === null || $ctx === null || !\method_exists($provider, 'withdrawPayment') || !$provider->withdrawPayment($ctx)) {
            return 0;
        }

        return $this->cancelOpenAttempt($row->int('id'), $actor, true);
    }

    /**
     * The customer cancelled the payment (the caller checked the nonce). It ends at the provider too where that
     * is possible, so that its page, still open somewhere, takes no money later. Where it cannot end because it
     * was paid a moment ago, the order is paid.
     *
     * @param object $order A row of `#__cbx_order`
     * @return int|null The ledger row cancelled now, 0 for none; null when the payment went through after all
     */
    #[LegacyName('Commerce2PaymentService::cancelForCustomer')]
    public function cancelForCustomer(object $order): ?int
    {
        $row = new Row(\get_object_vars($order));
        $orderId = $row->int('id');
        $providerKey = $row->string('payment_provider_key');

        if ($this->ledger->countOpenAttempts($orderId) === 0) {
            return 0;
        }

        try {
            $paymentId = $this->withdraw($order, 'return');

            if ($paymentId) {
                return $paymentId;
            }

            $provider = $this->providers->get($providerKey);
            $ctx = ($provider !== null) ? $this->contexts->forOrder($order) : null;
            $outcome = ($provider !== null && $ctx !== null) ? $provider->getPaymentStatus($ctx) : null;

            if ($outcome instanceof Commerce2PaymentOutcome && $ctx !== null && $outcome->status === 'paid'
                && $this->outcomes->apply($orderId, $outcome, $providerKey, ((int) $ctx->paymentId) ?: null)) {
                return null;
            }
        } catch (Throwable $e) {
            KLog::log('Commerce: the cancelled payment of order ' . $orderId . ' could not be ended at "' . $providerKey . '": ' . $e->getMessage(), 'error');
        }

        return $this->cancelOpenAttempt($orderId, 'return');
    }
}
