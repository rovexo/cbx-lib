<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentContext;
use KStorage;
use Rovexo\CbxCore\Customer\Parties\Parties;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Everything a provider is handed about an order's payment (Commerce2PaymentContext): the FROZEN order's amount
 * and currency, never the client's; the provider row's settings; the addresses without the fields that are not
 * for documents; who pays.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentContexts`.
 */
class PaymentContexts
{
    public function __construct(
        protected PaymentRecords $records,
        protected ProviderSettings $settings,
        protected PaymentLedger $ledger,
        protected AddressSnapshots $addresses,
        protected RequestParty $requestParty,
        protected Parties $parties
    ) {
    }

    /**
     * The context of an attempt that begins.
     *
     * @param object                  $order       The frozen row of `#__cbx_order`
     * @param object                  $providerRow The row of `#__cbx_payment_provider`
     * @param KStorage                $settings    The row's settings (ProviderSettings)
     * @param int                     $paymentId   The attempt's ledger row
     * @param array<string, string> $urls        returnUrl, webhookUrl, cancelUrl: absolute addresses the provider
     *                                             is handed
     */
    public function build(object $order, object $providerRow, KStorage $settings, int $paymentId, array $urls): Commerce2PaymentContext
    {
        $ctx = $this->ofOrder($order, $urls);
        $ctx->paymentId = $paymentId;
        $ctx->settings = $settings;
        $ctx->testMode = (new Row(\get_object_vars($providerRow)))->bool('test_mode');

        return $ctx;
    }

    /**
     * The context of an order whose payment has begun, for confirming it, asking about it and taking it back. The
     * provider row is the one the payment was begun with (PaymentRecords::getProviderRowOfOrder()), the ledger row
     * the order's latest.
     *
     * @param object                  $order The frozen row of `#__cbx_order`
     * @param array<string, string> $urls  returnUrl, webhookUrl, cancelUrl
     * @return Commerce2PaymentContext|null Null when the order's provider has no published row
     */
    #[LegacyName('Commerce2PaymentService::contextForOrder')]
    public function forOrder(object $order, array $urls = []): ?Commerce2PaymentContext
    {
        $row = new Row(\get_object_vars($order));
        $providerRow = $this->records->getProviderRowOfOrder($row->int('id'), $row->string('payment_provider_key'));

        if ($providerRow === null) {
            return null;
        }

        $ctx = $this->ofOrder($order, $urls);
        $ctx->settings = $this->settings->of($providerRow);
        $ctx->testMode = (new Row(\get_object_vars($providerRow)))->bool('test_mode');
        // The latest attempt's ledger id, so that confirming finds the right row
        $ctx->paymentId = $this->ledger->getLatestId($row->int('id'));

        return $ctx;
    }

    /**
     * The address of the person who pays: whoever is signed in, else the order's customer (an assistant or a
     * provider's server starts the payment then). A customer who typed it in the checkout is not asked again.
     *
     * @param object $order The row of `#__cbx_order`
     * @return string '' when there is none, or none a provider would take
     */
    public function getPayerEmail(object $order): string
    {
        $partyId = (int) $this->requestParty->getId();
        $email = $partyId ? $this->parties->getContactEmail($partyId) : '';
        $customerPartyId = (new Row(\get_object_vars($order)))->int('customer_party_id');

        if ($email === '' && $customerPartyId !== 0) {
            $email = $this->parties->getContactEmail($customerPartyId);
        }

        return \filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * What every context has of the order itself.
     *
     * @param array<string, string> $urls
     */
    protected function ofOrder(object $order, array $urls): Commerce2PaymentContext
    {
        $row = new Row(\get_object_vars($order));

        $ctx = new Commerce2PaymentContext();
        $ctx->orderId = $row->int('id');
        $ctx->orderNumber = $row->string('order_number');
        $ctx->amount = $row->float('total_gross');
        $ctx->currency = $row->string('currency');
        // As they were handed over: an address is not looked at here
        $ctx->returnUrl = $urls['returnUrl'] ?? '';
        $ctx->webhookUrl = $urls['webhookUrl'] ?? '';
        $ctx->cancelUrl = $urls['cancelUrl'] ?? '';
        $ctx->billing = $this->addresses->getPublic($row->raw('billing_address_snapshot'));
        $ctx->shipping = $this->addresses->getPublic($row->raw('shipping_address_snapshot'));
        $ctx->payerEmail = $this->getPayerEmail($order);

        return $ctx;
    }
}
