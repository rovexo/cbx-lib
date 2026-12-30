<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;

/**
 * Parcels a carrier shall fetch.
 */
class PickupRequest
{
    /**
     * @param list<string> $references Label::$reference of each parcel
     * @param string       $service    The service of the parcels: it says which carrier comes
     * @param float        $weight     Of all, kilograms
     * @param string       $day        Y-m-d
     * @param string       $from       H:i, in the store's time
     * @param string       $until      H:i
     * @param string       $note       For the driver
     */
    public function __construct(
        public readonly Address $address,
        public readonly array $references,
        public readonly string $service,
        public readonly float $weight,
        public readonly string $day,
        public readonly string $from,
        public readonly string $until,
        public readonly string $note = ''
    ) {
    }
}
