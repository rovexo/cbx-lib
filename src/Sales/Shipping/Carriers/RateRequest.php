<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Sales\Shipping\Parcels\Parcel;

/**
 * What carriers are asked prices for: parcels from one address to another on a day.
 */
class RateRequest
{
    /**
     * @param list<Parcel> $parcels
     * @param string       $shipDate The day the parcels are handed over, Y-m-d
     */
    public function __construct(
        public readonly Address $from,
        public readonly Address $to,
        public readonly array $parcels,
        public readonly string $shipDate
    ) {
    }

    /** @return bool Whether every parcel has a weight and all three sides */
    public function isComplete(): bool
    {
        foreach ($this->parcels as $parcel) {
            if ($parcel->weight <= 0 || !$parcel->size->isComplete()) {
                return false;
            }
        }

        return $this->parcels !== [];
    }

    /**
     * Equal parcels together, for carriers that price one parcel per call: ten alike are one call.
     *
     * @return list<array{parcel: Parcel, count: int}>
     */
    public function getParcelGroups(): array
    {
        $groups = [];
        foreach ($this->parcels as $parcel) {
            $key = \implode('|', [\round($parcel->weight, 3), ...\array_map(static fn (float $side): float => \round($side, 1), $parcel->size->sorted())]);
            $groups[$key] ??= ['parcel' => $parcel, 'count' => 0];
            $groups[$key]['count']++;
        }

        return \array_values($groups);
    }
}
