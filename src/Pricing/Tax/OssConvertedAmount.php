<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What of a row of a One-Stop Shop return was in another currency than the euro.
 */
class OssConvertedAmount
{
    /**
     * @param string $currency ISO 4217
     * @param float $taxable The taxable amount in that currency
     * @param float|null $rate Units per EUR it was converted with
     * @param bool $provisional Converted at a rate that is not the period's own yet
     */
    public function __construct(
        public readonly string $currency,
        public readonly float $taxable,
        public readonly ?float $rate,
        public readonly bool $provisional
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self($row->string('currency'), $row->float('taxable'), $row->floatOrNull('rate'), $row->bool('provisional'));
    }

    /**
     * @return object {currency, taxable, rate, provisional}: what the code from before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) ['currency' => $this->currency, 'taxable' => $this->taxable, 'rate' => $this->rate, 'provisional' => $this->provisional];
    }
}
