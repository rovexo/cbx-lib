<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * A tax exemption that expires soon or expired lately, with whose it is - what the dashboard lists.
 *
 * The database row it was made from (id, certificate_number, expires_on, customer_id, group_id, customer_name,
 * group_name, and expired) is what the code from before the namespaces reads. It is kept here as `$record`.
 */
class ExpiringTaxExemption
{
    /**
     * @param string $expiresOn Y-m-d
     * @param int|null $customerId #__cbx_users id, null for a group's exemption
     * @param int|null $groupId #__cbx_groups id, null for a customer's exemption
     * @param string $customerName Company, first and last name; '' when the customer has none or it is a group's
     * @param string $groupName '' for a customer's exemption
     * @param bool $expired Whether it expired already
     * @param object $record The row this was made from
     */
    public function __construct(
        public readonly int $id,
        public readonly string $certificateNumber,
        public readonly string $expiresOn,
        public readonly ?int $customerId,
        public readonly ?int $groupId,
        public readonly string $customerName,
        public readonly string $groupName,
        public readonly bool $expired,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->int('id'),
            $row->string('certificate_number'),
            $row->string('expires_on'),
            $row->intOrNull('customer_id'),
            $row->intOrNull('group_id'),
            $row->string('customer_name'),
            $row->string('group_name'),
            $row->bool('expired'),
            $record
        );
    }
}
