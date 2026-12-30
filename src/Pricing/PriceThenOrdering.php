<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

/**
 * Puts delivery and payment methods in the order customers see them in: the cheapest first, and those with the same
 * gross price by the ordering number the store gave them.
 */
class PriceThenOrdering
{
    /**
     * @template T of object
     * @param array<array-key, T> $methods Each with basePriceGross and ordering
     * @return list<T>
     */
    public function sort(array $methods): array
    {
        \usort($methods, fn (object $a, object $b): int => $this->getKey($a) <=> $this->getKey($b));

        return $methods;
    }

    /**
     * @return array{int, int} The price in thousandths, so that a rounding difference does not decide, and the ordering number
     */
    protected function getKey(object $method): array
    {
        $price = $method->basePriceGross ?? 0;
        $ordering = $method->ordering ?? 0;

        return [
            \is_numeric($price) ? (int) \round((float) $price * 1000) : 0,
            \is_numeric($ordering) ? (int) $ordering : 0,
        ];
    }
}
