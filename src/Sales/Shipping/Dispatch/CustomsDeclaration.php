<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * What a customs office wants to know about one parcel.
 */
class CustomsDeclaration
{
    /**
     * @param string            $contents      One of CustomsDetails::CONTENTS
     * @param string            $nonDelivery   One of CustomsDetails::NON_DELIVERY
     * @param list<CustomsItem> $items
     * @param string            $currency      Of the items' values
     * @param string            $signer        Who answers for the details: the store
     * @param string            $invoiceNumber The order's number where there is no invoice yet
     */
    public function __construct(
        public readonly string $contents,
        public readonly string $nonDelivery,
        public readonly array $items,
        public readonly string $currency,
        public readonly string $signer,
        public readonly string $invoiceNumber
    ) {
    }

    public function getValue(): float
    {
        return \round((float) \array_sum(\array_map(static fn (CustomsItem $item): float => $item->value * $item->pieces, $this->items)), 2);
    }
}
