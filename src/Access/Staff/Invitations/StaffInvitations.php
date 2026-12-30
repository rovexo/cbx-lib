<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use ConfigboxInvitationHelper;
use ConfigboxStaffAudit;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Access\Staff\RoleChanges;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * Inviting people to work for the store: who may, what the invitation holds, and sending, sending again and taking it
 * back. Accepting one is AcceptedInvitations'.
 *
 * Somebody whose address has an account already gets the roles at once, besides those they have, and an e-mail.
 *
 * EVENTS
 * - onCbxBeforeStaffInvite(StaffInvitee $invitee, array &$roleIds): change the roles, or refuse with a
 *   ValidationException
 * - onCbxStaffInvited(StaffInvitation $invitation)
 */
class StaffInvitations
{
    public const EVENT_BEFORE = 'onCbxBeforeStaffInvite';

    public const EVENT_INVITED = 'onCbxStaffInvited';

    public function __construct(
        protected StaffInvitationStore $store,
        protected StaffInvitationMails $mails,
        protected StaffRights $staffRights,
        protected InvitedAccounts $accounts,
        protected RoleBook $book,
        protected RoleChanges $changes,
        protected CurrentActor $actor,
        protected BackOfficeAccounts $backOfficeAccounts,
    ) {
    }

    /** Whether the person of the request may invite somebody */
    public function mayInvite(): bool
    {
        $accountId = $this->actor->get()->accountId;

        return $accountId !== 0 && $this->staffRights->mayAddPeople($accountId);
    }

    /**
     * @param list<string> $roleIds
     * @return StaffInvitation|StaffPerson The invitation, or the person who had an account and has the roles now
     * @throws ValidationException
     */
    public function invite(StaffInvitee $invitee, array $roleIds): StaffInvitation|StaffPerson
    {
        $this->assertComplete($invitee, $this->getRoles($roleIds));
        Observers::triggerEvent(self::EVENT_BEFORE, [$invitee, &$roleIds]);
        $roles = $this->getRoles($roleIds);
        $this->assertComplete($invitee, $roles);

        $person = $this->accounts->find($invitee->email, $roles);

        if ($person !== null) {
            return $this->giveAtOnce($person, $roles, $invitee);
        }

        if ($this->store->getUnfinishedOf($invitee->email) !== null) {
            throw $this->refuse('email', KText::_('STAFF_INVITE_OPEN_ONE', 'This person is invited already. Send that invitation again, or withdraw it first.'));
        }

        [$token, $hash] = ConfigboxInvitationHelper::newToken();
        $inviterId = (int) $this->actor->get()->accountId;
        $id = $this->store->add($invitee, $this->getIds($roles), $inviterId, $this->getInviterName(), $hash, $this->getExpiry());
        $invitation = $this->store->get($id);

        if ($invitation === null || !$this->mails->sendInvitation($invitation, $token, $roles)) {
            $this->store->remove($id);

            throw new ValidationException(KText::_('INVITATION_ERROR_MAIL', 'The invitation e-mail could not be sent, so nobody was invited. Please check that the site can send e-mail.'));
        }

        $this->log(\sprintf('Invited %s: %s', $invitee->email, $this->getTitles($roles)));
        Observers::triggerEvent(self::EVENT_INVITED, [$invitation]);

        return $invitation;
    }

    /**
     * Sends it with a new link; the earlier one stops working. Whoever sends it again answers for the roles from then on.
     *
     * @throws ValidationException
     */
    public function resend(int $id): StaffInvitation
    {
        $before = $this->getUnfinished($id);
        $roles = $this->getRoles($before->roleIds);

        if ($roles === []) {
            throw new ValidationException(KText::_('STAFF_INVITE_ROLES_GONE', 'The roles of this invitation are not there any more. Withdraw it and invite the person again.'));
        }

        [$token, $hash] = ConfigboxInvitationHelper::newToken();
        $this->store->renew($id, $hash, $this->getExpiry(), (int) $this->actor->get()->accountId, $this->getInviterName());
        $invitation = $this->getUnfinished($id);

        if (!$this->mails->sendInvitation($invitation, $token, $roles)) {
            throw new ValidationException(KText::_('STAFF_INVITE_AGAIN_FAILED', 'The e-mail could not be sent, and the earlier link no longer works. Please try again.'));
        }

        $this->log(\sprintf('Invited %s again: %s', $invitation->email, $this->getTitles($roles)));

        return $invitation;
    }

    /**
     * @throws ValidationException
     */
    public function withdraw(int $id): StaffInvitation
    {
        $invitation = $this->getUnfinished($id);
        $this->store->withdraw($id);
        $this->log(\sprintf('Withdrew the invitation of %s', $invitation->email));

        return $invitation;
    }

    /**
     * @param list<string> $roleIds
     * @return list<StaffRole> Those of them somebody can be given
     */
    public function getRoles(array $roleIds): array
    {
        return \array_values(\array_filter($this->book->getGivable(), static fn (StaffRole $role): bool => \in_array((string) $role->id, $roleIds, true)));
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function giveAtOnce(StaffPerson $person, array $roles, StaffInvitee $invitee): StaffPerson
    {
        if ($person->isFull) {
            throw $this->refuse('email', KText::_('STAFF_INVITE_IS_FULL', 'This person is a full administrator of the website and may do everything already.'));
        }

        if ($person->isBlocked) {
            throw $this->refuse('email', KText::_('STAFF_INVITE_IS_BLOCKED', 'The account with this address is blocked. Unblock it in the user administration of your website first.'));
        }

        $before = \array_map('strval', $person->roleIds);
        $roleIds = \array_values(\array_unique([...$before, ...$this->getIds($roles)]));

        if (!$this->changes->setPersonRoles($person, $roleIds, $person->fingerprint)) {
            throw new ValidationException(KText::_('PERMISSIONS_PERSON_CHANGED', 'The roles of this person were changed elsewhere in the meantime. Nothing was saved. Open the page again to see them.'));
        }

        $this->mails->sendAdded($person, $invitee, $this->getInviterName(), $roles);

        return $person;
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function assertComplete(StaffInvitee $invitee, array $roles): void
    {
        $issues = [];

        if (\filter_var($invitee->email, \FILTER_VALIDATE_EMAIL) === false || \mb_strlen($invitee->email) > 255) {
            $issues[] = ['field' => 'email', 'label' => '', 'message' => KText::_('INVITATION_ERROR_EMAIL', 'Please enter the e-mail address of the person you are inviting.')];
        }

        if ($invitee->firstName === '') {
            $issues[] = ['field' => 'first_name', 'label' => '', 'message' => KText::_('INVITATION_ERROR_FIRST_NAME', 'Please enter the first name of the person.')];
        }

        if ($invitee->lastName === '') {
            $issues[] = ['field' => 'last_name', 'label' => '', 'message' => KText::_('INVITATION_ERROR_LAST_NAME', 'Please enter the last name of the person.')];
        }

        if ($roles === []) {
            $issues[] = ['field' => 'roles', 'label' => '', 'message' => KText::_('STAFF_INVITE_NEEDS_ROLE', 'Choose at least one role.')];
        }

        if (\count($roles) > 1 && $this->staffRights->hasOneRolePerPerson()) {
            $issues[] = ['field' => 'roles', 'label' => '', 'message' => KText::_('PERMISSIONS_ONE_ROLE_ONLY', 'A person has one role on this website.')];
        }

        if ($issues !== []) {
            throw new ValidationException('', $issues);
        }
    }

    protected function getUnfinished(int $id): StaffInvitation
    {
        $invitation = $this->store->get($id);

        if ($invitation === null || !$invitation->isUnfinished()) {
            throw new ValidationException(KText::_('STAFF_INVITE_FINISHED', 'This invitation was accepted or withdrawn in the meantime.'));
        }

        return $invitation;
    }

    protected function refuse(string $field, string $message): ValidationException
    {
        return new ValidationException('', [['field' => $field, 'label' => '', 'message' => $message]]);
    }

    protected function getInviterName(): string
    {
        return $this->backOfficeAccounts->getFullName((int) $this->actor->get()->accountId);
    }

    protected function getExpiry(): string
    {
        return \gmdate('Y-m-d H:i:s', \time() + ConfigboxInvitationHelper::getValidityDays() * 86400);
    }

    /**
     * @param list<StaffRole> $roles
     * @return list<string>
     */
    protected function getIds(array $roles): array
    {
        return \array_map(static fn (StaffRole $role): string => (string) $role->id, $roles);
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function getTitles(array $roles): string
    {
        return \implode(', ', \array_map(static fn (StaffRole $role): string => $role->title, $roles));
    }

    protected function log(string $note): void
    {
        ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EDIT, 'staff', null, 'backoffice', $note);
    }
}
