<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2DelegatedCredential;
use Commerce2DelegatedPaymentProvider;
use Commerce2PaymentOutcome;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use stdClass;
use Throwable;

/**
 * Delegated payments: an AI agent pays with a credential its platform holds. A charge is a ledger row of its
 * own, the provider's charge, then the same PaymentOutcomes::apply() every other channel goes through -
 * amount-checked against the frozen order, order.paid and payment.status_changed included. The credential itself
 * is never stored.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\DelegatedPayments`.
 */
class DelegatedPayments
{
    public function __construct(
        protected PaymentProviders $providers,
        protected ProviderSettings $settings,
        protected PaymentRecords $records,
        protected PaymentLedger $ledger,
        protected PaymentContexts $contexts,
        protected PaymentOutcomes $outcomes,
        protected MinorUnits $minorUnits,
        protected DelegatedRedaction $redaction
    ) {
    }

    /**
     * Charges a delegated credential for a placed order.
     *
     * @param object                  $providerRow The published row of `#__cbx_payment_provider`
     * @param object                  $order       The frozen row of `#__cbx_order`
     * @param array<string, string> $urls        returnUrl, webhookUrl, cancelUrl
     * @return array{paymentId: int, status: string, outcome: Commerce2PaymentOutcome} status: paid, requires_action
     *                                                                                 or failed
     */
    #[LegacyName('Commerce2PaymentService::chargeDelegated')]
    public function charge(object $providerRow, object $order, Commerce2DelegatedCredential $credential, array $urls): array
    {
        $row = new Row(\get_object_vars($providerRow));
        $orderRow = new Row(\get_object_vars($order));
        $providerKey = $row->string('provider_key');
        $orderId = $orderRow->int('id');

        $provider = $this->providers->get($providerKey);
        $settings = $this->settings->of($providerRow);
        $settings->set('__test_mode', (string) $row->int('test_mode'));

        $paymentId = $this->ledger->create($orderRow, $row, 'initiated');
        $this->ledger->stampOrderProvider($orderId, $providerKey);

        $ctx = $this->contexts->build($order, $providerRow, $settings, $paymentId, $urls);

        $this->redaction->set($credential);

        $types = ($provider instanceof Commerce2DelegatedPaymentProvider) ? $provider->getDelegatedCredentialTypes($settings) : null;
        $allowance = \is_array($credential->allowance) ? $credential->allowance : [];
        $allowedAmount = $allowance['max_amount'] ?? null;
        $allowedCurrency = $allowance['currency'] ?? null;

        if (!$provider instanceof Commerce2DelegatedPaymentProvider || !\is_array($types) || !\in_array($credential->type, $types, true)) {
            $outcome = Commerce2PaymentOutcome::declined('The payment method cannot charge this kind of credential.', 'unsupported_credential');
        } elseif ($credential->isExpired()) {
            $outcome = Commerce2PaymentOutcome::declined('The payment credential has expired.', 'expired_token');
        } elseif ($allowedAmount !== null && (\is_scalar($allowedAmount) ? (int) $allowedAmount : 0) < $this->minorUnits->of((float) $ctx->amount, (string) $ctx->currency)) {
            $outcome = Commerce2PaymentOutcome::declined('The payment credential allows less than the order total.', 'amount_exceeds_allowance');
        } elseif (!empty($allowedCurrency) && \strcasecmp(\is_scalar($allowedCurrency) ? (string) $allowedCurrency : '', (string) $ctx->currency) !== 0) {
            $outcome = Commerce2PaymentOutcome::declined('The payment credential is for another currency.', 'currency_mismatch');
        } else {
            try {
                $outcome = $provider->chargeDelegatedCredential($ctx, $credential);
            } catch (Throwable $e) {
                $said = $credential->scrub($e->getMessage());
                KLog::log('Delegated payment on order ' . $orderId . ' via "' . $providerKey . '" errored: ' . (\is_scalar($said) ? (string) $said : ''), 'error');
                $outcome = null;
            }

            // An answer that is no outcome counts as no answer
            if (!$outcome instanceof Commerce2PaymentOutcome) {
                $outcome = Commerce2PaymentOutcome::declined('The payment service provider could not be reached.', 'processing_error');
            }
        }

        $this->redaction->set(null);

        // What the ledger keeps: the provider's answer with the credential scrubbed out, and what the credential
        // was in words
        $outcome->raw = ['delegated' => $credential->describe(), 'provider' => $credential->scrub($outcome->raw)];

        if ($outcome->message !== null) {
            $outcome->message = $credential->scrub($outcome->message);
        }

        if ($outcome->status === 'paid') {
            $applied = $this->outcomes->apply($orderId, $outcome, $providerKey, $paymentId);
            $status = ($applied && $this->ledger->getStatus($paymentId) === 'paid') ? 'paid' : 'failed';

            if ($status === 'failed' && !$outcome->declineCode) {
                $outcome->declineCode = 'amount_mismatch';
                $outcome->message = 'The payment service provider reported another amount than the order total.';
            }
        } elseif ($outcome->status === 'requires_action') {
            $this->ledger->update($paymentId, $outcome, 'pending');
            $status = 'requires_action';
        } else {
            if ($outcome->status !== 'failed') {
                $outcome->declineCode = $outcome->declineCode ?: 'processing_error';
            }

            $this->ledger->update($paymentId, $outcome, 'failed');
            $status = 'failed';
        }

        KLog::log(
            'Delegated payment ' . $paymentId . ' on order ' . $orderId . ' via "' . $providerKey . '" (' . $credential->type . '): ' . $status
            . ($outcome->declineCode ? ' (' . $outcome->declineCode . ')' : ''),
            'payment'
        );

        return ['paymentId' => $paymentId, 'status' => $status, 'outcome' => $outcome];
    }

    /**
     * Refunds a settled delegated payment at its provider; the ledger row becomes refunded.
     */
    #[LegacyName('Commerce2PaymentService::refundDelegated')]
    public function refund(int $paymentId): Commerce2PaymentOutcome
    {
        return $this->reverse($paymentId, 'paid', 'refunded');
    }

    /**
     * Cancels a delegated payment that waits for 3-D Secure; the ledger row becomes cancelled.
     */
    #[LegacyName('Commerce2PaymentService::cancelDelegated')]
    public function cancel(int $paymentId): Commerce2PaymentOutcome
    {
        return $this->reverse($paymentId, 'pending', 'cancelled');
    }

    /**
     * @param string $from The ledger status the payment must have
     * @param string $to   refunded | cancelled
     */
    protected function reverse(int $paymentId, string $from, string $to): Commerce2PaymentOutcome
    {
        // The row goes to the provider as it is read
        $payment = $this->records->getPayment($paymentId);

        if ($payment === null) {
            return Commerce2PaymentOutcome::failed('There is no payment ' . $paymentId . '.');
        }

        $row = new Row(\get_object_vars($payment));
        $status = $row->string('status');
        $transactionId = $row->raw('transaction_id');
        $providerKey = $row->string('provider_key');

        if ($status === $to) {
            return ($to === 'refunded') ? Commerce2PaymentOutcome::refunded($transactionId) : Commerce2PaymentOutcome::cancelled('already cancelled');
        }

        if ($status !== $from || $row->string('transaction_id') === '') {
            return Commerce2PaymentOutcome::failed('Payment ' . $paymentId . ' is ' . $status . ' - only a ' . $from . ' payment can be ' . $to . '.');
        }

        $provider = $this->providers->get($providerKey);

        if (!$provider instanceof Commerce2DelegatedPaymentProvider) {
            return Commerce2PaymentOutcome::failed('The payment method "' . $providerKey . '" cannot ' . (($to === 'refunded') ? 'refund' : 'cancel') . ' this payment.');
        }

        $providerRow = $this->records->getProviderRowOfKey($providerKey);
        $settings = $this->settings->of($providerRow ?? new stdClass());
        // Without a row of the provider: test mode
        $settings->set('__test_mode', ($providerRow !== null) ? (string) (new Row(\get_object_vars($providerRow)))->int('test_mode') : '1');

        try {
            $outcome = ($to === 'refunded') ? $provider->refundDelegatedPayment($payment, $settings) : $provider->cancelDelegatedPayment($payment, $settings);
        } catch (Throwable $e) {
            $outcome = Commerce2PaymentOutcome::failed($e->getMessage());
        }

        // An answer that is no outcome counts as a failure
        if (!$outcome instanceof Commerce2PaymentOutcome) {
            $outcome = Commerce2PaymentOutcome::failed('The payment method "' . $providerKey . '" gave no answer.');
        }

        if ($outcome->status === $to) {
            $previous = \json_decode($row->string('raw_response'), true);
            $outcome->raw = \array_merge(\is_array($previous) ? $previous : [], [$to => $outcome->raw]);
            $outcome->transactionId = $transactionId;
            $this->ledger->update($paymentId, $outcome, $to);
            KLog::log('Delegated payment ' . $paymentId . ' on order ' . $row->int('order_id') . ' ' . $to . ' via "' . $providerKey . '".', 'payment');
        }

        return $outcome;
    }
}
