<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * The link between a customer's record and a website account, where the account is one of the store's staff: who may
 * set it, and where the mails go that let somebody choose the account's password. Other accounts have no such rules.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\AccountLinks`.
 */
class AccountLinks
{
    public function __construct(
        protected StaffAccounts $staffAccounts,
        protected AccessCheck $access,
        protected HostUsers $hostUsers,
    ) {
    }

    /**
     * Whether a customer's record may get another website account. An account of the staff is linked and unlinked by a
     * full administrator, or by the store itself (the console with the server's key).
     *
     * @param int $from The account it has, 0 for none
     * @param int $to   The account it gets, 0 for none
     */
    public function mayChange(int $from, int $to): bool
    {
        if ($from === $to || (!$this->isStaff($from) && !$this->isStaff($to))) {
            return true;
        }

        return $this->access->isUnlimited();
    }

    /**
     * Whether a mail that lets its reader choose an account's password may go to an address. For the staff it goes to
     * the address the website has for the account, whatever the customer's record says.
     */
    public function mayMailPasswordTo(int $hostAccountId, string $address): bool
    {
        if (!$this->isStaff($hostAccountId)) {
            return true;
        }

        $email = $this->hostUsers->getPlatformUserContact($hostAccountId)['email'] ?? '';
        $own = \is_scalar($email) ? \trim((string) $email) : '';

        return $own !== '' && \mb_strtolower($own) === \mb_strtolower(\trim($address));
    }

    protected function isStaff(int $hostAccountId): bool
    {
        return $hostAccountId > 0 && $this->staffAccounts->isStaff($hostAccountId);
    }
}
