<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Shipping\Carriers\Address;

/**
 * An order as the people who send it see it: what has to go out, what is packed, what is gone.
 */
class DispatchOrder
{
    /**
     * @param Row                      $row      The order as it is stored
     * @param array<int, DispatchLine> $lines    By line id
     * @param list<Package>            $packages The oldest first
     * @param Address                  $shipTo
     * @param DeliveryOption|null      $delivery What the buyer chose, null for an order without
     */
    public function __construct(
        public readonly Row $row,
        public readonly array $lines,
        public readonly array $packages,
        public readonly Address $shipTo,
        public readonly string $countryName = '',
        public readonly ?DeliveryOption $delivery = null
    ) {
    }

    public function getId(): int
    {
        return $this->row->int('id');
    }

    public function getNumber(): string
    {
        $number = $this->row->string('order_number');

        return ($number !== '') ? $number : (string) $this->getId();
    }

    public function getStatus(): string
    {
        return $this->row->string('status');
    }

    /** @return bool Whether the customer fetches it */
    public function isPickup(): bool
    {
        return $this->delivery !== null && $this->delivery->isPickup;
    }

    /** @return string The company, else the person */
    public function getCustomer(): string
    {
        return ($this->shipTo->company !== '') ? $this->shipTo->company : $this->shipTo->name;
    }

    /**
     * @param string ...$states Package::DRAFT, PACKED, HANDED_OVER; none for all
     * @return list<Package>
     */
    public function getPackages(string ...$states): array
    {
        return ($states === [])
            ? $this->packages
            : \array_values(\array_filter($this->packages, static fn (Package $package): bool => \in_array($package->state, $states, true)));
    }

    /**
     * @return array<int, int> Line id => pieces in no parcel at all
     */
    public function getLoosePieces(): array
    {
        return $this->getPiecesOutside(Package::DRAFT, Package::PACKED, Package::HANDED_OVER);
    }

    /**
     * @return array<int, int> Line id => pieces somebody still has to pack
     */
    public function getPiecesToPack(): array
    {
        return $this->getPiecesOutside(Package::PACKED, Package::HANDED_OVER);
    }

    /**
     * @return array<int, int> Line id => pieces that have not left yet
     */
    public function getPiecesToSend(): array
    {
        return $this->getPiecesOutside(Package::HANDED_OVER);
    }

    /** @return bool Whether it may go out: not cancelled or shipped by hand, and paid or on account */
    public function isReady(): bool
    {
        return \in_array($this->getStatus(), DispatchOrders::STATUSES, true)
            && ($this->row->bool('paid') || $this->row->bool('ordered_on_account') || \in_array($this->row->string('payment_provider_key'), DispatchOrders::PAID_LATER, true));
    }

    public function countPieces(): int
    {
        return (int) \array_sum(\array_map(static fn (DispatchLine $line): int => $line->pieces, $this->lines));
    }

    public function countSent(): int
    {
        return $this->countPieces() - (int) \array_sum($this->getPiecesToSend());
    }

    /**
     * What a parcel's contents cost, for customs and insurance.
     */
    public function getValueOf(Package $package): float
    {
        $value = 0.0;
        foreach ($package->items as $lineId => $pieces) {
            $value += ($this->lines[$lineId]->value ?? 0.0) * $pieces;
        }

        return \round($value, 2);
    }

    /**
     * @param list<Package> $packages
     */
    public function withPackages(array $packages): self
    {
        return new self($this->row, $this->lines, $packages, $this->shipTo, $this->countryName, $this->delivery);
    }

    /**
     * @return array<int, int>
     */
    protected function getPiecesOutside(string ...$states): array
    {
        $left = [];
        foreach ($this->lines as $line) {
            $left[$line->id] = $line->pieces;
        }
        foreach ($this->getPackages(...$states) as $package) {
            foreach ($package->items as $lineId => $pieces) {
                if (isset($left[$lineId])) {
                    $left[$lineId] -= $pieces;
                }
            }
        }

        return \array_filter($left, static fn (int $pieces): bool => $pieces > 0);
    }
}
