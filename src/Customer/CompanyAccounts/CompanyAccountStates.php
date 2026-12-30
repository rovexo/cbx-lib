<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where a person stands with a company account.
 */
class CompanyAccountStates
{
    /** Belongs to a company that buys for itself */
    public const MEMBER = 'member';

    /** Works for a sales partner - company accounts are not for them */
    public const PARTNER = 'partner';

    /** Asked for a company account, the store has not decided */
    public const PENDING = 'pending';

    /** The store declined */
    public const REJECTED = 'rejected';

    /** None of it */
    public const NONE = 'none';

    public function __construct(protected Partners $partners, protected CompanyAccountRequests $requests, protected Memberships $memberships)
    {
    }

    /**
     * @return string member | partner | pending | rejected | none
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getStateForParty')]
    public function getOfPerson(int $personPartyId): string
    {
        if ($personPartyId === 0) {
            return self::NONE;
        }

        if ($this->isMember($personPartyId)) {
            return self::MEMBER;
        }

        if ($this->partners->getOfParty($personPartyId) !== null) {
            return self::PARTNER;
        }

        $request = $this->requests->getOfPerson($personPartyId);
        $status = ($request === null) ? null : ($request->status ?? null);

        return ($status === self::PENDING || $status === self::REJECTED) ? $status : self::NONE;
    }

    /**
     * @return bool Whether the person belongs to a company that buys for itself
     */
    protected function isMember(int $personPartyId): bool
    {
        return $this->memberships->getOf($personPartyId) !== null;
    }
}
