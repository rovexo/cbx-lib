<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * Whether a website account belongs to somebody who works in the back office: the strictest kind of account
 * for the sign-in policy.
 *
 * Where the back office has users of its own (Magento), a customer is never staff: admin user 5 and customer 5
 * are different people, and the host's own second step guards the admin users. A host says so itself; one
 * that has no answer keeps one list of accounts.
 *
 * The back office's users are read once per request.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\StaffAccounts`.
 */
class StaffAccounts
{
    /** @var array<int|string, true>|null The back-office users by id, as text; null before they were read */
    protected ?array $staffIds = null;

    public function __construct(protected BackOfficeUsers $backOffice, protected StaffRights $rights)
    {
    }

    /**
     * @return bool Whether the account may enter the back office, or has a permission of the store without it (an approver on
     *              the website)
     */
    public function isStaff(int|string $hostAccountId): bool
    {
        if (!$this->backOffice->backOfficeUsersAreStorefrontAccounts()) {
            return false;
        }

        if ($this->staffIds === null) {
            $this->staffIds = [];

            try {
                foreach ($this->backOffice->getBackOfficeUsers() as $backOfficeUser) {
                    $id = $backOfficeUser->id ?? null;

                    if (\is_scalar($id)) {
                        $this->staffIds[(string) $id] = true;
                    }
                }

                foreach ($this->rights->listPeople() as $person) {
                    $this->staffIds[(string) $person->id] = true;
                }
            } catch (Exception $e) {
                KLog::log('Could not read the back-office users: ' . $e->getMessage(), 'warning');
            }
        }

        return isset($this->staffIds[(string) $hostAccountId]);
    }

    /**
     * Makes the next question read the back office's users again.
     */
    public function forget(): void
    {
        $this->staffIds = null;
    }
}
