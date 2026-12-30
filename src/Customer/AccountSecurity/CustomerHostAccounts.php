<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The website account whose sign-in a customer's factors protect.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\CustomerHostAccounts`.
 */
class CustomerHostAccounts
{
    public function __construct(protected Customers $customers)
    {
    }

    /**
     * @param int $customerId 0 for the customer of the request
     * @return int|string The account's id as the customer record has it (digits as text from the database);
     *                    0 for none: a guest, a temporary record, somebody without a record
     */
    #[LegacyName('ConfigboxAccountSecurity::getPlatformUserId')]
    public function getIdOf(int $customerId): int|string
    {
        $customer = Row::of($this->customers->get($customerId, false));

        if ($customer === null || !empty($customer->raw('is_temporary')) || empty($customer->raw('platform_user_id'))) {
            return 0;
        }

        $id = $customer->raw('platform_user_id');

        return (\is_int($id) || \is_string($id)) ? $id : $customer->int('platform_user_id');
    }
}
