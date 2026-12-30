<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountOrders;

/**
 * What CBX shows of a host's order where the host's own page does not show it (a colleague's order): the parts of an
 * order that other extensions of the host rarely change. Every text is plain text, amounts come formatted by the host;
 * the templates escape them all.
 *
 * "Other charges" is what the grand total has beyond the amounts named here (fees and surcharges of other
 * extensions): so the lines always add up to the grand total.
 */
class AccountOrderDetail
{
    /**
     * @param list<array{name: string, sku: string, options: list<array{label: string, value: string}>, configurationCode: string, priceText: string, qty: float, totalText: string}> $lines
     * @param list<array{code: string, label: string, amountText: string}> $totals subtotal, shipping, discount, other, tax, grand_total, in that order
     * @param list<string> $billingAddress  The lines of the address
     * @param list<string> $shippingAddress The same; [] where nothing is shipped
     * @param list<array{number: string, createdAt: string, tracks: list<array{title: string, number: string}>}> $shipments
     * @param list<array{number: string, createdAt: string, totalText: string}> $invoices
     * @param list<array{createdAt: string, text: string}> $comments Those the host shows the customer
     */
    public function __construct(
        public readonly AccountOrder $order,
        public readonly array $lines,
        public readonly array $totals,
        public readonly array $billingAddress = [],
        public readonly array $shippingAddress = [],
        public readonly string $paymentMethod = '',
        public readonly string $shippingMethod = '',
        public readonly array $shipments = [],
        public readonly array $invoices = [],
        public readonly array $comments = []
    ) {
    }

    /**
     * The same detail with the order's CBX links (AccountOrder::withCbxLinks()).
     */
    public function withOrder(AccountOrder $order): self
    {
        return new self(
            $order,
            $this->lines,
            $this->totals,
            $this->billingAddress,
            $this->shippingAddress,
            $this->paymentMethod,
            $this->shippingMethod,
            $this->shipments,
            $this->invoices,
            $this->comments
        );
    }
}
