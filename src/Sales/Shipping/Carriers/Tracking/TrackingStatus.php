<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking;

/**
 * Where a parcel is, in the words every carrier's answer is translated to.
 */
enum TrackingStatus: string
{
    /** The carrier knows of it and does not have it yet */
    case Announced = 'announced';

    case InTransit = 'in_transit';

    case OutForDelivery = 'out_for_delivery';

    /** Waits for the buyer at a shop or a locker */
    case ReadyForPickup = 'ready_for_pickup';

    case Delivered = 'delivered';

    /** Refused, damaged, lost: somebody has to look. A late parcel is none */
    case Problem = 'problem';

    case Returned = 'returned';

    case Unknown = 'unknown';

    /** @return bool Whether there is nothing more to ask the carrier */
    public function isFinal(): bool
    {
        return $this === self::Delivered || $this === self::Returned;
    }
}
