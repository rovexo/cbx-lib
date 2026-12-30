<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxApiRepresentation;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\ResourceChanges;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberSuspensions;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Changes to a person of a sales partner's team: their role, and whether they are suspended. The rules are the
 * same for the supervisor's tab (PartnerSupervisors asks who may) and the back office (the store may).
 *
 * A partner that has an active supervisor keeps one: the last one is neither made an employee nor suspended.
 */
class PartnerTeamChanges
{
    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerTeamRoles $roles,
        protected MemberSuspensions $memberSuspensions,
        protected WebhookEmitter $webhooks,
        protected ResourceChanges $resourceChanges
    ) {
    }

    /**
     * Gives a colleague a role. Tells the webhooks (`member.changed`) when it changed.
     *
     * @param string $role employee | supervisor
     * @param int $actorPartyId For the webhook's byPartyId (0: the store)
     * @throws KenedoValidationException When the company is no sales partner, the role is none, the person does
     *                                   not work there, or the partner would be left without an active supervisor
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::setRole')]
    public function setRole(int $partnerId, int $memberPartyId, string $role, int $actorPartyId = 0): void
    {
        $partner = $this->partners->get($partnerId);

        if ($partner === null || ($partner->company_type ?? null) !== CompanyTypes::SALES_PARTNER) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_PARTNER', 'That company is no sales partner.'));
        }

        if (!$this->roles->isRole($role)) {
            throw $this->fieldIssue('colleague_role', KText::_('PARTNER_TEAM_ROLE_INVALID', 'Please choose a role: employee or supervisor.'));
        }

        $relation = $this->roles->needRelationIn($partner, $memberPartyId);

        if ($role !== PartnerTeamRoles::SUPERVISOR && $this->roles->isLastSupervisor($partner, $relation)) {
            throw $this->fieldIssue('colleague_role', KText::_('PARTNER_TEAM_LAST_SUPERVISOR', 'Your company needs at least one supervisor. Make somebody else supervisor first.'));
        }

        $stored = ($role === PartnerTeamRoles::SUPERVISOR) ? PartnerTeamRoles::SUPERVISOR : null;
        $relationId = (int) Row::of($relation)?->int('id');

        if ((string) Row::of($relation)?->string('partner_role') === (string) $stored) {
            return;
        }

        $before = $this->describeMember($relationId);

        // Spelled out: the employee's role is NULL
        $this->database->run(
            'UPDATE `#__cbx_party_relationship` SET `partner_role` = :role, `updated_at` = :now WHERE `id` = :id',
            ['role' => $stored, 'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'id' => $relationId]
        );

        $this->roles->forget();

        $this->tellOfChange($relationId, $before, $actorPartyId);

        KLog::log('Party ' . $memberPartyId . ' is ' . $role . ' at sales partner ' . (int) Row::of($partner)?->int('id') . ' now (changed by ' . (($actorPartyId !== 0) ? 'party ' . $actorPartyId : 'the store') . ').', 'info');
    }

    /**
     * Suspends a colleague or lifts it: signed out, no sign-in, API keys and AI agents refused, until
     * reactivated. Nothing is deleted.
     *
     * @param int $actorPartyId 0: the store
     * @throws KenedoValidationException When there is no such partner, the person does not work there, or it is
     *                                   the partner's last active supervisor
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::setSuspended')]
    public function setSuspended(int $partnerId, int $memberPartyId, bool $suspended, int $actorPartyId = 0): void
    {
        $partner = $this->partners->get($partnerId);

        if ($partner === null) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_PARTNER', 'That company is no sales partner.'));
        }

        $relation = $this->roles->needRelationIn($partner, $memberPartyId);

        if ($suspended === !empty($relation->suspended_at)) {
            return;
        }

        if ($suspended && $this->roles->isLastSupervisor($partner, $relation)) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_LAST_SUPERVISOR_SUSPEND', 'Your company needs at least one active supervisor - this one cannot be suspended.'));
        }

        $this->storeSuspension($relation, $suspended, $actorPartyId);
        $this->roles->forget();

        KLog::log('Party ' . $memberPartyId . ' at sales partner ' . (int) Row::of($partner)?->int('id') . ' was ' . ($suspended ? 'suspended' : 'reactivated') . ' by ' . (($actorPartyId !== 0) ? 'party ' . $actorPartyId : 'the store') . '.', 'info');
    }

    /**
     * A refusal that names the form's field.
     */
    public function fieldIssue(string $field, string $message): KenedoValidationException
    {
        return new KenedoValidationException($message, [['field' => $field, 'label' => $field, 'message' => $message]]);
    }

    /**
     * @return array<array-key, mixed>|null A member as the API shows them, to tell what changed; null when there is none
     */
    protected function describeMember(int $relationId): ?array
    {
        $member = ConfigboxApiRepresentation::get('member', $relationId);

        return \is_array($member) ? $member : null;
    }

    /**
     * Tells the webhooks what changed about a member (member.changed) - nothing when nothing did.
     *
     * @param array<array-key, mixed>|null $before The member as they were
     */
    protected function tellOfChange(int $relationId, ?array $before, int $actorPartyId): void
    {
        $changes = $this->resourceChanges->diff($before, $this->describeMember($relationId));

        if ($changes) {
            $this->webhooks->emit(WebhookEvents::MEMBER_CHANGED, $relationId, $changes, ['byPartyId' => $actorPartyId]);
        }
    }

    /**
     * Writes the suspension to the relationship, signs the person out and tells the webhooks - the same as
     * for a member of a company that buys for itself.
     */
    protected function storeSuspension(object $relation, bool $suspended, int $actorPartyId): void
    {
        $this->memberSuspensions->setOn((int) Row::of($relation)?->int('id'), $suspended, $actorPartyId);
    }
}
