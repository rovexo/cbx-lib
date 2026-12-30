<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use ConfigboxInvitationHelper;
use ConfigboxPasswordRules;
use KLog;
use Rovexo\CbxCore\Access\Staff\RoleChanges;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use RuntimeException;
use Throwable;

/**
 * What the link of an invitation does: finding it, and accepting it with a new account.
 *
 * The roles are given on the word of whoever invited. If they may not invite people any more, or their account is
 * blocked, the link is dead.
 *
 * Event: onCbxStaffInvitationAccepted(StaffInvitation $invitation, int $accountId)
 */
class AcceptedInvitations
{
    public const EVENT_ACCEPTED = 'onCbxStaffInvitationAccepted';

    public function __construct(
        protected StaffInvitationStore $store,
        protected StaffInvitations $invitations,
        protected StaffInvitationMails $mails,
        protected StaffRights $staffRights,
        protected InvitedAccounts $accounts,
        protected RoleChanges $changes,
    ) {
    }

    /**
     * @return StaffInvitation|null Null for a link that does not work, for whatever reason
     */
    public function getByToken(string $token): ?StaffInvitation
    {
        $invitation = (\preg_match('/^[a-f0-9]{64}$/', $token) === 1) ? $this->store->getByTokenHash(ConfigboxInvitationHelper::hashToken($token)) : null;

        return ($invitation !== null && $invitation->isOpen() && $this->isInviterGood($invitation) && $this->invitations->getRoles($invitation->roleIds) !== []) ? $invitation : null;
    }

    /**
     * Makes the account and gives the roles. The link works once.
     *
     * @param string $token As in the link
     * @param StaffInvitee $invitee The names as the person corrected them. The address is the invitation's
     * @return int The customer, to sign in; 0 where the back office has accounts of its own
     * @throws ValidationException With a field for each problem; the link still works then
     */
    public function accept(string $token, StaffInvitee $invitee, string $password, string $again): int
    {
        $invitation = $this->getByToken($token);

        if ($invitation === null) {
            throw new ValidationException(KText::_('INVITATION_DEAD_TITLE', 'This invitation link does not work any more'));
        }

        $invitee = new StaffInvitee($invitation->email, $invitee->firstName, $invitee->lastName, $invitation->languageTag);
        $this->assertGood($invitee, $password, $again);
        $roles = $this->invitations->getRoles($invitation->roleIds);
        $person = $this->accounts->find($invitation->email, $roles);

        // Somebody made an account with this address since: whoever holds the link does not get into it
        if ($person !== null && $person->id !== $invitation->accountId) {
            throw new ValidationException(KText::_('STAFF_INVITE_ACCOUNT_SINCE', 'There is an account with your address by now. Please ask for a new invitation: the account you have then gets the roles.'));
        }

        $hash = ConfigboxInvitationHelper::hashToken($token);

        if (!$this->store->claim($invitation->id, $hash)) {
            throw new ValidationException(KText::_('INVITATION_DEAD_TITLE', 'This invitation link does not work any more'));
        }

        try {
            $accountId = $this->accounts->make($invitee, $password, $roles, $invitation->accountId);

            if ($accountId === 0) {
                throw new RuntimeException('The host made no account.');
            }

            $this->store->noteAccount($invitation->id, $accountId);
            $this->give($accountId, $roles);
            $customerId = $this->accounts->linkCustomer($invitee, $accountId);
        } catch (ValidationException $e) {
            $this->store->release($invitation->id, $hash);

            throw $e;
        } catch (Throwable $e) {
            $this->store->release($invitation->id, $hash);
            KLog::log('Accepting staff invitation ' . $invitation->id . ' failed: ' . $e->getMessage(), 'error');

            throw new ValidationException(KText::_('INVITATION_ACCEPT_FAILED', 'Your account could not be set up just now. Please try again in a moment, or ask the shop for help.'));
        }

        $this->mails->sendAccepted($invitation, $invitee, $roles);
        Observers::triggerEvent(self::EVENT_ACCEPTED, [$invitation, $accountId]);

        return $customerId;
    }

    protected function isInviterGood(StaffInvitation $invitation): bool
    {
        $inviter = $this->staffRights->getPerson($invitation->inviterId);

        return $inviter !== null && !$inviter->isBlocked && $this->staffRights->mayAddPeople($invitation->inviterId);
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function give(int $accountId, array $roles): void
    {
        $person = $this->staffRights->getPerson($accountId);
        $roleIds = \array_map(static fn (StaffRole $role): int|string => $role->id, $roles);

        if ($person === null || !$this->changes->setPersonRoles($person, $roleIds, $person->fingerprint)) {
            throw new RuntimeException('The host did not give account ' . $accountId . ' its roles.');
        }
    }

    protected function assertGood(StaffInvitee $invitee, string $password, string $again): void
    {
        $issues = [];

        if ($invitee->firstName === '') {
            $issues[] = ['field' => 'first_name', 'label' => '', 'message' => KText::_('STAFF_WELCOME_FIRST_NAME', 'Please enter your first name.')];
        }

        if ($invitee->lastName === '') {
            $issues[] = ['field' => 'last_name', 'label' => '', 'message' => KText::_('STAFF_WELCOME_LAST_NAME', 'Please enter your last name.')];
        }

        foreach (ConfigboxPasswordRules::check($password, $invitee->email) as $message) {
            $issues[] = ['field' => 'password', 'label' => '', 'message' => (string) $message];
        }

        if ($password !== $again) {
            $issues[] = ['field' => 'password2', 'label' => '', 'message' => KText::_('INVITATION_PASSWORD_REPEAT_MISMATCH', 'The two passwords are not the same.')];
        }

        if ($issues !== []) {
            throw new ValidationException('', $issues);
        }
    }
}
