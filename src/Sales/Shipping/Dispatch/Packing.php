<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;

/**
 * What the packing screen does with an order's parcels.
 *
 * Events: `onCbxPackageBeforePacked` (Package &$package, DispatchOrder $order) - change it, or throw a
 * ValidationException to refuse; `onCbxPackagePacked` (Package $package, DispatchOrder $order).
 */
class Packing
{
    public function __construct(protected Packages $packages, protected DispatchOrders $orders)
    {
    }

    /**
     * Keeps the parcels as the screen has them. Pieces are never more than the order has: what is too much is taken
     * out of the later parcels.
     *
     * @param list<Package> $wanted Parcels being packed; ids of other orders or of packed parcels count as new ones
     */
    public function keep(DispatchOrder $order, array $wanted): DispatchOrder
    {
        $drafts = [];
        foreach ($order->getPackages(Package::DRAFT) as $draft) {
            $drafts[$draft->id] = $draft;
        }
        $left = $order->getPiecesToPack();
        $kept = [];

        foreach ($wanted as $package) {
            $items = [];
            foreach ($package->items as $lineId => $pieces) {
                $items[$lineId] = \max(0, \min($pieces, $left[$lineId] ?? 0));
                $left[$lineId] = ($left[$lineId] ?? 0) - $items[$lineId];
            }
            $id = isset($drafts[$package->id]) ? $package->id : 0;
            // A label is being bought for it right now: nothing changes under it
            if ($id > 0 && $drafts[$id]->labelState !== '') {
                $kept[] = $id;
                continue;
            }
            $package = $package->withItems($items)->with(['id' => $id, 'orderId' => $order->getId(), 'state' => Package::DRAFT, 'packedAt' => '']);
            $kept[] = $this->packages->save($package);
        }
        foreach (\array_diff(\array_keys($drafts), $kept) as $id) {
            $this->packages->deleteDraft($id);
        }

        return $order->withPackages($this->packages->getOfOrder($order->getId()));
    }

    /**
     * Everything in no parcel goes into one more.
     */
    public function packTheRest(DispatchOrder $order): DispatchOrder
    {
        $rest = $order->getLoosePieces();
        if ($rest !== []) {
            $this->packages->save(new Package(0, $order->getId(), $rest));
        }

        return $order->withPackages($this->packages->getOfOrder($order->getId()));
    }

    public function addEmpty(DispatchOrder $order): DispatchOrder
    {
        $this->packages->save(new Package(0, $order->getId(), []));

        return $order->withPackages($this->packages->getOfOrder($order->getId()));
    }

    /**
     * The parcels being packed are packed; empty ones go away. Pieces in none stay to be sent later.
     *
     * @return list<int> The packed parcels
     * @throws ValidationException
     */
    public function markPacked(DispatchOrder $order): array
    {
        $packed = [];
        foreach ($order->getPackages(Package::DRAFT) as $package) {
            if ($package->labelState !== '') {
                continue;
            }
            if ($package->items === []) {
                $this->packages->deleteDraft($package->id);
                continue;
            }
            KenedoObserver::triggerEvent('onCbxPackageBeforePacked', [&$package, $order]);
            $package = $package->with(['state' => Package::PACKED, 'packedAt' => \gmdate('Y-m-d H:i:s')]);
            $this->packages->save($package);
            KenedoObserver::triggerEvent('onCbxPackagePacked', [$package, $order]);
            $packed[] = $package->id;
        }
        if ($packed === []) {
            throw new ValidationException(KText::_('CBX_DISPATCH_NOTHING_PACKED', 'There is nothing in the parcels yet.'));
        }

        return $packed;
    }

    /**
     * Packs an order as it is suggested, for stores that do not note what is in which parcel.
     *
     * @return list<int> Its packed parcels, those from before included
     */
    public function packAll(DispatchOrder $order): array
    {
        if ($order->getPackages(Package::DRAFT) === [] && $order->getLoosePieces() !== []) {
            $order = $this->keep($order, [new Package(0, $order->getId(), $order->getLoosePieces())]);
        } else {
            $order = $this->packTheRest($order);
        }
        if ($order->getPackages(Package::DRAFT) !== []) {
            $this->markPacked($order);
        }

        return \array_map(
            static fn (Package $package): int => $package->id,
            $order->withPackages($this->packages->getOfOrder($order->getId()))->getPackages(Package::PACKED)
        );
    }

    public function unpack(Package $package): void
    {
        $this->packages->unpack($package->id);
    }

    /**
     * Notes the tracking number of a packed parcel whose label was made elsewhere.
     */
    public function setTracking(Package $package, string $carrier, string $number): void
    {
        if ($package->state === Package::PACKED && !$package->hasLabel()) {
            $this->packages->save($package->with(['carrier' => $carrier, 'trackingNumber' => $number]));
        }
    }

    /** A package with other measures, from what somebody typed */
    public function measure(Package $package, Size $size, float $weight): Package
    {
        return $package->with(['size' => $size->map(static fn (float $side): float => \max(0.0, $side)), 'weight' => \max(0.0, $weight)]);
    }
}
