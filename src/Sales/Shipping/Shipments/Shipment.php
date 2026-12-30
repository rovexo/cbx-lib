<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingEvent;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;

/**
 * A parcel or a group of parcels under one tracking number.
 */
class Shipment
{
    /**
     * @param int                 $accountId The carrier account asked for the status, 0 for none
     * @param string              $carrier   As the store names it
     * @param string              $expectedOn Y-m-d, '' for unknown
     * @param list<TrackingEvent> $events    Newest first
     * @param string              $checkedAt When the carrier last answered (UTC), '' for never
     * @param bool                $fromOrder Whether it stands for the order's own carrier and tracking number
     */
    public function __construct(
        public readonly int $id,
        public readonly int $orderId,
        public readonly int $accountId,
        public readonly string $carrier,
        public readonly string $trackingNumber,
        public readonly TrackingStatus $status = TrackingStatus::Unknown,
        public readonly string $expectedOn = '',
        public readonly array $events = [],
        public readonly string $createdAt = '',
        public readonly string $checkedAt = '',
        public readonly bool $fromOrder = false
    ) {
    }
}
