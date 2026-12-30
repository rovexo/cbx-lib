<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * How a store sells a carrier's services: which of them, and at what price.
 */
class SellingTerms
{
    /**
     * @param list<string> $services      The services offered, by the carrier's code; none for all
     * @param float        $markupPercent Added to the carrier's price; less than 0 for a discount
     * @param float        $markupFixed   Added after that, in the store's base currency
     */
    public function __construct(
        public readonly array $services = [],
        public readonly float $markupPercent = 0.0,
        public readonly float $markupFixed = 0.0,
        public readonly int $taxClassId = 0,
        public readonly int $ordering = 0
    ) {
    }

    public function offers(string $service): bool
    {
        return $this->services === [] || \in_array($service, $this->services, true);
    }

    /**
     * @param float $net The carrier's price in the store's base currency
     */
    public function getPrice(float $net): float
    {
        return \max(0.0, \round($net * (1 + $this->markupPercent / 100) + $this->markupFixed, 2));
    }
}
