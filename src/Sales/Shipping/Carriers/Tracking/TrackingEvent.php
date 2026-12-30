<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking;

/**
 * One thing that happened to a parcel, in the carrier's words.
 */
class TrackingEvent
{
    /**
     * @param string $at As the carrier gives it: Y-m-d H:i:s of the place, '' for unknown
     */
    public function __construct(
        public readonly string $at,
        public readonly string $text,
        public readonly string $place = '',
        public readonly TrackingStatus $status = TrackingStatus::Unknown
    ) {
    }
}
