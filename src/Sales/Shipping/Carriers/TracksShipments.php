<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Sales\Shipping\Carriers\Tracking\TrackingResult;

/**
 * A carrier module that can say where parcels are.
 */
interface TracksShipments
{
    /**
     * @param list<string> $numbers Tracking numbers
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, array<string, TrackingResult>> By tracking number; a
     *                                                                                         number the carrier does not
     *                                                                                         know (yet) is left out
     * @throws CarrierProblem
     */
    public function track(array $numbers, CarrierAccount $account): \Generator;
}
