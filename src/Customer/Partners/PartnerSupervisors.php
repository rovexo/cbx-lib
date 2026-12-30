<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoObject;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What a supervisor of a sales partner does about their colleagues (the partner area's Company tab): changes a
 * colleague's role, suspends and reactivates them, and takes them out of the company.
 *
 * Every one of them asks first who acts: an ACTIVE supervisor of an APPROVED partner, on a colleague of the same
 * partner, and never on themselves. Anybody else is refused before anything is read about the colleague.
 */
class PartnerSupervisors
{
    public function __construct(
        protected Partners $partners,
        protected PartnerTeamRoles $roles,
        protected PartnerTeamChanges $changes,
        protected PartnerTeamRemovals $removals
    ) {
    }

    /**
     * @return KenedoObject The supervisor's partner (approved)
     * @throws KenedoValidationException When the person is no active supervisor of an approved partner
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::assertSupervisor')]
    public function needPartnerOf(int $actorPartyId): KenedoObject
    {
        $this->roles->forget();
        $partner = $this->partners->getApprovedOfParty($actorPartyId);

        if ($partner === null || !$this->roles->isSupervisor($actorPartyId)) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_SUPERVISOR_ONLY', 'Only a supervisor of your company can do this.'));
        }

        return $partner;
    }

    /**
     * A supervisor changes a colleague's role.
     *
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::changeRole')]
    public function changeRole(int $actorPartyId, int $memberPartyId, string $role): void
    {
        $partner = $this->needPartnerToActOn($actorPartyId, $memberPartyId);
        $this->changes->setRole((int) Row::of($partner)?->int('id'), $memberPartyId, $role, $actorPartyId);
    }

    /**
     * A supervisor suspends a colleague.
     *
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::suspend')]
    public function suspend(int $actorPartyId, int $memberPartyId): void
    {
        $partner = $this->needPartnerToActOn($actorPartyId, $memberPartyId);
        $this->changes->setSuspended((int) Row::of($partner)?->int('id'), $memberPartyId, true, $actorPartyId);
    }

    /**
     * A supervisor lifts a colleague's suspension.
     *
     * @throws KenedoValidationException
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::reactivate')]
    public function reactivate(int $actorPartyId, int $memberPartyId): void
    {
        $partner = $this->needPartnerToActOn($actorPartyId, $memberPartyId);
        $this->changes->setSuspended((int) Row::of($partner)?->int('id'), $memberPartyId, false, $actorPartyId);
    }

    /**
     * A supervisor takes a colleague out of the company; the colleague's quotes and orders go to the supervisor.
     *
     * @return array{quotes: int, orders: int} What was handed over
     * @throws KenedoValidationException Also when it is the partner's last active supervisor
     */
    #[LegacyName('ConfigboxCommerce2PartnerTeam::remove')]
    public function remove(int $actorPartyId, int $memberPartyId): array
    {
        $partner = $this->needPartnerToActOn($actorPartyId, $memberPartyId);
        $relation = $this->roles->needRelationIn($partner, $memberPartyId);

        if ($this->roles->isLastSupervisor($partner, $relation)) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_LAST_SUPERVISOR', 'Your company needs at least one supervisor. Make somebody else supervisor first.'));
        }

        return $this->removals->handOver($partner, $relation, $actorPartyId, $actorPartyId);
    }

    /**
     * @return KenedoObject The partner of a supervisor who acts on a colleague of theirs
     * @throws KenedoValidationException When the actor is no supervisor, acts on themselves, or the other person
     *                                   does not work for the same partner
     */
    protected function needPartnerToActOn(int $actorPartyId, int $memberPartyId): KenedoObject
    {
        $partner = $this->needPartnerOf($actorPartyId);

        if ($actorPartyId === $memberPartyId) {
            throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_YOURSELF', 'You cannot do this to your own account.'));
        }

        $this->roles->needRelationIn($partner, $memberPartyId);

        return $partner;
    }
}
