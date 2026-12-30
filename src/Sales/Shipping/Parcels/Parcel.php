<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * One parcel as a carrier is asked about it: kilograms and centimetres, packaging included.
 */
class Parcel
{
    public function __construct(
        public readonly float $weight,
        public readonly Size $size,
        public readonly int $pieces = 1,
        public readonly float $value = 0.0,
        public readonly int $lineId = 0
    ) {
    }

    /**
     * What the parcel is charged as where volume counts.
     *
     * @param float $divisor Cubic centimetres per kilogram, the carrier's (5000 for most)
     */
    public function chargeableWeight(float $divisor): float
    {
        return \max($this->weight, $divisor > 0 ? $this->size->volume() / $divisor : 0.0);
    }
}
