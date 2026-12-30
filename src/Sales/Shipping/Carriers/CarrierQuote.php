<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * What one account answered: its rates, or the problem.
 */
class CarrierQuote
{
    /**
     * @param list<CarrierRate> $rates
     */
    public function __construct(
        public readonly CarrierAccount $account,
        public readonly array $rates,
        public readonly ?CarrierProblem $problem = null
    ) {
    }
}
