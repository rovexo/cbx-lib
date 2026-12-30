<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\PriceFormatter;

/**
 * Amounts in euro, in a store of any currency.
 *
 * The EU's VAT rules count in euro: the EUR 10,000 threshold for distance sales (DistanceSalesThreshold), the One-Stop
 * Shop return and the EC Sales List (ConfigboxTaxReport). A document freezes "EUR per unit of its currency" on its day
 * as `eur_rate` (eurPerUnit(), written by Commerce2FreezeService); a document without it is converted at the ECB's
 * rate of its day, else with the store's own currency rates (inEur()).
 *
 * Texts name such amounts in euro whatever the store sells in: format().
 */
class EuroAmounts
{
    public function __construct(protected EcbRates $ecbRates, protected PriceFormatter $prices, protected Database $database)
    {
    }

    /**
     * A euro amount in a text the way the store writes amounts, whole euros, kept on one line (no-break spaces).
     */
    #[LegacyName('ConfigboxOss::formatEuro')]
    public function format(float $amount): string
    {
        return str_replace(' ', "\u{00A0}", $this->prices->formatWithSymbol($amount, '€', 0));
    }

    /**
     * An amount of a document in EUR: at the rate frozen with it, else the ECB's of its day, else the store's own
     * currency rates.
     *
     * @param string $currency ISO 4217, the document's
     * @param float|null $eurRate EUR per unit, as frozen with the document; null (or nothing above 0) for none
     * @param string $date The document's day (what follows the day is cut off)
     */
    #[LegacyName('ConfigboxOss::inEur')]
    public function inEur(float $amount, string $currency, ?float $eurRate, string $date): float
    {
        if ($eurRate !== null && $eurRate > 0) {
            return \round($amount * $eurRate, 2);
        }

        return \round($amount * $this->eurPerUnit($currency, $date), 2);
    }

    /**
     * EUR per unit of a currency on a day (what a document freezes as eur_rate): the ECB's reference rate, else the
     * store's currency rates (base currency to EUR).
     *
     * @param string $currency ISO 4217
     * @param string $date Y-m-d (what follows the day is cut off)
     * @return float 1.0 for the euro, and where neither the ECB nor the store has a rate
     */
    #[LegacyName('ConfigboxOss::eurPerUnit')]
    public function eurPerUnit(string $currency, string $date): float
    {
        $currency = strtoupper($currency);

        if ($currency === 'EUR' || $currency === '') {
            return 1.0;
        }

        $ecb = $this->ecbRates->rateOn($currency, substr($date, 0, 10));

        if ($ecb) {
            return round(1 / $ecb, 10);
        }

        // The store's own rates: multiplicators against the base currency
        $multiplicators = [];

        foreach (Row::listOf($this->database->getRows('SELECT `code`, `multiplicator` FROM `#__cbx_currencies`')) as $row) {
            $multiplicators[strtoupper($row->string('code'))] = $row->float('multiplicator');
        }

        if (!empty($multiplicators['EUR']) && !empty($multiplicators[$currency])) {
            return round($multiplicators['EUR'] / $multiplicators[$currency], 10);
        }

        return 1.0;
    }
}
