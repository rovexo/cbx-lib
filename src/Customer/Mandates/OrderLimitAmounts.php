<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Mandates;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Reads an order limit as a form, a CLI option or a tool argument carried it.
 *
 * A limit is an amount above zero. Nothing, a text that is no number, zero and anything below mean "no limit":
 * a ceiling of nothing would be "may not order", which is what leaving the right to order out says. A comma is
 * read as the decimal mark ("12,5").
 */
class OrderLimitAmounts
{
    /**
     * @return float|null The limit, to the cent; null for none
     */
    #[LegacyName('ConfigboxCommerce2Mandate::normaliseLimit')]
    public function normalise(string|int|float|null $value): ?float
    {
        $amount = $this->getUnrounded($value);

        return ($amount === null) ? null : \round($amount, 2);
    }

    /**
     * The limit as it was written, before it is rounded to the cent - for whoever has to tell an amount below
     * a cent (which rounds to a limit of nothing) from no limit (Api\Tokens\NewTokens::mint()).
     *
     * @return float|null The amount above zero; null for none
     */
    public function getUnrounded(string|int|float|null $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $value = \str_replace(',', '.', \trim((string) $value));

        if ($value === '' || !\is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return (float) $value;
    }

    /**
     * @return bool Whether a field says something that is no limit: neither empty (no limit) nor an amount
     *              above zero. Such a value is refused, not read as "no limit"
     */
    public function isInvalid(string|int|float|null $value): bool
    {
        return $value !== null && \trim((string) $value) !== '' && $this->normalise($value) === null;
    }
}
