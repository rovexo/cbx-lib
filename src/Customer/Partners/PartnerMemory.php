<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Rovexo\CbxCore\Customer\Companies\CompanyMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeMemory;

/**
 * Makes the request forget what it read about sales partners and their people: after anything that changes a
 * company, who belongs to it, or a request for an account.
 *
 * The services here forget for themselves after what they store. Call forget() after a plain statement on
 * `#__cbx_company`, `#__cbx_company_user` or the works_at rows of `#__cbx_party_relationship`.
 */
class PartnerMemory
{
    public function __construct(
        protected CompanyMemory $companies,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerTeamRoles $teamRoles,
        protected ScopeMemory $scopeMemory
    ) {
    }

    /**
     * Forgets the companies, which partners a regional sales manager sees, the partner of every party, the
     * record of every person and the partners' teams.
     */
    #[LegacyName('ConfigboxCommerce2Partner::flushCache')]
    public function forget(): void
    {
        $this->companies->forget();
        // Which partners a regional sales manager sees follows what was just written
        $this->forgetManagerScope();
        $this->partners->forget();
        $this->employees->forget();
        $this->forgetTeams();
    }

    /**
     * A company's customer group reaches its people the moment they are looked up. Nothing is copied onto the
     * customer records, so there is nothing to apply; what is left to do after a change is to forget what this
     * request already looked up about companies.
     */
    #[LegacyName('ConfigboxCommerce2Partner::applyCustomerGroup')]
    public function forgetCustomerGroups(): void
    {
        $this->companies->forget();
    }

    protected function forgetManagerScope(): void
    {
        $this->scopeMemory->forget();
    }

    protected function forgetTeams(): void
    {
        $this->teamRoles->forget();
    }
}
