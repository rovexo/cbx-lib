<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Actor;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Access\RegionalLimit;
use Rovexo\CbxCore\Customer\AccountSecurity\StaffAccounts;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * Who may reset whose sign-in. Only a person signed in: no key, no assistant. Nobody resets themselves, a full
 * administrator is reset by another one, staff by whoever may change their account in the host, everybody else by people
 * with Customers on Manage.
 */
class ResetRights
{
    public const PERMISSION = 'customers:manage';

    public function __construct(
        protected StaffRights $staffRights,
        protected StaffAccounts $staff,
        protected AccessCheck $access,
        protected CurrentActor $actor,
        protected HostUsers $hostUsers,
        protected BackOfficeUsers $backOfficeUsers,
        protected RegionalLimit $regionalLimit,
    ) {
    }

    /**
     * Whether whoever is signed in may reset an account. Which records they get to is up to the page: a regional sales
     * manager gets to their partners' people only.
     */
    public function mayReset(int|string $accountId): bool
    {
        $actor = $this->actor->get();

        if ($actor->kind !== Actor::PERSON || $actor->viaAssistant) {
            return false;
        }

        return $this->isAllowed($actor->accountId, $accountId);
    }

    /**
     * The same for a page about the people who work for the store: a customer is reset on their own record.
     */
    public function mayResetStaff(int|string $accountId): bool
    {
        return $this->isStaff($accountId) && $this->mayReset($accountId);
    }

    /**
     * Who is asked for help. For a customer not a regional sales manager, who gets to their partners' people only.
     *
     * @return list<StaffPerson>
     */
    public function getHelpers(int|string $accountId): array
    {
        $isStaff = $this->isStaff($accountId);
        $helpers = [];

        foreach ($this->staffRights->listPeople() as $person) {
            if ($person->isBlocked || $person->email === '' || !$this->isAllowed($person->id, $accountId)) {
                continue;
            }

            if ($isStaff || !$this->regionalLimit->appliesTo($person->id)) {
                $helpers[] = $person;
            }
        }

        return $helpers;
    }

    public function isStaff(int|string $accountId): bool
    {
        // A back office with accounts of its own (Magento): the numbers of customers mean something else there
        return $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts()
            && ($this->staffRights->isFullAdministrator((int) $accountId) || $this->staff->isStaff($accountId));
    }

    protected function isAllowed(int $byId, int|string $accountId): bool
    {
        if ($byId === 0 || empty($accountId)) {
            return false;
        }

        if ((string) $byId === (string) $accountId && $this->backOfficeUsers->backOfficeUsersAreStorefrontAccounts()) {
            return false;
        }

        if (!$this->isStaff($accountId)) {
            return $this->access->mayAccount($byId, self::PERMISSION);
        }

        if ($this->staffRights->isFullAdministrator((int) $accountId)) {
            return $this->staffRights->isFullAdministrator($byId);
        }

        return $this->staffRights->mayChangeAccount($byId, (int) $accountId);
    }

    /**
     * The name an account shows, for pages and mails.
     */
    public function getName(int|string $accountId): string
    {
        return \trim($this->hostUsers->getUserFullName((int) $accountId));
    }
}
