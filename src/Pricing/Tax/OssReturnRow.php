<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A row of a One-Stop Shop return: what was sold in the quarter to consumers of one member state at one rate, in EUR.
 */
class OssReturnRow
{
    /**
     * @param string $country The member state of consumption (ISO alpha-2)
     * @param float $rate The VAT rate in percent
     * @param float $taxable EUR
     * @param float $vat EUR
     * @param list<OssConvertedAmount> $converted What of the row was in another currency
     * @param bool $provisional Converted at a rate that is not the period's own yet
     */
    public function __construct(
        public readonly string $country,
        public readonly float $rate,
        public readonly float $taxable,
        public readonly float $vat,
        public readonly array $converted,
        public readonly bool $provisional
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));
        $converted = [];
        $listed = $row->raw('converted');

        foreach (is_array($listed) ? $listed : [] as $amount) {
            if (is_object($amount)) {
                $converted[] = OssConvertedAmount::fromRecord($amount);
            }
        }

        return new self($row->string('country'), $row->float('rate'), $row->float('taxable'), $row->float('vat'), $converted, $row->bool('provisional'));
    }

    /**
     * @return object {country, rate, taxable, vat, converted[], provisional}: what the code from before the namespaces
     *                works with
     */
    public function toRecord(): object
    {
        return (object) [
            'country' => $this->country, 'rate' => $this->rate, 'taxable' => $this->taxable, 'vat' => $this->vat,
            'converted' => array_map(static fn (OssConvertedAmount $amount): object => $amount->toRecord(), $this->converted),
            'provisional' => $this->provisional,
        ];
    }
}
