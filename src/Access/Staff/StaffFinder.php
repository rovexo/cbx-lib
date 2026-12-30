<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff;

use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * Finds a member of staff by the name they sign in with. Where the back office has accounts of its own (Magento), a
 * customer of the same name is somebody else and is never found.
 */
class StaffFinder
{
    public function __construct(
        protected StaffRights $staffRights,
        protected BackOfficeUsers $backOfficeUsers,
        protected HostUsers $hostUsers,
    ) {
    }

    /**
     * @param string $username The user name, in any case
     * @return int The host's account. Whether it may do anything is not asked here
     * @throws ValidationException When there is none
     */
    public function getId(string $username): int
    {
        $wanted = \mb_strtolower(\trim($username));

        foreach ($this->staffRights->listPeople() as $person) {
            if ($wanted !== '' && \mb_strtolower($person->username) === $wanted) {
                return $person->id;
            }
        }

        $id = $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts() ? $this->hostUsers->getUserIdByUsername($username) : 0;

        if ($id === 0) {
            throw new ValidationException('There is no account with the user name "' . $username . '".');
        }

        return $id;
    }

    /**
     * @return string What the person signs in with; '' when there is no such account
     */
    public function getUsername(int $accountId): string
    {
        $username = $this->staffRights->getPerson($accountId)->username ?? '';

        return ($username === '' && $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts()) ? $this->hostUsers->getUserName($accountId) : $username;
    }
}
