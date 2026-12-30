<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Legacy\LegacyHostUsers;

/**
 * The customer a token acts for: whether they may still act in the shop. A key or an AI agent's connection ends
 * with the customer's account - it is asked about on every request, so it works again when the account does.
 */
class BoundCustomers
{
    public function __construct(protected Database $database, protected HostUsers $hostUsers, protected SuspendedAccounts $suspendedAccounts, protected OpenResets $resets)
    {
    }

    /**
     * @param int $customerId The id of a customer record (`#__cbx_users`)
     * @return bool No for a record that is not there, for an account the host does not have or has blocked, and for
     *              one the customer's company suspended or whose device was stolen (until the sign-in is set up again). A customer without an account of the host may.
     */
    public function mayAct(int $customerId): bool
    {
        $customer = $this->database->getRow('SELECT `platform_user_id` FROM `#__cbx_users` WHERE `id` = :id', ['id' => $customerId]);

        if ($customer === null) {
            return false;
        }

        $accountId = \is_scalar($customer['platform_user_id']) ? (int) $customer['platform_user_id'] : 0;

        if ($accountId <= 0) {
            return true;
        }

        return $this->isAccountOpen($accountId) && !$this->suspendedAccounts->isAccountSuspended($accountId) && !$this->resets->isPaused($accountId);
    }

    /**
     * @return bool Whether the host has the account and does not block it; yes where the host does not say
     */
    protected function isAccountOpen(int $accountId): bool
    {
        $contact = $this->hostUsers->getPlatformUserContact($accountId);

        if ($contact === null) {
            return $this->hostUsers instanceof LegacyHostUsers && !$this->hostUsers->givesContacts();
        }

        return empty($contact['blocked']);
    }
}
