<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * Where a store stands against the EUR 10,000 threshold for distance sales, as DistanceSalesThreshold::getStatus()
 * says it at the moment it is asked.
 *
 * The plain record {year, current, previous, threshold, exceeded, share, warn, countedAt, passedOn, previousPassedOn}
 * is what the code from before the namespaces works with, what a store's observer of onConfigboxOssThresholdStatus
 * gets and may change, and what the dashboard, the setup assistant and the API give out. It is kept here as `$record`:
 * the same one for the whole request, as it always was.
 */
class DistanceSalesThresholdStatus
{
    /**
     * @param int $year The calendar year `current` is counted for
     * @param float $current EUR, net: this year's cross-border sales to consumers in other member states
     * @param float $previous EUR, net: last year's
     * @param float $threshold EUR
     * @param bool $exceeded Whether this year's or last year's sales are above the threshold
     * @param float $share The larger year as a share of the threshold (1.0 = reached)
     * @param bool $warn Whether the dashboard warns (from DistanceSalesThreshold::WARN_SHARE on)
     * @param string $countedAt Y-m-d H:i:s (UTC)
     * @param string $passedOn Y-m-d of the sale that took this year's sales past the threshold, '' if none did
     * @param string $previousPassedOn The same for last year
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $year,
        public readonly float $current,
        public readonly float $previous,
        public readonly float $threshold,
        public readonly bool $exceeded,
        public readonly float $share,
        public readonly bool $warn,
        public readonly string $countedAt,
        public readonly string $passedOn,
        public readonly string $previousPassedOn,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->int('year'),
            $row->float('current'),
            $row->float('previous'),
            $row->float('threshold'),
            $row->bool('exceeded'),
            $row->float('share'),
            $row->bool('warn'),
            $row->string('countedAt'),
            $row->string('passedOn'),
            $row->string('previousPassedOn'),
            $record
        );
    }
}
