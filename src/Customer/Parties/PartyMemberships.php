<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Parties;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which organizations a person works at and which people an organization has (`#__cbx_party_relationship`,
 * relation works_at, as long as it is valid).
 */
class PartyMemberships
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<int> The organizations a person belongs to, the primary one first
     */
    #[LegacyName('ConfigboxCommerce2Party::getOrganizationIds')]
    public function getOrganizationIds(int $partyId): array
    {
        if ($partyId === 0) {
            return [];
        }

        return array_map('intval', $this->database->getColumn(
            "SELECT `to_party_id` FROM `#__cbx_party_relationship`
            WHERE `from_party_id` = :party AND `relation` = 'works_at'
            AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())
            ORDER BY `is_primary` DESC, `id`",
            ['party' => $partyId]
        ));
    }

    /**
     * @return list<int> The people of an organization
     */
    #[LegacyName('ConfigboxCommerce2Party::getMemberIds')]
    public function getMemberIds(int $organizationPartyId): array
    {
        return array_map('intval', $this->database->getColumn(
            "SELECT `from_party_id` FROM `#__cbx_party_relationship`
            WHERE `to_party_id` = :organization AND `relation` = 'works_at'
            AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())",
            ['organization' => $organizationPartyId]
        ));
    }

    /**
     * Every party a person may act as when it comes to owning customers and documents: itself and the
     * organizations it works at. One list, so that "is this my customer" and "is this my quote" cannot disagree
     * about who "me" is.
     *
     * @return list<int> The person first; none for no party
     */
    #[LegacyName('ConfigboxCommerce2Party::getActingPartyIds')]
    public function getActingPartyIds(int $partyId): array
    {
        if ($partyId === 0) {
            return [];
        }

        return array_values(array_unique(array_merge([$partyId], $this->getOrganizationIds($partyId))));
    }
}
