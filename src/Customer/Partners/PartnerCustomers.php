<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Rovexo\CbxCore\Customer\Parties\PartyMemberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The customers a sales partner keeps: parties without a login whose `owner_agent_party_id` names the company,
 * so every colleague sees the same customers and the same documents.
 */
class PartnerCustomers
{
    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartyMemberships $memberships
    ) {
    }

    /**
     * Customers belong to the company, not to the person who entered them. Whatever one of its people kept
     * under their own name (from before the company was approved, or before they joined it) becomes the
     * company's - so the whole list is in one place, for every colleague and on the company's record, and stays
     * when the person leaves. A paused company adopts nothing.
     *
     * @return int How many customers changed hands
     */
    #[LegacyName('ConfigboxCommerce2Partner::adoptCustomers')]
    public function adopt(int $companyId): int
    {
        $partner = Row::of($this->partners->get($companyId));

        if ($partner === null || $partner->raw('status') !== Partners::STATUS_APPROVED) {
            return 0;
        }

        $memberIds = $this->memberships->getMemberIds($partner->int('party_id'));

        if ($memberIds === []) {
            return 0;
        }

        return $this->database->run(
            'UPDATE `#__cbx_party` SET `owner_agent_party_id` = :company WHERE `owner_agent_party_id` IN (:members)',
            ['company' => $partner->int('party_id'), 'members' => $memberIds]
        );
    }
}
