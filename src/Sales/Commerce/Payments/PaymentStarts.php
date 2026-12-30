<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentOutcome;
use Commerce2PaymentResult;
use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The one place that starts a payment.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentStarts`.
 *
 * @see docs/internal/specs/com_configbox_commerce2_payment_plan.md
 */
class PaymentStarts
{
    public function __construct(
        protected PaymentProviders $providers,
        protected ProviderSettings $settings,
        protected PaymentLedger $ledger,
        protected PaymentContexts $contexts,
        protected PaymentOutcomes $outcomes
    ) {
    }

    /**
     * Begins a payment for a freshly frozen order: the ledger row (status 'initiated'), the provider's context
     * from the FROZEN order, and the provider's startPayment(). Records the chosen provider on the order and
     * returns what the provider answered (what the checkout does next). When the provider cannot start, the
     * answer is a failed result; the caller decides how to show it.
     *
     * @param object                  $providerRow The enabled row of `#__cbx_payment_provider` (id, provider_key,
     *                                             test_mode, settings)
     * @param object                  $order       The frozen row of `#__cbx_order`
     * @param array<string, string> $urls        returnUrl, webhookUrl, cancelUrl: absolute addresses the provider
     *                                             is handed
     */
    #[LegacyName('Commerce2PaymentService::startPayment')]
    public function start(object $providerRow, object $order, array $urls): Commerce2PaymentResult
    {
        $row = new Row(\get_object_vars($providerRow));
        $orderRow = new Row(\get_object_vars($order));
        $providerKey = $row->string('provider_key');
        $provider = $this->providers->get($providerKey);

        if ($provider === null) {
            return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
        }

        $settings = $this->settings->of($providerRow);

        // The ledger row - one per attempt, append-only. The amount and the currency are the FROZEN order's
        $paymentId = $this->ledger->create($orderRow, $row, 'initiated');
        $ctx = $this->contexts->build($order, $providerRow, $settings, $paymentId, $urls);

        try {
            $result = $provider->startPayment($ctx);
        } catch (Exception $e) {
            KLog::log('Commerce 2 payment start failed for provider "' . $providerKey . '": ' . $e->getMessage(), 'error');
            $this->ledger->setStatus($paymentId, 'failed');

            return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
        }

        // The chosen provider on the order, and what the result hands the customer's page (instructions, the
        // payload of card fields) on the ledger, so that the confirmation and the payment page read it back
        // without asking the provider again
        $this->ledger->stampOrderProvider($orderRow->int('id'), $providerKey);
        $this->ledger->storeResultPayload($paymentId, $result);

        $settlesNow = ($result->action === Commerce2PaymentResult::ACTION_COMPLETE && $result->status === 'paid');

        // The ledger moves on to the status the provider reported - EXCEPT 'paid', which must go through
        // PaymentOutcomes::apply() (set here first, apply() would stop at "the ledger row is paid already" and
        // never mark the ORDER paid)
        if (!empty($result->status) && !$settlesNow) {
            $this->ledger->setStatus($paymentId, (string) $result->status);
        }

        // An offline provider that settles at once (a method paid on the spot): the full money-truth transition
        // now - the ledger AND the order paid, amount-checked and idempotent
        if ($settlesNow) {
            $outcome = Commerce2PaymentOutcome::paid(null, $orderRow->float('total_gross'), $orderRow->string('currency'));
            $this->outcomes->apply($orderRow->int('id'), $outcome, $providerKey, $paymentId);
        }

        return $result;
    }
}
