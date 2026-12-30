<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The EU rates as one tax class sees them (Settings - Tax classes - EU rates), with real types.
 *
 * The plain record {classId, category, rows[]} is what the screen and the event
 * onConfigboxBuildTaxClassEuRates work with; it is kept here as `$record` so that nothing about either changes.
 */
class EuVatClassTable
{
    /**
     * @param string $category The class's EU rate category, '' for none
     * @param list<EuVatClassRow> $rows One per member state, by name
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $classId,
        public readonly string $category,
        public readonly array $rows,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $rows = [];
        $listed = $row->raw('rows');

        foreach (is_array($listed) ? $listed : [] as $memberState) {
            if (is_object($memberState)) {
                $rows[] = EuVatClassRow::fromRecord($memberState);
            }
        }

        return new self($row->int('classId'), $row->string('category'), $rows, $record);
    }
}
