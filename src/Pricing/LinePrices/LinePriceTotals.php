<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\LinePrices;

use Commerce2CommissionService;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Currency\DocumentCurrencyConversion;
use Rovexo\CbxCore\Pricing\Currency\DocumentTables;

/**
 * What follows on a quote or an order once prices of its lines changed: its totals.
 *
 * Whoever changes a line's price - the store's own price (StoreLinePrices), a release of prices, a tax rate
 * that changed (QuoteTaxRates), the back office - writes the line and then asks here for the rest.
 */
class LinePriceTotals
{
    public function __construct(protected DocumentCurrencyConversion $conversion, protected Database $database)
    {
    }

    /**
     * After lines of a document changed price: its totals, tax per rate and discount from the lines, its
     * list totals, and what a sales partner earns (and the partner's layer).
     *
     * @param string $docType quote | order
     */
    #[LegacyName('ConfigboxLinePrices::afterPricesChanged')]
    public function refresh(string $docType, int $docId): void
    {
        $this->refreshListTotals($docType, $docId);
        $this->conversion->refreshTotals($docType, $docId);
        Commerce2CommissionService::applyToDocument($docType, $docId);
    }

    /**
     * A document's totals at list prices, from its lines (before any discount).
     *
     * @param string $docType quote | order
     */
    #[LegacyName('ConfigboxLinePrices::refreshListTotals')]
    public function refreshListTotals(string $docType, int $docId): void
    {
        $tables = DocumentTables::of($docType);

        $sums = Row::of($this->database->getRow(
            'SELECT COALESCE(SUM(`list_line_net`), 0) AS `net`, COALESCE(SUM(`list_tax_amount`), 0) AS `tax` FROM `' . $tables->line . '` WHERE `' . $tables->foreignKey . '` = :id',
            ['id' => $docId]
        )) ?? new Row([]);

        $this->database->run('UPDATE `' . $tables->document . '` SET `list_total_net` = :net, `list_total_tax` = :tax, `list_total_gross` = :gross WHERE `id` = :id', [
            'net' => \round($sums->float('net'), 4),
            'tax' => \round($sums->float('tax'), 4),
            'gross' => \round($sums->float('net') + $sums->float('tax'), 4),
            'id' => $docId,
        ]);
    }
}
