<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use Rovexo\CbxCore\Customer\Parties\PartyMemberships;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Sales partners: external sales companies that quote and order for customers of their own.
 *
 * A sales partner is a COMPANY the store keeps: an organization party plus one row of `#__cbx_company`
 * (`company_type` sales_partner) with everything the store agreed with it - prices, conditions, commission,
 * territories, its partner code. Nobody applies for a company and nobody approves one; the store's staff add
 * and edit them. A company is active (status `approved`) or `suspended`.
 *
 * Its people are person parties with a login, tied to the company's party by a `works_at` relationship
 * (PartnerPeople), each with a row of `#__cbx_company_user` (PartnerEmployees).
 *
 * The partner of a party is remembered for the request. Whoever changes who belongs where, or a company's
 * record, with a plain statement calls PartnerMemory::forget().
 */
class Partners
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SUSPENDED = 'suspended';

    /** @var array<int, KenedoObject|null> Party id => the row of the party's sales partner (any status); null for none */
    protected array $ofParties = [];

    public function __construct(
        protected Database $database,
        protected PartnerProgram $program,
        protected PartyMemberships $memberships
    ) {
    }

    /**
     * A company by its id, as the sales partner screens read it - of either type.
     *
     * @return KenedoObject|null The row of #__cbx_company with `company_tax_id`, `contact_name` and the regional
     *                           sales manager's `manager_name`, `manager_email`, `manager_phone` added
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPartner')]
    public function get(int $companyId): ?KenedoObject
    {
        $row = $this->database->getRow(
            "SELECT sp.*, sp.`tax_id` AS `company_tax_id`,
                TRIM(CONCAT(COALESCE(sp.`contact_first_name`, ''), ' ', COALESCE(sp.`contact_last_name`, ''))) AS `contact_name`,
                m.`display_name` AS `manager_name`, m.`email` AS `manager_email`, m.`phone` AS `manager_phone`
            FROM `#__cbx_company` AS sp
            LEFT JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`
            WHERE sp.`id` = :id",
            ['id' => $companyId]
        );

        return ($row !== null) ? new KenedoObject($row) : null;
    }

    /**
     * The sales partner a party belongs to - whatever its status. The party may be the organization itself or
     * one of its people. A store that does not work with sales partners has none - whatever its tables hold.
     *
     * @return KenedoObject|null The row of #__cbx_company; the same object for everybody who asks in this request
     */
    #[LegacyName('ConfigboxCommerce2Partner::getPartnerForParty')]
    public function getOfParty(int $partyId): ?KenedoObject
    {
        if ($partyId === 0 || !$this->program->isEnabled()) {
            return null;
        }

        if (!\array_key_exists($partyId, $this->ofParties)) {
            // An active company first: somebody who works at two is an agent if either is active
            $row = $this->database->getRow(
                "SELECT sp.*
                FROM `#__cbx_company` AS sp
                WHERE sp.`party_id` IN (:parties) AND sp.`company_type` = 'sales_partner'
                ORDER BY (sp.`status` = 'approved') DESC, sp.`id`
                LIMIT 1",
                ['parties' => $this->memberships->getActingPartyIds($partyId)]
            );

            $this->ofParties[$partyId] = ($row !== null) ? new KenedoObject($row) : null;
        }

        return $this->ofParties[$partyId];
    }

    /**
     * @return KenedoObject|null The party's sales partner, only when the store approved it
     */
    #[LegacyName('ConfigboxCommerce2Partner::getApprovedPartnerForParty')]
    public function getApprovedOfParty(int $partyId): ?KenedoObject
    {
        $partner = $this->getOfParty($partyId);

        return ($partner !== null && ($partner->status ?? null) === self::STATUS_APPROVED) ? $partner : null;
    }

    /**
     * Makes the next question read the tables again. PartnerMemory::forget() calls this, and forgets what
     * follows from a partner elsewhere as well: call that one.
     */
    public function forget(): void
    {
        $this->ofParties = [];
    }
}
