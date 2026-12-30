<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

/**
 * Reads a number as the store keeps it.
 *
 * Prices, weights and tax rates are kept as they came: a price in the pricing cache is a float, a customer group's
 * price is what the form wrote into its JSON (90 for 90.00), no price is the whole number 0, and a calculation gives
 * what its formula or code left. The price services give such a number out as it is wherever nothing is worked out on
 * it (asked net as entered, in the base currency) - the code from before the namespaces always did, and callers that
 * compare with `===` or write the number into an answer of the API depend on it. So a price is `float|int` there, and
 * this says what counts as a number at all.
 */
class KeptNumber
{
    /**
     * @param mixed $kept The value as the cache, a stored group price or a calculation has it
     * @return float|int The number itself. What is none is what PHP's arithmetic always made of it wherever tax or
     *         a currency was worked out on it: a text that is a number that number, yes 1, no and nothing 0 - and 0
     *         for what is no number at all
     */
    public static function of(mixed $kept): float|int
    {
        if (\is_float($kept) || \is_int($kept)) {
            return $kept;
        }

        if (\is_string($kept)) {
            return \is_numeric($kept) ? $kept + 0 : 0;
        }

        return ($kept === true) ? 1 : 0;
    }
}
