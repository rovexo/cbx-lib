<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpAnswer;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;

/**
 * A carrier module that can send somebody to fetch the parcels.
 */
interface BooksPickups
{
    /**
     * Asks whether the carrier comes at that time and what it costs. Books nothing.
     *
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, PickupOffer>
     * @throws CarrierProblem With the carrier's words
     */
    public function offerPickup(PickupRequest $request, CarrierAccount $account): \Generator;

    /**
     * @param PickupOffer $offer What offerPickup() gave
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, string> The carrier's confirmation number
     * @throws CarrierProblem
     */
    public function bookPickup(PickupOffer $offer, PickupRequest $request, CarrierAccount $account): \Generator;
}
