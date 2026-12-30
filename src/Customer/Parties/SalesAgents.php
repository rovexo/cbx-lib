<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;

/**
 * Who acts as a sales agent - adds customers, picks one and raises documents for them: the people of an
 * approved sales partner, and the store's own staff.
 *
 * Owning a customer does not make an agent.
 */
class SalesAgents
{
    public function __construct(
        protected Parties $parties,
        protected QuotePricingPermissions $quotePricing,
        protected Partners $partners,
        protected StoreDeciders $storeDeciders
    ) {
    }

    #[LegacyName('ConfigboxCommerce2Party::isAgent')]
    public function isAgent(int $partyId): bool
    {
        if ($partyId === 0) {
            return false;
        }

        if ($this->approvedPartnerOf($partyId) !== null) {
            return true;
        }

        return $this->isStaff($partyId);
    }

    /**
     * Whether a party is one of the store's staff on the storefront: its account decides the store's approvals
     * or prices quotes. Staff may raise documents for customers they keep, like a sales partner's people.
     */
    #[LegacyName('ConfigboxCommerce2Party::isStaffParty')]
    public function isStaff(int $partyId): bool
    {
        $accountId = $this->parties->getAccountId($partyId);

        if ($accountId === 0) {
            return false;
        }

        return $this->decidesStoreApprovals((string) $accountId) || $this->quotePricing->mayPrice((string) $accountId);
    }

    /**
     * The party that owns a customer an agent creates: the agent's sales company when it has an approved one
     * (colleagues share the customer then), otherwise the agent.
     */
    #[LegacyName('ConfigboxCommerce2Party::getOwnerPartyIdForAgent')]
    public function getOwnerPartyId(int $agentPartyId): int
    {
        $partner = $this->approvedPartnerOf($agentPartyId);

        if ($partner === null) {
            return $agentPartyId;
        }

        $partyId = $partner->party_id ?? 0;

        return is_numeric($partyId) ? (int) $partyId : 0;
    }

    /**
     * @return object|null The row of the approved sales partner a party belongs to; null for none
     */
    protected function approvedPartnerOf(int $partyId): ?object
    {
        return $this->partners->getApprovedOfParty($partyId);
    }

    /**
     * @param string $accountId The host's id of a website account
     */
    protected function decidesStoreApprovals(string $accountId): bool
    {
        return $this->storeDeciders->mayDecide($accountId);
    }
}
