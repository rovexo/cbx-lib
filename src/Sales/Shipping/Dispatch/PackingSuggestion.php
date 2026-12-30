<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use KenedoObserver;
use Rovexo\CbxCore\Sales\Delivery\DeliveryParcels;
use Rovexo\CbxCore\Sales\Shipping\Parcels\Size;

/**
 * How an order could be packed: as the products' sizes say, which is also how the carriers' prices in the checkout were
 * asked. Things without a size go into one parcel together.
 *
 * Event: `onCbxPackingSuggested` (list<Package> &$packages, DispatchOrder $order).
 */
class PackingSuggestion
{
    /** With more parcels than this a line becomes one parcel: nobody packs two hundred of them on one screen */
    protected const MOST = 30;

    public function __construct(protected DeliveryParcels $parcels)
    {
    }

    /**
     * @return list<Package> For everything that is in no parcel yet; none is kept
     */
    public function suggest(DispatchOrder $order): array
    {
        $loose = $order->getLoosePieces();
        $rows = [];
        foreach ($loose as $lineId => $pieces) {
            $rows[] = ['quantity' => $pieces] + $order->lines[$lineId]->row;
        }

        $packages = [];
        $together = [];
        $weight = 0.0;
        $parcels = $this->parcels->getOfLines($rows);
        $known = \array_filter($parcels, static fn ($parcel): bool => $parcel->size->isComplete());
        if (\count($known) > self::MOST) {
            $parcels = [];
        }
        foreach ($parcels as $parcel) {
            if ($parcel->size->isComplete()) {
                $packages[] = new Package(0, $order->getId(), [$parcel->lineId => $parcel->pieces], size: $parcel->size, weight: $parcel->weight);
                $loose[$parcel->lineId] -= $parcel->pieces;
            } else {
                $together[$parcel->lineId] = ($together[$parcel->lineId] ?? 0) + $parcel->pieces;
                $loose[$parcel->lineId] -= $parcel->pieces;
                $weight += $parcel->weight;
            }
        }
        // What no parcel could be worked out for (an unknown unit, too many parcels) belongs somewhere too
        foreach ($loose as $lineId => $pieces) {
            if ($pieces > 0) {
                $together[$lineId] = ($together[$lineId] ?? 0) + $pieces;
            }
        }
        if ($together !== []) {
            $packages[] = new Package(0, $order->getId(), $together, size: new Size(), weight: $weight);
        }

        KenedoObserver::triggerEvent('onCbxPackingSuggested', [&$packages, $order]);

        return $packages;
    }

    /**
     * The parcels somebody works on: those begun, and suggestions while none is.
     *
     * @return list<Package>
     */
    public function getOpenPackages(DispatchOrder $order): array
    {
        $drafts = $order->getPackages(Package::DRAFT);

        return ($drafts !== []) ? $drafts : $this->suggest($order);
    }
}
