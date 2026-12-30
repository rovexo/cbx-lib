<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The taxes of a tax class at a place: the rate a line is taxed at and the taxes it is made of.
 *
 * The code from before the namespaces, and a store's observer of onConfigboxResolveTaxRate, work with the plain
 * record {components, rate, source, countryCode}. It is kept here as `$record`, as the observers left it.
 */
class ResolvedTaxRate
{
    /**
     * @param float $rate Percent, the taxes combined: what a line is taxed at
     * @param array<array-key, mixed> $components The taxes, each {kind, name, rate, compound} (TaxComponents)
     * @param string $source Where the rate is from: city, county, state, country, eu_table or default; a store's
     *                       observer may name its own (custom)
     * @param string $countryCode ISO alpha-2 of the country asked for, '' without one
     * @param object $record The record this was made from: a plain one, unless an observer put its own in its place
     */
    public function __construct(
        public readonly float $rate,
        public readonly array $components,
        public readonly string $source,
        public readonly string $countryCode,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $components = $row->raw('components');

        return new self(
            $row->float('rate'),
            is_array($components) ? $components : [],
            $row->string('source'),
            $row->string('countryCode'),
            $record
        );
    }

    /**
     * @return object {components, rate, source, countryCode}: what the code from before the namespaces works with.
     *                A copy each time, so that a caller who changes it changes nothing for the next one.
     */
    public function toRecord(): object
    {
        return clone $this->record;
    }
}
