<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A correction in a One-Stop Shop return: what orders of an earlier quarter, cancelled or refunded in this one, take
 * back - per member state, rate and the quarter they were declared in. The amounts are negative.
 */
class OssReturnCorrection
{
    /**
     * @param string $country The member state of consumption (ISO alpha-2)
     * @param float $rate The VAT rate in percent
     * @param string $period The quarter that is corrected, e.g. 2026-Q1
     * @param float $taxable EUR
     * @param float $vat EUR
     * @param bool $provisional Converted at a rate that is not the period's own yet
     */
    public function __construct(
        public readonly string $country,
        public readonly float $rate,
        public readonly string $period,
        public readonly float $taxable,
        public readonly float $vat,
        public readonly bool $provisional
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->string('country'),
            $row->float('rate'),
            $row->string('period'),
            $row->float('taxable'),
            $row->float('vat'),
            $row->bool('provisional')
        );
    }

    /**
     * @return object {country, rate, period, taxable, vat, provisional}: what the code from before the namespaces
     *                works with
     */
    public function toRecord(): object
    {
        return (object) [
            'country' => $this->country, 'rate' => $this->rate, 'period' => $this->period, 'taxable' => $this->taxable, 'vat' => $this->vat,
            'provisional' => $this->provisional,
        ];
    }
}
