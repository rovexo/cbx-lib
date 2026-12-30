<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Where an order's payment stands, as the database has it now: paid, an attempt still open, taken back at the
 * provider - and whether the payment page may leave for the order its cart or quote became in another window.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentStates`.
 */
class PaymentStates
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Whether an order's latest payment was taken back at the provider (PaymentCancellations::withdraw()): no money
     * can come in for it any more.
     */
    #[LegacyName('Commerce2PaymentService::isWithdrawn')]
    public function isWithdrawn(int $orderId): bool
    {
        $payment = $this->database->getRow(
            'SELECT `status`, `raw_response` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1',
            ['order' => $orderId]
        );

        if ($payment === null || $payment['status'] !== 'cancelled') {
            return false;
        }

        $raw = \json_decode((string) $payment['raw_response'], true);
        $cancelled = \is_array($raw) ? ($raw['cancelled'] ?? null) : null;

        return \is_array($cancelled) && !empty($cancelled['withdrawn']);
    }

    /**
     * @return bool Whether the order is paid as the database has it now, not as a request read it at its start
     */
    #[LegacyName('Commerce2PaymentService::isPaidNow')]
    public function isPaidNow(int $orderId): bool
    {
        return (int) $this->database->getValue('SELECT `paid` FROM `#__cbx_order` WHERE `id` = :id', ['id' => $orderId]) === 1;
    }

    /**
     * @return bool Whether the order's latest payment attempt is still open in the ledger (initiated or pending)
     */
    #[LegacyName('Commerce2PaymentService::hasOpenAttempt')]
    public function hasOpenAttempt(int $orderId): bool
    {
        $status = (string) $this->database->getValue(
            'SELECT `status` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1',
            ['order' => $orderId]
        );

        return \in_array($status, ['initiated', 'pending'], true);
    }

    /**
     * Whether the payment page of an order may leave for the order its cart or quote became in another window
     * (ConfigboxCommerce2Provisional::getReplacement()): not while its own payment is under way at the provider and
     * can still bring money. A provider that cannot end an open payment page (PostFinance) may take the second
     * window's money seconds after the first; that payment gets its own order, so the window waits for it instead
     * of showing the other order and never asking again.
     *
     * A payment that stays pending for good (the visitor left at the bank) does not hold the window for ever: the
     * page asks for about two minutes (POLL_TIMES in commerce2payment.js; longer where the provider sets
     * config.waitSeconds), then says it takes longer, and its back link is there throughout. The housekeeping
     * (ConfigboxModelCleanup::settleProvisionalOrders(), ConfigboxCommerce2Provisional::housekeeping()) asks the
     * provider on; once the attempt is failed or cancelled (PostFinance ends an unpaid transaction after about 30
     * minutes) the page leads to the other order.
     *
     * @param string $status What the provider says now (paid, pending, failed, cancelled); '' when it was not asked,
     *                       then the ledger decides: an open attempt may still bring money
     */
    #[LegacyName('Commerce2PaymentService::mayLeaveForReplacement')]
    public function mayLeaveForReplacement(int $orderId, string $status = ''): bool
    {
        if ($this->isWithdrawn($orderId)) {
            return true;
        }

        if ($status !== '') {
            return !\in_array($status, ['paid', 'pending'], true);
        }

        return $this->hasOpenAttempt($orderId) === false;
    }
}
