<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * A page of the waiting orders, with what the filters above it can offer.
 */
class DispatchPage
{
    /**
     * @param list<DispatchOrder>   $orders
     * @param int                   $total     Orders that fit the criteria, on all pages
     * @param int                   $older     Orders left out because they are old
     * @param list<string>          $carriers  Of all waiting orders
     * @param array<string, string> $countries Code => name, of all waiting orders
     */
    public function __construct(
        public readonly array $orders,
        public readonly int $total,
        public readonly int $older,
        public readonly array $carriers,
        public readonly array $countries,
        public readonly int $pages
    ) {
    }
}
