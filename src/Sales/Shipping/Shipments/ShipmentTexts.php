<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use ConfigboxCommerce2OrderMail;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingStatus;

/**
 * Where parcels are, in words: for the order in the back office, the customer's order page, the lists of orders in the
 * customer area and the sales portal, and the mail "order shipped". One place, so that they never disagree.
 */
class ShipmentTexts
{
    public const TONE_MOVING = 'moving';
    public const TONE_DONE = 'done';
    public const TONE_PROBLEM = 'problem';
    /** Nothing known */
    public const TONE_QUIET = 'quiet';

    /** For several parcels: the first of these that one of them has says it for the order */
    protected const MOST_TELLING = [
        TrackingStatus::Problem, TrackingStatus::Returned, TrackingStatus::OutForDelivery, TrackingStatus::ReadyForPickup,
        TrackingStatus::InTransit, TrackingStatus::Announced, TrackingStatus::Unknown, TrackingStatus::Delivered,
    ];

    public function getStatus(TrackingStatus $status): string
    {
        return match ($status) {
            TrackingStatus::Announced => KText::_('CBX_SHIPMENT_ANNOUNCED', 'Announced'),
            TrackingStatus::InTransit => KText::_('CBX_SHIPMENT_IN_TRANSIT', 'On its way'),
            TrackingStatus::OutForDelivery => KText::_('CBX_SHIPMENT_OUT_FOR_DELIVERY', 'Out for delivery'),
            TrackingStatus::ReadyForPickup => KText::_('CBX_SHIPMENT_READY_FOR_PICKUP', 'Ready for pick-up'),
            TrackingStatus::Delivered => KText::_('CBX_SHIPMENT_DELIVERED', 'Delivered'),
            TrackingStatus::Problem => KText::_('CBX_SHIPMENT_PROBLEM', 'Needs attention'),
            TrackingStatus::Returned => KText::_('CBX_SHIPMENT_RETURNED', 'Returned'),
            TrackingStatus::Unknown => KText::_('CBX_SHIPMENT_UNKNOWN', 'No status yet'),
        };
    }

    /** @return string One of the TONE_ constants, for the look */
    public function getTone(TrackingStatus $status): string
    {
        return match ($status) {
            TrackingStatus::Delivered => self::TONE_DONE,
            TrackingStatus::Problem, TrackingStatus::Returned => self::TONE_PROBLEM,
            TrackingStatus::Unknown => self::TONE_QUIET,
            default => self::TONE_MOVING,
        };
    }

    /** @return string "Expected on 29 December", "Arrived on ..."; '' when no day is known */
    public function getDay(Shipment $shipment): string
    {
        if ($shipment->status === TrackingStatus::Delivered) {
            $at = $this->getDeliveredAt($shipment);

            return ($at !== '') ? \sprintf(KText::_('CBX_SHIPMENT_ARRIVED_ON', 'Arrived on %s'), $this->formatDay($at)) : '';
        }
        if ($shipment->expectedOn === '' || $this->getTone($shipment->status) === self::TONE_PROBLEM) {
            return '';
        }

        return \sprintf(KText::_('CBX_SHIPMENT_EXPECTED_ON', 'Expected on %s'), $this->formatDay($shipment->expectedOn));
    }

    /**
     * The way of a parcel in four steps.
     *
     * @return list<array{text: string, reached: bool, current: bool}> None while nothing is known or something went wrong
     */
    public function getSteps(Shipment $shipment): array
    {
        $reached = match ($shipment->status) {
            TrackingStatus::Announced => 0,
            TrackingStatus::InTransit => 1,
            TrackingStatus::OutForDelivery, TrackingStatus::ReadyForPickup => 2,
            TrackingStatus::Delivered => 3,
            default => null,
        };
        if ($reached === null) {
            return [];
        }
        $third = ($shipment->status === TrackingStatus::ReadyForPickup) ? TrackingStatus::ReadyForPickup : TrackingStatus::OutForDelivery;
        $steps = [];
        foreach ([TrackingStatus::Announced, TrackingStatus::InTransit, $third, TrackingStatus::Delivered] as $index => $status) {
            $steps[] = ['text' => $this->getStatus($status), 'reached' => $index <= $reached, 'current' => $index === $reached];
        }

        return $steps;
    }

    /** @return string The page of the carrier for the number, '' when it is not known */
    public function getUrl(Shipment $shipment): string
    {
        return ConfigboxCommerce2OrderMail::getTrackingUrl($shipment->carrier, $shipment->trackingNumber);
    }

    /**
     * What several shipments say together: "On its way" while one of two still travels.
     *
     * @param non-empty-list<Shipment> $shipments
     */
    public function getOverallStatus(array $shipments): TrackingStatus
    {
        $found = \array_map(static fn (Shipment $shipment): TrackingStatus => $shipment->status, $shipments);
        foreach (self::MOST_TELLING as $status) {
            if (\in_array($status, $found, true)) {
                return $status;
            }
        }

        return TrackingStatus::Unknown;
    }

    /**
     * The line under the status in a list: how many have arrived, when the rest is expected, or what went wrong.
     *
     * @param non-empty-list<Shipment> $shipments
     */
    public function getSummary(array $shipments): string
    {
        $parts = [$this->getArrivedText($shipments)];
        $last = null;
        foreach ($shipments as $shipment) {
            if ($this->getTone($shipment->status) === self::TONE_PROBLEM) {
                return $this->getProblem($shipment);
            }
            $waits = \count($shipments) === 1 || $shipment->status !== TrackingStatus::Delivered;
            if ($waits && ($last === null || $shipment->expectedOn > $last->expectedOn)) {
                $last = $shipment;
            }
        }
        $parts[] = ($last !== null) ? $this->getDay($last) : '';

        return \implode(' · ', \array_filter($parts));
    }

    /** @return string What the carrier last said about a parcel with a problem, in the carrier's words */
    public function getProblem(Shipment $shipment): string
    {
        return ($this->getTone($shipment->status) === self::TONE_PROBLEM && $shipment->events !== []) ? $shipment->events[0]->text : '';
    }

    /** @return string The class of the storefront's badge (cb-badge) for a status */
    public function getBadgeClass(TrackingStatus $status): string
    {
        return match ($this->getTone($status)) {
            self::TONE_DONE => 'cb-badge-strong',
            self::TONE_PROBLEM => 'cb-badge-problem',
            self::TONE_QUIET => 'cb-badge-quiet',
            default => '',
        };
    }

    /**
     * @param list<Shipment> $shipments
     *
     * @return string '' for one or none
     */
    public function getArrivedText(array $shipments): string
    {
        if (\count($shipments) < 2) {
            return '';
        }
        $arrived = \count(\array_filter($shipments, static fn (Shipment $shipment): bool => $shipment->status === TrackingStatus::Delivered));

        return \sprintf(KText::_('CBX_SHIPMENTS_ARRIVED', 'Arrived: %1$s of %2$s parcels'), (string) $arrived, (string) \count($shipments));
    }

    /** @return string When the carriers last answered, in the reader's time zone; '' for never */
    public function getLastAsked(Shipment ...$shipments): string
    {
        $last = '';
        foreach ($shipments as $shipment) {
            $last = \max($last, $shipment->checkedAt);
        }

        return ($last !== '') ? (string) KenedoTimeHelper::getFormatted($last) : '';
    }

    /** @return string An event's time as the carrier gave it: the time at that place, not the reader's */
    public function formatTime(string $at): string
    {
        return ($at !== '') ? (string) KenedoTimeHelper::getFormattedOnly($at) : '';
    }

    protected function formatDay(string $day): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly($day, 'date');
    }

    protected function getDeliveredAt(Shipment $shipment): string
    {
        foreach ($shipment->events as $event) {
            if ($event->status === TrackingStatus::Delivered && $event->at !== '') {
                return $event->at;
            }
        }

        return ($shipment->events !== []) ? $shipment->events[0]->at : '';
    }
}
