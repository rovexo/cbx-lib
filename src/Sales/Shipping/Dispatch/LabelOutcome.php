<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * What came of buying an order's labels.
 */
class LabelOutcome
{
    /**
     * @param list<int> $bought  Ids of the parcels that have their label now
     * @param string    $problem Why the others have none, in the carrier's words; '' where all have one
     */
    public function __construct(public readonly DispatchOrder $order, public readonly array $bought, public readonly string $problem = '')
    {
    }
}
