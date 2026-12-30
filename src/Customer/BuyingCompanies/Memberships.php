<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Who belongs to which buying company.
 *
 * A buying company is an organization party whose people's works_at rows carry a role (MemberRoles). Its
 * members see each other's quotes and orders. A sales partner's rows carry no role, so its people are nobody's
 * members here.
 *
 * A suspended member is still a member: their row is given with `suspended_at` set. Whoever lets a member do
 * something looks at it (CompanyAdmins::need()), and the places people come in by ask SuspendedAccounts.
 *
 * A person's membership is remembered for the request. Whoever changes a works_at row with a plain statement
 * calls forget().
 */
class Memberships
{
    /** @var array<int, KenedoObject|null> Party id of a person => their membership; null for somebody who has none */
    protected array $ofPeople = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * A person's membership in a buying company: the one marked as the primary, else the oldest.
     *
     * @return KenedoObject|null The works_at row (id, from_party_id, to_party_id - the company's party -, role,
     *                           order_limit_net, order_limit_month_net, agents_allowed, suspended_at ...) with
     *                           company_name; the same object for everybody who asks in this request. null
     *                           for somebody who belongs to no buying company
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getMembership')]
    public function getOf(int $partyId): ?KenedoObject
    {
        if ($partyId === 0) {
            return null;
        }

        if (!\array_key_exists($partyId, $this->ofPeople)) {
            $row = $this->database->getRow(
                "SELECT r.*, c.`display_name` AS `company_name`
                FROM `#__cbx_party_relationship` AS r
                JOIN `#__cbx_party` AS c ON c.`id` = r.`to_party_id`
                WHERE r.`from_party_id` = :person AND r.`relation` = 'works_at' AND r.`role` IS NOT NULL
                AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
                ORDER BY r.`is_primary` DESC, r.`id` LIMIT 1",
                ['person' => $partyId]
            );

            $this->ofPeople[$partyId] = ($row !== null) ? new KenedoObject($row) : null;
        }

        return $this->ofPeople[$partyId];
    }

    /**
     * Makes the next question read the tables again: after a membership changed.
     */
    #[LegacyName('ConfigboxCommerce2Mandate::flushCache')]
    public function forget(): void
    {
        $this->ofPeople = [];
    }

    /**
     * The members of a buying company: its administrators first, then the approvers, then the buyers, each by
     * name. Suspended members are among them.
     *
     * @param int $companyPartyId The company's organization party
     * @return list<KenedoObject> The works_at rows with display_name and email - the party's own address, or for
     *                            somebody with a login the account's
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getMembers')]
    public function getMembers(int $companyPartyId): array
    {
        $rows = $this->database->getRows(
            "SELECT r.*, p.`display_name`, COALESCE(NULLIF(p.`email`, ''),
                (SELECT u.`billing_email` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`
            FROM `#__cbx_party_relationship` AS r
            JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id`
            WHERE r.`to_party_id` = :company AND r.`relation` = 'works_at' AND r.`role` IS NOT NULL
            AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
            ORDER BY FIELD(r.`role`, 'admin', 'approver', 'buyer'), p.`display_name`, r.`id`",
            ['company' => $companyPartyId]
        );

        $members = [];

        foreach ($rows as $row) {
            $members[] = new KenedoObject($row);
        }

        return $members;
    }

    /**
     * The other members of the person's buying company - whose quotes and orders the person sees.
     *
     * @return list<int> Party ids, without the person; empty for somebody who belongs to no buying company
     */
    #[LegacyName('ConfigboxCommerce2Mandate::getColleagueIds')]
    public function getColleagueIds(int $partyId): array
    {
        $companyPartyId = $this->getCompanyPartyId($partyId);

        if ($companyPartyId === null) {
            return [];
        }

        $ids = [];

        foreach (Row::listOf($this->getMembers($companyPartyId)) as $member) {
            if ($member->int('from_party_id') !== $partyId) {
                $ids[] = $member->int('from_party_id');
            }
        }

        return $ids;
    }

    /**
     * @return int|null The organization party of the person's buying company; null for somebody who belongs to
     *                  none
     */
    public function getCompanyPartyId(int $partyId): ?int
    {
        $membership = Row::of($this->getOf($partyId));

        return ($membership !== null) ? $membership->int('to_party_id') : null;
    }
}
