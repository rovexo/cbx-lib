<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * An order of an EC Sales List's period whose VAT ID VIES did not confirm when it was placed (accepted unverified
 * under the store's policy).
 */
class EcSalesListUnconfirmed
{
    /**
     * @param string $type order (Commerce) | classic
     * @param int $id The order's id
     * @param string $number The order's number
     * @param string $vatId The VAT ID without spaces, dots and dashes, upper case; '?' for none
     * @param string $customer The company's name, else the person's
     * @param float $amount EUR, net
     */
    public function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly string $number,
        public readonly string $vatId,
        public readonly string $customer,
        public readonly float $amount
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self($row->string('type'), $row->int('id'), $row->string('number'), $row->string('vatId'), $row->string('customer'), $row->float('amount'));
    }

    /**
     * @return object {type, id, number, vatId, customer, amount}: what the code from before the namespaces works with
     */
    public function toRecord(): object
    {
        return (object) [
            'type' => $this->type, 'id' => $this->id, 'number' => $this->number, 'vatId' => $this->vatId, 'customer' => $this->customer,
            'amount' => $this->amount,
        ];
    }
}
