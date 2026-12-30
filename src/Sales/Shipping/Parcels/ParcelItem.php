<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * A line of a cart, a quote or an order as the packing sees it: how many pieces, and what one of them weighs and
 * measures. Kilograms and centimetres.
 */
class ParcelItem
{
    /**
     * @param int   $quantity        Pieces
     * @param float $weight          One piece
     * @param Size  $size            One piece, packed as it ships without the allowance below
     * @param int   $piecesPerParcel How many pieces go into one parcel
     * @param float $padding         Packaging on every side of a parcel
     * @param float $packagingWeight What the packaging of one parcel weighs
     * @param float $value           Net value of one piece, for insurance and customs
     * @param int   $lineId          The cart position or document line
     */
    public function __construct(
        public readonly int $quantity,
        public readonly float $weight,
        public readonly Size $size,
        public readonly int $piecesPerParcel = 1,
        public readonly float $padding = 0.0,
        public readonly float $packagingWeight = 0.0,
        public readonly float $value = 0.0,
        public readonly int $lineId = 0
    ) {
    }
}
