<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use ConfigboxCommerce2OrderMail;
use ConfigboxCommerceInvoice;
use ConfigboxPunchoutDocuments;

/**
 * What follows once an order is paid, beyond the order and its ledger: the documents that go back to a purchasing
 * system, the payment mails and the invoice.
 *
 * It asks the classes from before the namespaces (ConfigboxPunchoutDocuments, ConfigboxCommerce2OrderMail,
 * ConfigboxCommerceInvoice). A store replaces this class with
 * `CbxCustom\Sales\Commerce\Payments\PaidOrderFollowUps`.
 */
class PaidOrderFollowUps
{
    /**
     * An order from a purchasing system: the confirmation and the invoice go back to it. Never throws.
     *
     * @param string $fromStatus The order's status before it was paid
     * @param string $toStatus   Its status now
     */
    public function tellPurchasingSystem(int $orderId, string $fromStatus, string $toStatus): void
    {
        ConfigboxPunchoutDocuments::onOrderChanged($orderId, $fromStatus, $toStatus, false, true);
    }

    /**
     * The payment mails, and the store's observers (onConfigboxCommerceOrderPaid) - no mail of its own for an
     * order that came with its payment.
     */
    public function notePaymentReceived(int $orderId, string $providerKey): void
    {
        ConfigboxCommerce2OrderMail::paymentReceived($orderId, $providerKey);
    }

    /**
     * The invoice, when the store issues invoices on payment. Never fails the payment.
     */
    public function issueInvoice(int $orderId): void
    {
        ConfigboxCommerceInvoice::onOrderPaid($orderId);
    }
}
