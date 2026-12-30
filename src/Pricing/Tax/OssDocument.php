<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

/**
 * A document of the One-Stop Shop placed or reversed in a period, with its tax per rate in its own currency: what
 * OssReturns makes a return from.
 */
class OssDocument
{
    /**
     * @param string $type order (Commerce) | classic
     * @param string $country The member state of consumption (ISO alpha-2)
     * @param string $currency ISO 4217
     * @param string $placed datetime
     * @param string|null $reversed datetime of the cancellation or refund of the whole order, null for none
     * @param list<array{rate: float, taxable: float, tax: float}> $taxes The order's taxable amount and tax per rate
     * @param list<array{at: string, rate: float, taxable: float, tax: float}> $partial Refunds of some lines: what
     *                                                                                  each took back, and when
     */
    public function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly string $number,
        public readonly string $country,
        public readonly string $currency,
        public readonly string $placed,
        public readonly ?string $reversed,
        public readonly array $taxes,
        public readonly array $partial
    ) {
    }
}
