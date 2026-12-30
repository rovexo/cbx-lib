<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoTimeHelper;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\Partners\PartnerMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The records of a company's people (`#__cbx_company_user`, what the back office lists), and their roles.
 *
 * The works_at relationship is what makes a person one of a company's people; the user record is its record.
 */
class CompanyUsers
{
    public function __construct(
        protected Database $database,
        protected Companies $companies,
        protected CompanyMemory $memory,
        protected PartnerMemory $partnerMemory,
        protected Memberships $memberships
    ) {
    }

    /**
     * Records a person as a company's user, approved now. Somebody who has a record already (of a request, or
     * of another company) has it moved to this company; when it was decided first stays.
     * A company that is not there: nothing happens.
     */
    #[LegacyName('ConfigboxCommerce2Company::markUser')]
    public function mark(int $companyId, int $personPartyId): void
    {
        $company = $this->companies->get($companyId);

        if ($company === null) {
            return;
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $isPartner = (($company->company_type ?? null) === CompanyTypes::SALES_PARTNER);
        $name = $company->company_name ?? '';

        $this->database->run(
            "INSERT INTO `#__cbx_company_user` (`party_id`, `company_id`, `status`, `request_type`, `company_name`, `requested_at`, `decided_at`, `created_at`, `updated_at`)
            VALUES (:party, :company, 'approved', :type, :name, :requested, :decided, :created, :updated)
            ON DUPLICATE KEY UPDATE `company_id` = VALUES(`company_id`), `status` = 'approved', `request_type` = VALUES(`request_type`),
                `decided_at` = COALESCE(`decided_at`, VALUES(`decided_at`)), `updated_at` = VALUES(`updated_at`)",
            [
                'party' => $personPartyId,
                'company' => $companyId,
                'type' => $isPartner ? CompanyTypes::SALES_PARTNER : CompanyTypes::DIRECT_CUSTOMER,
                'name' => \is_scalar($name) ? (string) $name : '',
                'requested' => $now,
                'decided' => $now,
                'created' => $now,
                'updated' => $now,
            ]
        );

        $this->memory->forget();
    }

    /**
     * Forgets that a person was a company's user (after their works_at relationship is gone).
     *
     * @param int $companyPartyId The company's organization party
     */
    #[LegacyName('ConfigboxCommerce2Company::unmarkUser')]
    public function unmark(int $personPartyId, int $companyPartyId): void
    {
        $this->database->run(
            'DELETE cu FROM `#__cbx_company_user` AS cu
            JOIN `#__cbx_company` AS c ON c.`id` = cu.`company_id`
            WHERE cu.`party_id` = :person AND c.`party_id` = :company',
            ['person' => $personPartyId, 'company' => $companyPartyId]
        );

        $this->memory->forget();
    }

    /**
     * Brings a company's people in line with its type. In a company that buys for itself everybody has a role:
     * the one who has been there longest administers it (unless somebody does already), the others buy. A sales
     * partner's employees have no role and no order limits - that is how the two are told apart.
     * A company that is not there: nothing happens.
     */
    #[LegacyName('ConfigboxCommerce2Company::applyTypeToUsers')]
    public function applyType(int $companyId): void
    {
        $company = $this->companies->get($companyId);

        if ($company === null) {
            return;
        }

        $partyId = $company->party_id ?? 0;
        $people = ['party' => \is_scalar($partyId) ? (int) $partyId : 0];
        $where = "`to_party_id` = :party AND `relation` = 'works_at'";

        if (($company->company_type ?? null) === CompanyTypes::SALES_PARTNER) {
            $this->database->run('UPDATE `#__cbx_party_relationship` SET `role` = NULL, `order_limit_net` = NULL, `order_limit_month_net` = NULL WHERE ' . $where . ' AND `role` IS NOT NULL', $people);
        } else {
            if ((int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE ' . $where . " AND `role` = 'admin'", $people) === 0) {
                $this->database->run("UPDATE `#__cbx_party_relationship` SET `role` = 'admin' WHERE " . $where . ' ORDER BY `id` LIMIT 1', $people);
            }

            $this->database->run("UPDATE `#__cbx_party_relationship` SET `role` = 'buyer' WHERE " . $where . ' AND `role` IS NULL', $people);
        }

        $this->forgetRolesAndPartners();
    }

    /**
     * What the classes around remember of people's roles and of sales partners is stale now.
     */
    protected function forgetRolesAndPartners(): void
    {
        $this->memberships->forget();
        $this->partnerMemory->forget();
    }
}
