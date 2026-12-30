<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use ConfigboxAddressStoreFields;

/**
 * An order's frozen address as a payment provider may read it: without the fields that are not for documents.
 *
 * It asks the class from before the namespaces (ConfigboxAddressStoreFields). A store replaces this class with
 * `CbxCustom\Sales\Commerce\Payments\AddressSnapshots`.
 */
class AddressSnapshots
{
    /**
     * @param mixed $snapshot An address snapshot of an order: JSON, decoded, or nothing
     * @return array<array-key, mixed>|null Null without an address
     */
    public function getPublic(mixed $snapshot): ?array
    {
        $address = ConfigboxAddressStoreFields::getPublicSnapshot((\is_array($snapshot) || \is_string($snapshot)) ? $snapshot : null);

        return \is_array($address) ? $address : null;
    }
}
