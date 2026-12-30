<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where a person stands with the sales partner accounts, for the pages and tools that talk to them.
 */
class PartnerStates
{
    /** Never asked (or the store works without sales partners, or what waits is a request for a company account) */
    public const NONE = 'none';

    public function __construct(
        protected PartnerProgram $program,
        protected Partners $partners,
        protected PartnerEmployees $employees
    ) {
    }

    /**
     * @return string none (never asked), pending (asked, the store has not decided), rejected (the store
     *                declined), approved (works for an active sales partner) or suspended (works for a sales
     *                partner the store paused)
     */
    #[LegacyName('ConfigboxCommerce2Partner::getStateForParty')]
    public function getOfPerson(int $personPartyId): string
    {
        if (!$this->program->isEnabled()) {
            return self::NONE;
        }

        $partner = $this->partners->getOfParty($personPartyId);

        if ($partner !== null) {
            return (($partner->status ?? null) === Partners::STATUS_APPROVED) ? Partners::STATUS_APPROVED : Partners::STATUS_SUSPENDED;
        }

        $employee = $this->employees->getOfPerson($personPartyId);

        // A request for a company account to buy with is not a request for a sales partner account - the
        // partner pages do not speak of it
        if ($employee === null || $this->employees->isCompanyRequest($employee)) {
            return self::NONE;
        }

        $status = $employee->status ?? null;

        return ($status === Partners::STATUS_PENDING || $status === Partners::STATUS_REJECTED) ? $status : self::NONE;
    }
}
