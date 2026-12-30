<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The rate a One-Stop Shop return converts a currency with.
 */
class OssConversionRate
{
    /**
     * @param string $currency ISO 4217
     * @param float $rate Units per EUR
     * @param string $date Y-m-d, the day the rate is of
     * @param string $source 'ecb', 'manual' for one entered by hand
     * @param bool $provisional The latest rate there is, because the one of the period's last day is not published yet
     */
    public function __construct(
        public readonly string $currency,
        public readonly float $rate,
        public readonly string $date,
        public readonly string $source,
        public readonly bool $provisional
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self($row->string('currency'), $row->float('rate'), $row->string('date'), $row->string('source'), $row->bool('provisional'));
    }

    /**
     * @return object {currency, rate, date, source, provisional}: what the code from before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) [
            'currency' => $this->currency, 'rate' => $this->rate, 'date' => $this->date, 'source' => $this->source, 'provisional' => $this->provisional,
        ];
    }
}
