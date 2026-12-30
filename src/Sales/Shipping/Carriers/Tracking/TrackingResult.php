<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking;

/**
 * What a carrier says about one tracking number.
 */
class TrackingResult
{
    /**
     * @param list<TrackingEvent> $events     Newest first
     * @param string              $expectedOn The day it should arrive, Y-m-d, '' for unknown
     */
    public function __construct(
        public readonly string $number,
        public readonly TrackingStatus $status,
        public readonly array $events = [],
        public readonly string $expectedOn = ''
    ) {
    }
}
