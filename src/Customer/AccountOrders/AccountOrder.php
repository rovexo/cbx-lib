<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountOrders;

/**
 * One order of the host, as the customer area's Orders tab lists it.
 *
 * The first fields are the host's (Framework\Platform\HostAccountOrders). The last three are CBX's, filled in by
 * AccountOrders::list() where CBX has a copy of the order or the quote it came from (withCbxLinks()): a host leaves
 * them out.
 */
class AccountOrder
{
    /**
     * @param string      $hostOrderRef   The order's number as the host shows it
     * @param string      $createdAt      When it was placed, UTC, Y-m-d H:i:s
     * @param string      $status         The host's status code
     * @param string      $statusLabel    The status in the visitor's language
     * @param float       $grandTotal     What the order costs with everything, in $currency
     * @param string      $grandTotalText The same, formatted by the host
     * @param string      $currency       ISO 4217
     * @param int         $hostUserId     The account that placed it
     * @param string      $placedByName   That account's name
     * @param string      $viewUrl        The host's own page of the order, for a frame; '' where it has none
     * @param string      $purchaseOrderNumber The buyer's own number for it; ''
     * @param int         $itemCount      How many lines it has
     * @param int|null    $cbxOrderId     CBX's copy of the order (cbx_order.host_order_ref)
     * @param int|null    $quoteId        The quote it came from
     * @param string      $quoteNumber    That quote's number
     */
    public function __construct(
        public readonly string $hostOrderRef,
        public readonly string $createdAt,
        public readonly string $status,
        public readonly string $statusLabel,
        public readonly float $grandTotal,
        public readonly string $grandTotalText,
        public readonly string $currency,
        public readonly int $hostUserId,
        public readonly string $placedByName = '',
        public readonly string $viewUrl = '',
        public readonly string $purchaseOrderNumber = '',
        public readonly int $itemCount = 0,
        public readonly ?int $cbxOrderId = null,
        public readonly ?int $quoteId = null,
        public readonly string $quoteNumber = ''
    ) {
    }

    /**
     * The same order with CBX's copy and quote.
     */
    public function withCbxLinks(?int $cbxOrderId, ?int $quoteId, string $quoteNumber): self
    {
        return new self(
            $this->hostOrderRef,
            $this->createdAt,
            $this->status,
            $this->statusLabel,
            $this->grandTotal,
            $this->grandTotalText,
            $this->currency,
            $this->hostUserId,
            $this->placedByName,
            $this->viewUrl,
            $this->purchaseOrderNumber,
            $this->itemCount,
            $cbxOrderId,
            $quoteId,
            $quoteNumber
        );
    }
}
