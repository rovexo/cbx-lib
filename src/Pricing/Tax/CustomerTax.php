<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\KeptNumber;

/**
 * The taxes a customer pays in a tax class: the combined rate, and the taxes it is made of.
 *
 * The code from before the namespaces works with the plain record {rate, components}. It is kept here as `$record`,
 * with the rate as it was found: the whole number 0 where no tax is due, the rate as a store's observer of
 * onConfigboxResolveTaxRate left it otherwise.
 */
class CustomerTax
{
    /**
     * @param float|int $rate Percent, the taxes combined: what a price is taxed at. 0 where no tax is due
     * @param array<array-key, mixed> $components The taxes, each {kind, name, rate, compound} (TaxComponents - GST +
     *                                            PST ...); none where no tax is due or the host shop gave the rate
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly float|int $rate,
        public readonly array $components,
        public readonly object $record
    ) {
    }

    /**
     * @param object $record {rate, components}. A field that is missing reads as none
     */
    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $components = $row->raw('components');

        return new self(KeptNumber::of($row->raw('rate')), is_array($components) ? $components : [], $record);
    }

    /**
     * @return object {rate, components}: what the code from before the namespaces works with. A copy each time, so
     *                that a caller who changes it changes nothing for the next one.
     */
    public function toRecord(): object
    {
        return clone $this->record;
    }
}
