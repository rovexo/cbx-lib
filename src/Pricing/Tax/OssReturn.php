<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The One-Stop Shop return of a quarter, with real types (OssReturns::get()).
 *
 * The plain record {year, quarter, from, until, rows[], corrections[], refunds[], totals{taxable, vat}, rates[],
 * missingRates[], provisional, provisionalRates[], documents} is what the screen, the export formats
 * (ConfigboxOssExportFormat) and the event onConfigboxBuildOssReport work with. An observer may have changed it, so
 * this is read from the record and keeps it as `$record`.
 */
class OssReturn
{
    /**
     * @param int $quarter As it was asked for (1-4)
     * @param string $from Y-m-d, the quarter's first day
     * @param string $until Y-m-d, its last day
     * @param list<OssReturnRow> $rows The quarter's sales, by country and rate
     * @param list<OssReturnCorrection> $corrections What orders of earlier quarters take back, by country, rate and
     *                                               the quarter corrected
     * @param list<OssReturnRefund> $refunds The same corrections per order, by day
     * @param float $totalTaxable EUR, rows and corrections
     * @param float $totalVat EUR, rows and corrections
     * @param list<OssConversionRate> $rates The conversion rates used
     * @param list<string> $missingRates Currencies without any rate: their documents are left out until one is entered
     * @param bool $provisional True while a currency of the period is converted at the latest published rate because
     *                          the rate of the period's last day is not published yet: the return must not be filed
     * @param list<OssProvisionalRate> $provisionalRates One per such currency
     * @param int $documents How many documents the return was made from
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $year,
        public readonly int $quarter,
        public readonly string $from,
        public readonly string $until,
        public readonly array $rows,
        public readonly array $corrections,
        public readonly array $refunds,
        public readonly float $totalTaxable,
        public readonly float $totalVat,
        public readonly array $rates,
        public readonly array $missingRates,
        public readonly bool $provisional,
        public readonly array $provisionalRates,
        public readonly int $documents,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $rows = [];
        $corrections = [];
        $refunds = [];
        $rates = [];
        $provisionalRates = [];
        $missingRates = [];

        foreach (self::recordsOf($row->raw('rows')) as $listed) {
            $rows[] = OssReturnRow::fromRecord($listed);
        }

        foreach (self::recordsOf($row->raw('corrections')) as $listed) {
            $corrections[] = OssReturnCorrection::fromRecord($listed);
        }

        foreach (self::recordsOf($row->raw('refunds')) as $listed) {
            $refunds[] = OssReturnRefund::fromRecord($listed);
        }

        foreach (self::recordsOf($row->raw('rates')) as $listed) {
            $rates[] = OssConversionRate::fromRecord($listed);
        }

        foreach (self::recordsOf($row->raw('provisionalRates')) as $listed) {
            $provisionalRates[] = OssProvisionalRate::fromRecord($listed);
        }

        $missing = $row->raw('missingRates');

        foreach (is_array($missing) ? $missing : [] as $currency) {
            if (is_scalar($currency)) {
                $missingRates[] = (string) $currency;
            }
        }

        $totals = $row->raw('totals');
        $totals = Row::of((is_object($totals) || is_array($totals)) ? $totals : null);

        return new self(
            $row->int('year'),
            $row->int('quarter'),
            $row->string('from'),
            $row->string('until'),
            $rows,
            $corrections,
            $refunds,
            ($totals !== null) ? $totals->float('taxable') : 0.0,
            ($totals !== null) ? $totals->float('vat') : 0.0,
            $rates,
            $missingRates,
            $row->bool('provisional'),
            $provisionalRates,
            $row->int('documents'),
            $record
        );
    }

    /**
     * @param mixed $listed What a record keeps as a list
     * @return list<object> The records in it
     */
    protected static function recordsOf(mixed $listed): array
    {
        $records = [];

        // A list, or a record of records: the code from before the namespaces took both
        foreach ((is_array($listed) || is_object($listed)) ? (array) $listed : [] as $record) {
            if (is_object($record)) {
                $records[] = $record;
            }
        }

        return $records;
    }
}
