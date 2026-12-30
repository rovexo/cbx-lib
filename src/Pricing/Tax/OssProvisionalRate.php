<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A currency a One-Stop Shop return converts at a rate that is not the period's own yet: what makes it provisional.
 */
class OssProvisionalRate
{
    /**
     * @param string $currency ISO 4217
     * @param float $rate Units per EUR, the rate used
     * @param string $date Y-m-d, the day that rate is of
     * @param string $dueDate Y-m-d, the period's last day: the day whose rate the return needs
     */
    public function __construct(
        public readonly string $currency,
        public readonly float $rate,
        public readonly string $date,
        public readonly string $dueDate
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self($row->string('currency'), $row->float('rate'), $row->string('date'), $row->string('dueDate'));
    }

    /**
     * @return object {currency, rate, date, dueDate}: what the code from before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) ['currency' => $this->currency, 'rate' => $this->rate, 'date' => $this->date, 'dueDate' => $this->dueDate];
    }
}
