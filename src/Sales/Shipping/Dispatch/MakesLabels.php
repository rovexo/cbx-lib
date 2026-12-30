<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierProblem;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpAnswer;
use Rovexo\CbxCore\Sales\Shipping\Carriers\HttpCall;

/**
 * A carrier module that can make labels.
 */
interface MakesLabels
{
    /**
     * Buys the label of one parcel. A label costs money: the module must not buy one for more than
     * LabelRequest::$price, must not buy a second one where an answer got lost, and gives its calls time
     * (HttpCall::withTimeout()).
     *
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, Label>
     * @throws CarrierProblem With the carrier's words: the staff read them
     */
    public function buyLabel(LabelRequest $request, CarrierAccount $account): \Generator;

    /**
     * Cancels a label.
     *
     * @param string $reference Label::$reference
     * @return \Generator<int, list<HttpCall>, list<HttpAnswer>, bool> True when the carrier takes it back
     * @throws CarrierProblem Where it does not, with its reason
     */
    public function cancelLabel(string $reference, CarrierAccount $account): \Generator;
}
