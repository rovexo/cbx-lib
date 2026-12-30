<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KenedoTimeHelper;
use Rovexo\CbxCore\Customer\Companies\CompanyUsers;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Makes somebody a member of a buying company: the works_at row with the role and the limits, and the
 * person's record among the company's users (what the back office lists).
 *
 * Whether the person may join, and whether the role and the limits are valid, is the caller's to check
 * (MemberMandates, NewBuyingCompanies). Memberships::forget() is the caller's as well.
 */
class NewMemberships
{
    public function __construct(protected Database $database, protected CompanyUsers $companyUsers)
    {
    }

    /**
     * @param int $companyPartyId The company's organization party
     * @param float|null $limit What the member may order per order, net; null for no limit
     * @param float|null $monthLimit What the member may order per calendar month, net; null for no limit
     * @param bool $agentsAllowed Whether the member may set up AI agents
     */
    public function add(int $personPartyId, int $companyPartyId, string $role, ?float $limit, ?float $monthLimit, bool $agentsAllowed = true): void
    {
        $now = $this->getNow();

        $this->database->insert(
            "INSERT INTO `#__cbx_party_relationship` (`from_party_id`, `to_party_id`, `relation`, `is_primary`, `role`, `order_limit_net`, `order_limit_month_net`, `agents_allowed`, `created_at`, `updated_at`)
            VALUES (:person, :company, 'works_at', '1', :role, :limitNet, :monthNet, :allowed, :created, :updated)",
            [
                'person' => $personPartyId,
                'company' => $companyPartyId,
                'role' => $role,
                'limitNet' => $limit,
                'monthNet' => $monthLimit,
                'allowed' => $agentsAllowed ? 1 : 0,
                'created' => $now,
                'updated' => $now,
            ]
        );

        $companyId = (int) $this->database->getValue('SELECT `id` FROM `#__cbx_company` WHERE `party_id` = :party', ['party' => $companyPartyId]);

        if ($companyId !== 0) {
            $this->companyUsers->mark($companyId, $personPartyId);
        }
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
