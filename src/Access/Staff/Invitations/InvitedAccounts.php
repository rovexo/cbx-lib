<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use ConfigboxInvitationHelper;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\PasswordChanges;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;

/**
 * The accounts of invited people: in the host, and the one of the shop that belongs to it.
 */
class InvitedAccounts
{
    public function __construct(protected StaffRights $staffRights, protected PasswordChanges $passwordChanges, protected BackOfficeUsers $backOfficeUsers)
    {
    }

    /**
     * Whoever has an account with the address already.
     *
     * @param list<StaffRole> $roles What the person is to do: a host can keep the people of its back office apart
     */
    public function find(string $email, array $roles): ?StaffPerson
    {
        $accountId = $this->staffRights->findAccount($email, $this->needBackOffice($roles));

        return ($accountId !== 0) ? $this->staffRights->getPerson($accountId) : null;
    }

    /**
     * Makes the account with the password the person chose.
     *
     * @param list<StaffRole> $roles
     * @param int $knownId The account an earlier try with the same invitation made; 0 for none
     * @return int The host's account
     * @throws \Rovexo\CbxCore\Framework\Errors\ValidationException With what the host does not like about the password
     */
    public function make(StaffInvitee $invitee, string $password, array $roles, int $knownId = 0): int
    {
        $accountId = $this->staffRights->makeAccount($invitee->email, $invitee->firstName, $invitee->lastName, $invitee->languageTag, $password, $this->needBackOffice($roles), $knownId);

        // With users of its own in the back office, the number is another person's among the customers
        if ($this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts()) {
            $this->passwordChanges->forget($accountId);
        }

        return $accountId;
    }

    /**
     * The account in the shop, for a host whose staff sign in to the website with the same account.
     *
     * @return int The customer; 0 where the host keeps its back office apart
     */
    public function linkCustomer(StaffInvitee $invitee, int $accountId): int
    {
        return $this->staffRights->signsInToWebsite($accountId)
            ? ConfigboxInvitationHelper::linkShopAccount($accountId, $invitee->firstName, $invitee->lastName, $invitee->email, $invitee->languageTag)
            : 0;
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function needBackOffice(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($role->opensCbx) {
                return true;
            }
        }

        return false;
    }
}
