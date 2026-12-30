<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * One member state on the EU rates screen of a tax class, with real types.
 *
 * The screen's template, its script and the event onConfigboxBuildTaxClassEuRates work with the plain record
 * {code, name, countryId, standard, reduced[], categoryRate, validFrom, override, change}. An observer may have
 * changed it, so this is read from the record and keeps it as `$record`.
 */
class EuVatClassRow
{
    /**
     * @param string $code ISO alpha-2
     * @param string $name The member state's name in the reader's language
     * @param int $countryId The country's id in the store's list, 0 when the store does not list it
     * @param float|null $standard The standard rate today
     * @param list<float> $reduced The reduced rates today, the lower one first
     * @param float|null $categoryRate The shipped rate of the class's category today (the standard rate where the
     *                                 state has none of the category)
     * @param string $validFrom Y-m-d, since when that rate applies; '' without a rate
     * @param float|null $override The class's own rate for the country, which wins over the shipped one
     * @param float|null $changeRate The rate of the next scheduled change of the category's rate
     * @param string $changeFrom Y-m-d, the day of that change; '' when none is scheduled
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly int $countryId,
        public readonly ?float $standard,
        public readonly array $reduced,
        public readonly ?float $categoryRate,
        public readonly string $validFrom,
        public readonly ?float $override,
        public readonly ?float $changeRate,
        public readonly string $changeFrom,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $reduced = [];
        $listed = $row->raw('reduced');

        foreach (is_array($listed) ? $listed : [] as $rate) {
            if (is_scalar($rate)) {
                $reduced[] = (float) $rate;
            }
        }

        $change = $row->raw('change');
        $change = Row::of((is_object($change) || is_array($change)) ? $change : null);

        return new self(
            $row->string('code'),
            $row->string('name'),
            $row->int('countryId'),
            $row->floatOrNull('standard'),
            $reduced,
            $row->floatOrNull('categoryRate'),
            $row->string('validFrom'),
            $row->floatOrNull('override'),
            $change?->floatOrNull('rate'),
            ($change !== null) ? $change->string('validFrom') : '',
            $record
        );
    }
}
