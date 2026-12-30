<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * The euro rate of a currency on a day.
 */
class ExchangeRate
{
    /**
     * @param float $rate Units of the currency per 1 EUR, as the European Central Bank publishes it
     * @param string $date Y-m-d, the day the rate is of
     * @param string $source 'ecb', 'manual' for one entered by hand, '' for the euro itself
     */
    public function __construct(
        public readonly float $rate,
        public readonly string $date,
        public readonly string $source
    ) {
    }

    /**
     * @return \stdClass {rate, date, source}: what the code from before the namespaces works with
     */
    public function toRecord(): \stdClass
    {
        return (object) ['rate' => $this->rate, 'date' => $this->date, 'source' => $this->source];
    }
}
