<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * Which of the waiting orders somebody wants to see.
 */
class DispatchCriteria
{
    /**
     * @param string $search  Order number, customer, SKU or configuration code
     * @param string $carrier The carrier's name as the order has it, '' for all
     * @param string $country ISO code, '' for all
     * @param bool   $old     Also orders placed longer than DispatchOrders::RECENT_DAYS ago
     */
    public function __construct(
        public readonly string $search = '',
        public readonly string $carrier = '',
        public readonly string $country = '',
        public readonly bool $old = false,
        public readonly int $page = 1
    ) {
    }
}
