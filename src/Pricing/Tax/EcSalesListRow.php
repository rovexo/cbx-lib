<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A row of an EC Sales List: the VAT-free supplies of a period to one business in another member state.
 */
class EcSalesListRow
{
    /**
     * @param string $vatId The customer's VAT ID without spaces, dots and dashes, upper case; '?' for none
     * @param string $country The customer's country (ISO alpha-2)
     * @param string $customer The company's name, else the person's; '' when no order names one
     * @param string $type goods | services | triangular
     * @param float $amount EUR, net
     * @param int $documents How many orders
     * @param bool $unconfirmed Whether an order is among them whose VAT ID VIES did not confirm
     */
    public function __construct(
        public readonly string $vatId,
        public readonly string $country,
        public readonly string $customer,
        public readonly string $type,
        public readonly float $amount,
        public readonly int $documents,
        public readonly bool $unconfirmed
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->string('vatId'),
            $row->string('country'),
            $row->string('customer'),
            $row->string('type'),
            $row->float('amount'),
            $row->int('documents'),
            $row->bool('unconfirmed')
        );
    }

    /**
     * @return object {vatId, country, customer, type, amount, documents, unconfirmed}: what the code from before the
     *                namespaces works with
     */
    public function toRecord(): object
    {
        return (object) [
            'vatId' => $this->vatId, 'country' => $this->country, 'customer' => $this->customer, 'type' => $this->type,
            'amount' => $this->amount, 'documents' => $this->documents, 'unconfirmed' => $this->unconfirmed,
        ];
    }
}
