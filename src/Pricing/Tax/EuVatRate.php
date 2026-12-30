<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

/**
 * The VAT rate of a category in an EU member state, from the day it takes effect.
 */
class EuVatRate
{
    /**
     * @param string $countryCode ISO alpha-2 in upper case (GR for Greece)
     * @param string $category One of EuVatRates::CATEGORIES
     * @param float $rate Percent
     * @param string $validFrom Y-m-d, the first day the rate applies; a day in the future is a scheduled change
     */
    public function __construct(
        public readonly string $countryCode,
        public readonly string $category,
        public readonly float $rate,
        public readonly string $validFrom
    ) {
    }

    /**
     * @return array{country_code: string, category: string, rate: float, valid_from: string} What the code from
     *                before the namespaces works with
     */
    public function toRecord(): array
    {
        return [
            'country_code' => $this->countryCode,
            'category' => $this->category,
            'rate' => $this->rate,
            'valid_from' => $this->validFrom,
        ];
    }
}
