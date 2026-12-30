<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use ConfigboxCommerce2ManagerScope;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeMemory;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;

/**
 * What the approvals ask about regional sales managers: whether the person of the request is one, what the
 * store lets them do, and which requests and sales partners are theirs.
 *
 * It asks the services of the scope (Store\BackOffice\ManagerScope). A store replaces this class with
 * `CbxCustom\Sales\Approvals\RegionalManagers`.
 */
class RegionalManagers
{
    public function __construct(
        protected ManagerIdentity $identity,
        protected VisibleIds $visible,
        protected ScopeMemory $memory
    ) {
    }

    /**
     * @return bool Whether the person of the request sees and decides their own sales partners only
     */
    public function isRestricted(): bool
    {
        return $this->identity->isRestricted();
    }

    /**
     * @return array<array-key, mixed> The ids of the account requests the manager sees
     */
    public function getRequestIds(): array
    {
        return $this->visible->getRequestIds();
    }

    /**
     * @return array<array-key, mixed> The ids of the sales partners the manager looks after
     */
    public function getPartnerIds(): array
    {
        return $this->visible->getPartnerIds();
    }

    /**
     * The narrowing follows the account a request decides as (it reads the back-office user otherwise).
     *
     * @param int|string|null $accountId Null: whoever is signed in again
     */
    public function actAs(int|string|null $accountId): void
    {
        // Handed on as it came: the scope takes a whole number (also as a text) for the account, and anything
        // else for somebody who is no account, who sees nothing (ScopeActor).
        // The account is named through the old class's public property, which test code and stores set as well
        // (a property cannot forward; ScopeActor reads it)
        ConfigboxCommerce2ManagerScope::$actingUserId = $accountId;
        $this->memory->forget();
    }
}
