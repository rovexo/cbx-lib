<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * Turns lines into parcels. The quantity plays into it here: ten pieces at four per parcel are two full parcels and
 * one with two pieces.
 *
 * Pieces in one parcel are stacked on their shortest side, which keeps the parcel's longest side as short as it can
 * be. Lines are not packed together: a store that does so replaces this class (CbxCustom\Sales\Shipping\Parcels\).
 */
class ParcelPacker
{
    /**
     * @param list<ParcelItem> $items
     * @return list<Parcel>
     */
    public function pack(array $items): array
    {
        $parcels = [];

        foreach ($items as $item) {
            $perParcel = \max(1, $item->piecesPerParcel);
            for ($left = $item->quantity; $left > 0; $left -= $perParcel) {
                $parcels[] = $this->makeParcel($item, \min($left, $perParcel));
            }
        }

        return $parcels;
    }

    protected function makeParcel(ParcelItem $item, int $pieces): Parcel
    {
        $size = new Size();

        // A size with a side missing stays unknown: packaging around nothing would look like a size
        if ($item->size->isComplete()) {
            [$longest, $middle, $shortest] = $item->size->sorted();
            $sides = [$longest, $middle, $shortest * $pieces];
            \rsort($sides);
            $size = new Size($sides[0] + 2 * $item->padding, $sides[1] + 2 * $item->padding, $sides[2] + 2 * $item->padding);
        }

        return new Parcel($item->weight * $pieces + $item->packagingWeight, $size, $pieces, $item->value * $pieces, $item->lineId);
    }
}
