<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * What the staff entered for customs about an order.
 */
class CustomsDetails
{
    public const CONTENTS = ['merchandise', 'sample', 'gift', 'returned_goods', 'documents', 'other'];

    public const NON_DELIVERY = ['return', 'abandon'];

    /**
     * @param array<int, array{tariff: string, origin: string}> $items By order line id; origin as an ISO code
     */
    public function __construct(
        public readonly string $contents = 'merchandise',
        public readonly string $nonDelivery = 'return',
        public readonly array $items = []
    ) {
    }

    /**
     * @param iterable<int> $lineIds
     */
    public function isCompleteFor(iterable $lineIds): bool
    {
        foreach ($lineIds as $lineId) {
            // Products may have it with dots, as the tariff prints it
            $digits = \strlen((string) \preg_replace('/\D/', '', $this->items[$lineId]['tariff'] ?? ''));
            if ($digits < 6 || $digits > 10 || ($this->items[$lineId]['origin'] ?? '') === '') {
                return false;
            }
        }

        return true;
    }
}
