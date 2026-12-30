<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The EC Sales List (recapitulative statement) of a period, with real types (EcSalesLists::get()).
 *
 * The plain record {year, period, from, until, rows[], total, unconfirmed[], withUnconfirmed} is what the screen, the
 * export and the event onConfigboxBuildEcSalesList work with. An observer may have changed it, so this is read from
 * the record and keeps it as `$record`.
 */
class EcSalesList
{
    /**
     * @param string $period As it was asked for: 'Q1'..'Q4' or a month 1..12
     * @param string $from Y-m-d, the period's first day
     * @param string $until Y-m-d, its last day
     * @param list<EcSalesListRow> $rows One per customer VAT ID, by VAT ID
     * @param float $total EUR, net
     * @param list<EcSalesListUnconfirmed> $unconfirmed The orders whose VAT ID VIES did not confirm
     * @param bool $withUnconfirmed Whether those orders count in the rows (flagged) or are left out
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $year,
        public readonly string $period,
        public readonly string $from,
        public readonly string $until,
        public readonly array $rows,
        public readonly float $total,
        public readonly array $unconfirmed,
        public readonly bool $withUnconfirmed,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $rows = [];
        $unconfirmed = [];

        // A list, or a record of records: the code from before the namespaces took both
        foreach (['rows', 'unconfirmed'] as $name) {
            $listed = $row->raw($name);

            foreach ((is_array($listed) || is_object($listed)) ? (array) $listed : [] as $entry) {
                if (!is_object($entry)) {
                    continue;
                }
                if ($name === 'rows') {
                    $rows[] = EcSalesListRow::fromRecord($entry);
                } else {
                    $unconfirmed[] = EcSalesListUnconfirmed::fromRecord($entry);
                }
            }
        }

        return new self(
            $row->int('year'),
            $row->string('period'),
            $row->string('from'),
            $row->string('until'),
            $rows,
            $row->float('total'),
            $unconfirmed,
            $row->bool('withUnconfirmed'),
            $record
        );
    }
}
