<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * One kind of goods in a parcel that crosses a customs border.
 */
class CustomsItem
{
    /**
     * @param float  $value  Of one piece
     * @param float  $weight Of one piece, kilograms
     * @param string $origin The country it was made in, ISO code
     */
    public function __construct(
        public readonly string $description,
        public readonly string $sku,
        public readonly int $pieces,
        public readonly float $value,
        public readonly float $weight,
        public readonly string $tariffNumber,
        public readonly string $origin
    ) {
    }
}
