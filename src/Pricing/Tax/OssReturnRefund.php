<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A correction of a One-Stop Shop return per order, as the screen lists them: what one refund or cancellation takes
 * back at one rate. The amounts are negative.
 */
class OssReturnRefund
{
    /**
     * @param string $country The member state of consumption (ISO alpha-2)
     * @param float $rate The VAT rate in percent
     * @param string $period The quarter the order was declared in, e.g. 2026-Q1
     * @param float $taxable EUR
     * @param float $vat EUR
     * @param string $type order (Commerce) | classic
     * @param int $id The order's id
     * @param string $number The order's number
     * @param string $at Y-m-d, the day of the refund or cancellation
     * @param bool $provisional Converted at a rate that is not the period's own yet
     */
    public function __construct(
        public readonly string $country,
        public readonly float $rate,
        public readonly string $period,
        public readonly float $taxable,
        public readonly float $vat,
        public readonly string $type,
        public readonly int $id,
        public readonly string $number,
        public readonly string $at,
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
            $row->string('type'),
            $row->int('id'),
            $row->string('number'),
            $row->string('at'),
            $row->bool('provisional')
        );
    }

    /**
     * @return object {country, rate, period, taxable, vat, type, id, number, at, provisional}: what the code from
     *                before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) [
            'country' => $this->country, 'rate' => $this->rate, 'period' => $this->period, 'taxable' => $this->taxable, 'vat' => $this->vat,
            'type' => $this->type, 'id' => $this->id, 'number' => $this->number, 'at' => $this->at, 'provisional' => $this->provisional,
        ];
    }
}
