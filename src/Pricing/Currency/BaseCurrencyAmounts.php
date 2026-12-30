<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Amounts of documents in the store's base currency.
 *
 * A document's amounts are in its own currency, and it keeps the rate it was made at (`currency_rate`: what one unit
 * of the base currency was in the document's). What is kept in the base currency - approval limits, sums over
 * documents of several currencies - is compared with the document's amount divided by that rate.
 */
class BaseCurrencyAmounts
{
    /**
     * An amount of a document in the base currency.
     *
     * @param object|null $document A row with `currency_rate`; without one (or with none above 0) the amount is
     *                              taken as it is
     */
    #[LegacyName('ConfigboxDocumentCurrency::toBase')]
    public function of(float $amount, ?object $document): float
    {
        // Read in place, not through Row: lists and sums ask this for every document
        $rate = ($document !== null) ? (\get_object_vars($document)['currency_rate'] ?? null) : null;
        $rate = \is_scalar($rate) ? (float) $rate : 0.0;

        return $amount / (($rate > 0) ? $rate : 1.0);
    }

    /**
     * SQL for a document column in the base currency (for SUM()s over documents of several currencies).
     *
     * @param string $column e.g. `total_net` or o.`total_net`
     * @param string $alias The table alias with its dot, e.g. 'o.', or ''
     */
    #[LegacyName('ConfigboxDocumentCurrency::sqlToBase')]
    public function sqlFor(string $column, string $alias = ''): string
    {
        return '(' . $column . ' / COALESCE(NULLIF(' . $alias . '`currency_rate`, 0), 1))';
    }
}
