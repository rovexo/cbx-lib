<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The roles in a sales partner's team: a person of a sales partner is an employee (the default) or a supervisor.
 *
 * The role sits on the person's `works_at` relationship to the partner, in `partner_role` (`supervisor`, or NULL
 * for an employee) - not in `role`, because `role IS NOT NULL` marks the member of a company that buys for itself
 * everywhere else. The suspension (`suspended_at`) sits on the same row. Only the store makes the first
 * supervisor; a partner that has an active supervisor always keeps one.
 *
 * A person's relationship is remembered for the request: forget() after anything that changes a role, a
 * suspension or who works for a partner (PartnerMemory::forget() calls it).
 */
class PartnerTeamRoles
{
    public const EMPLOYEE = 'employee';

    public const SUPERVISOR = 'supervisor';

    /** The columns of a relationship that are numbers, as the table has them */
    protected const NUMBERS = ['id', 'from_party_id', 'to_party_id', 'agents_allowed', 'suspended_by_party_id', 'partner_id'];

    /** @var array<int, KenedoObject|null> Party id of a person => the row to their sales partner; null without one */
    protected array $relations = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<string, string> role => label
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getRoles')]
    public function getLabels(): array
    {
        return [
            self::EMPLOYEE => KText::_('PARTNER_TEAM_ROLE_EMPLOYEE', 'Employee'),
            self::SUPERVISOR => KText::_('PARTNER_TEAM_ROLE_SUPERVISOR', 'Supervisor'),
        ];
    }

    /**
     * @return bool Whether a word names a role
     */
    public function isRole(string $role): bool
    {
        return $role === self::EMPLOYEE || $role === self::SUPERVISOR;
    }

    /**
     * The person's `works_at` row to their sales partner: the relationship's columns and `partner_id`, the
     * partner's company. An approved partner comes before one that is not.
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getRelation')]
    public function getRelation(int $personPartyId): ?KenedoObject
    {
        if ($personPartyId === 0) {
            return null;
        }

        if (!\array_key_exists($personPartyId, $this->relations)) {
            $row = $this->database->getRow(
                "SELECT r.*, c.`id` AS `partner_id`
                FROM `#__cbx_party_relationship` AS r
                JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` AND c.`company_type` = 'sales_partner'
                WHERE r.`from_party_id` = :person AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
                ORDER BY (c.`status` = 'approved') DESC, r.`id` LIMIT 1",
                ['person' => $personPartyId]
            );

            $this->relations[$personPartyId] = ($row === null) ? null : $this->toRelation($row);
        }

        return $this->relations[$personPartyId];
    }

    /**
     * @return string supervisor | employee | '' for somebody who is no sales partner's person
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::getRole')]
    public function getOfPerson(int $personPartyId): string
    {
        // Asked for every person a list of quotes or orders is shown to: read without a wrapper
        $relation = $this->getRelation($personPartyId);

        if ($relation === null) {
            return '';
        }

        return (($relation->partner_role ?? null) === self::SUPERVISOR) ? self::SUPERVISOR : self::EMPLOYEE;
    }

    /**
     * @return bool Whether the person is an ACTIVE supervisor (a suspended one cannot sign in, and acts for nobody)
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::isSupervisor')]
    public function isSupervisor(int $personPartyId): bool
    {
        $relation = $this->getRelation($personPartyId);

        return $relation !== null && ($relation->partner_role ?? null) === self::SUPERVISOR && empty($relation->suspended_at);
    }

    /**
     * @return bool Whether the person is a supervisor who is suspended: the sign-in keeps them out, and what asks
     *              here (who sees every document, who may work on a quote) refuses them as well
     */
    public function isSuspendedSupervisor(int $personPartyId): bool
    {
        $relation = $this->getRelation($personPartyId);

        return $relation !== null && ($relation->partner_role ?? null) === self::SUPERVISOR && !empty($relation->suspended_at);
    }

    /**
     * @param int $partnerPartyId The partner's organization party
     * @param int $exceptPartyId Not counting this person
     * @return int The ACTIVE supervisors
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::countActiveSupervisors')]
    public function countActiveSupervisors(int $partnerPartyId, int $exceptPartyId = 0): int
    {
        return (int) $this->database->getValue(
            "SELECT COUNT(*) FROM `#__cbx_party_relationship`
            WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `partner_role` = 'supervisor' AND `suspended_at` IS NULL
            AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != :except",
            ['company' => $partnerPartyId, 'except' => $exceptPartyId]
        );
    }

    /**
     * @return int The first active supervisor of a partner who is not this person; 0 when there is none
     */
    public function getOtherActiveSupervisor(int $partnerPartyId, int $exceptPartyId): int
    {
        return (int) $this->database->getValue(
            "SELECT `from_party_id` FROM `#__cbx_party_relationship`
            WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `partner_role` = 'supervisor' AND `suspended_at` IS NULL
            AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != :member ORDER BY `id` LIMIT 1",
            ['company' => $partnerPartyId, 'member' => $exceptPartyId]
        );
    }

    /**
     * The relationship of a colleague in this partner, read anew - or a refusal.
     *
     * @param object $partner The partner's company row
     * @throws KenedoValidationException When the person does not work for this partner
     */
    public function needRelationIn(object $partner, int $memberPartyId): KenedoObject
    {
        $this->forget();
        $relation = $this->getRelation($memberPartyId);

        if ($relation === null || (int) Row::of($relation)?->int('partner_id') !== (int) Row::of($partner)?->int('id')) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_COLLEAGUE', 'That person does not work for your company.'));
        }

        return $relation;
    }

    /**
     * Whether taking this person's supervision away would leave a partner that has an active supervisor
     * without one.
     *
     * @param object $partner The partner's company row
     * @param object $relation The person's relationship (getRelation())
     */
    public function isLastSupervisor(object $partner, object $relation): bool
    {
        $row = Row::of($relation);

        return $row !== null && $row->string('partner_role') === self::SUPERVISOR && empty($row->raw('suspended_at'))
            && $this->countActiveSupervisors((int) Row::of($partner)?->int('party_id'), $row->int('from_party_id')) === 0;
    }

    /**
     * Makes the next question read the table again.
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::flushCache')]
    public function forget(): void
    {
        $this->relations = [];
    }

    /**
     * @param array<string, string|null> $row
     */
    protected function toRelation(array $row): KenedoObject
    {
        $relation = new KenedoObject();

        foreach ($row as $column => $value) {
            $relation->{$column} = ($value !== null && \in_array($column, static::NUMBERS, true)) ? (int) $value : $value;
        }

        return $relation;
    }
}
