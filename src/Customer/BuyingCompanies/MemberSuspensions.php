<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Agents\Access\AgentAccessMemory;
use Rovexo\CbxCore\Customer\Companies\Companies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Suspends a member of a company, and lifts the suspension.
 *
 * A suspended person cannot sign in any more, a session they have ends with their next step in the shop, and
 * their API keys and AI agent connections are refused (SuspendedAccounts) - until an administrator of the
 * company, or the store, reactivates them. Nothing is deleted.
 *
 * Not oneself, and never the company's last active administrator.
 *
 * The store's observers and webhooks are told (member.changed, with what changed).
 */
class MemberSuspensions
{
    public function __construct(
        protected Database $database,
        protected Memberships $memberships,
        protected CompanyAdmins $admins,
        protected MemberEvents $events,
        protected AgentAccessMemory $agentMemory,
        protected Companies $companies
    ) {
    }

    /**
     * An administrator suspends a colleague. Somebody who is suspended already stays as they are.
     *
     * @param int $actorPartyId Who does this: has to be an active administrator of the company
     * @throws KenedoValidationException When the actor is no active administrator, when the person is no
     *                                   member of the actor's company, when it is the actor themselves, and
     *                                   when the person is the company's only active administrator
     */
    #[LegacyName('ConfigboxCommerce2Mandate::suspendMember')]
    public function suspend(int $actorPartyId, int $memberPartyId): void
    {
        $member = $this->needColleague($actorPartyId, $memberPartyId);

        if ($memberPartyId === $actorPartyId) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_YOURSELF', 'You cannot do this to your own account.'));
        }

        if (!empty($member->raw('suspended_at'))) {
            return;
        }

        if ($member->raw('role') === MemberRoles::ADMIN && $this->admins->countActive($member->int('to_party_id')) < 2) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_LAST_ADMIN_SUSPEND', 'A company account needs at least one active administrator - this one cannot be suspended.'));
        }

        $this->setOn($member->int('id'), true, $actorPartyId);

        KLog::log('Party ' . $actorPartyId . ' suspended party ' . $memberPartyId . ' at company party ' . $member->int('to_party_id') . '.', 'info');
    }

    /**
     * An administrator lifts a colleague's suspension. Somebody who is not suspended stays as they are.
     *
     * @param int $actorPartyId Who does this: has to be an active administrator of the company
     * @throws KenedoValidationException When the actor is no active administrator, and when the person is no
     *                                   member of the actor's company
     */
    #[LegacyName('ConfigboxCommerce2Mandate::reactivateMember')]
    public function reactivate(int $actorPartyId, int $memberPartyId): void
    {
        $member = $this->needColleague($actorPartyId, $memberPartyId);

        if (empty($member->raw('suspended_at'))) {
            return;
        }

        $this->setOn($member->int('id'), false, $actorPartyId);

        KLog::log('Party ' . $actorPartyId . ' reactivated party ' . $memberPartyId . ' at company party ' . $member->int('to_party_id') . '.', 'info');
    }

    /**
     * The store lifts a suspension (the company record's list of employees).
     *
     * @param int $companyId The company's record (`#__cbx_company`)
     * @param int $staffUserId The back-office user, for the log
     * @throws KenedoValidationException When the company is not there, or the person is no member of it with
     *                                   a role
     */
    #[LegacyName('ConfigboxCommerce2Mandate::liftSuspensionByStaff')]
    public function liftByStaff(int $companyId, int $memberPartyId, int $staffUserId): void
    {
        $company = Row::of($this->companies->get($companyId));
        $member = Row::of($this->memberships->getOf($memberPartyId));

        if ($company === null || $member === null || $member->int('to_party_id') !== $company->int('party_id')) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF', 'That person does not belong to this company.'));
        }

        if (!empty($member->raw('suspended_at'))) {
            $this->setOn($member->int('id'), false, 0);

            KLog::log('Back-office user ' . $staffUserId . ' lifted the suspension of party ' . $memberPartyId . ' at company ' . $company->int('id') . ' ("' . $company->string('company_name') . '").', 'info');
        }
    }

    /**
     * Writes a suspension onto a works_at row, or lifts it. Checks nothing: who may do it is the caller's to
     * decide (the methods above; for a sales partner's employee, Customer\Partners).
     *
     * @param int $relationshipId The works_at row (`#__cbx_party_relationship`)
     * @param int $actorPartyId Who does it; 0: the store
     */
    #[LegacyName('ConfigboxCommerce2Mandate::setSuspension')]
    public function setOn(int $relationshipId, bool $suspended, int $actorPartyId): void
    {
        $before = $this->events->getPicture($relationshipId);
        $now = $this->getNow();

        // Lifting it writes NULL
        $this->database->run(
            'UPDATE `#__cbx_party_relationship` SET `suspended_at` = :at, `suspended_by_party_id` = :by, `updated_at` = :now WHERE `id` = :id',
            [
                'at' => $suspended ? $now : null,
                'by' => ($suspended && $actorPartyId !== 0) ? $actorPartyId : null,
                'now' => $now,
                'id' => $relationshipId,
            ]
        );

        $this->memberships->forget();
        $this->agentMemory->forget();

        $this->events->tellChanged($before, $relationshipId, $actorPartyId);
    }

    /**
     * @return Row The membership of a colleague of the actor
     * @throws KenedoValidationException When the actor is no active administrator, and when the person is no
     *                                   member of the actor's company
     */
    protected function needColleague(int $actorPartyId, int $memberPartyId): Row
    {
        $company = Row::of($this->admins->need($actorPartyId)) ?? new Row([]);
        $member = Row::of($this->memberships->getOf($memberPartyId));

        if ($member === null || $member->int('to_party_id') !== $company->int('to_party_id')) {
            throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
        }

        return $member;
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
