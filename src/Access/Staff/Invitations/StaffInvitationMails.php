<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

use Closure;
use ConfigboxInvitationHelper;
use ConfigboxMailHelper;
use ConfigboxTimeZoneHelper;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times;

/**
 * The e-mails about working for the store: the invitation, "you got a role" to somebody with an account, and "your
 * invitation was accepted" to whoever invited. In the store's e-mail layout and the reader's language; a store changes
 * them with onConfigboxCommerceBeforeMail, type `staffinvitation`.
 */
class StaffInvitationMails
{
    public const TYPE = 'staffinvitation';

    public function __construct(protected StaffRights $staffRights, protected RoleBook $book)
    {
    }

    /**
     * @param list<StaffRole> $roles
     */
    public function sendInvitation(StaffInvitation $invitation, string $token, array $roles): bool
    {
        return $this->inLanguage($invitation->languageTag, function () use ($invitation, $token, $roles): bool {
            $url = ConfigboxInvitationHelper::getAcceptUrl($token, $invitation->languageTag);
            $store = ConfigboxInvitationHelper::getStoreName();
            $until = (string) Times::getFormattedIn($invitation->expiresAt, 'date', ConfigboxTimeZoneHelper::getZoneForEmail($invitation->email));

            return $this->send($invitation->email, 'invitation', \sprintf(KText::_('STAFF_MAIL_SUBJECT', 'Your access to %s'), $store), [
                $this->paragraph(\sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), $invitation->getName())),
                $this->paragraph(\sprintf(KText::_('STAFF_MAIL_INVITES', '%1$s invites you to work with the store of %2$s.'), $this->nameInviter($invitation->inviterName), $store)),
                $this->paragraph($this->describe($roles)),
                $this->quote($invitation->note),
                ConfigboxInvitationHelper::mailButton($url, KText::_('STAFF_MAIL_BUTTON', 'Set up my account')),
                $this->paragraph(\sprintf(KText::_('STAFF_MAIL_ONCE', 'The link works once, until %s.'), $until)),
                $this->paragraph(KText::_('INVITATION_MAIL_PLAIN_LINK', 'If the button does not work, copy this address into your browser:')),
                $this->link($url),
                $this->paragraph(KText::_('STAFF_MAIL_IGNORE', 'You did not expect this? Then ignore this e-mail. No account is made.')),
            ]);
        });
    }

    /**
     * @param list<StaffRole> $roles
     */
    public function sendAdded(StaffPerson $person, StaffInvitee $invitee, string $inviterName, array $roles): bool
    {
        return $this->inLanguage($invitee->languageTag, function () use ($person, $invitee, $inviterName, $roles): bool {
            $url = $this->getPlaceUrl($roles, $invitee->languageTag);
            $store = ConfigboxInvitationHelper::getStoreName();

            return $this->send($person->email, 'added', \sprintf(KText::_('STAFF_MAIL_SUBJECT', 'Your access to %s'), $store), [
                $this->paragraph(\sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), $person->name)),
                $this->paragraph(\sprintf(KText::_('STAFF_MAIL_ADDED', '%1$s gave your account a role in the store of %2$s.'), $this->nameInviter($inviterName), $store)),
                $this->paragraph($this->describe($roles)),
                $this->quote($invitee->note),
                $this->paragraph(KText::_('STAFF_MAIL_SAME_PASSWORD', 'You sign in as before, with the password you have.')),
                ConfigboxInvitationHelper::mailButton($url, KText::_('INVITATION_ADDED_MAIL_BUTTON', 'Sign in')),
                $this->link($url),
            ]);
        });
    }

    /**
     * @param list<StaffRole> $roles
     */
    public function sendAccepted(StaffInvitation $invitation, StaffInvitee $invitee, array $roles): bool
    {
        $inviter = $this->staffRights->getPerson($invitation->inviterId);

        if ($inviter === null || $inviter->email === '') {
            return false;
        }

        $name = \trim($invitee->firstName . ' ' . $invitee->lastName);

        return $this->inLanguage('', fn (): bool => $this->send($inviter->email, 'accepted', \sprintf(KText::_('STAFF_MAIL_ACCEPTED_SUBJECT', '%s has accepted your invitation'), $name), [
            $this->paragraph(\sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), $inviter->name)),
            $this->paragraph(\sprintf(KText::_('STAFF_MAIL_ACCEPTED', '%1$s has set up the account and can start. Roles: %2$s.'), $name, $this->getTitles($roles))),
        ]));
    }

    /**
     * Where somebody with these roles works: the back office, or the approvals on the website.
     *
     * @param list<StaffRole> $roles
     */
    public function getPlaceUrl(array $roles, string $languageTag = ''): string
    {
        foreach ($roles as $role) {
            if ($role->opensCbx) {
                return $this->staffRights->getBackOfficeUrl();
            }
        }

        return ConfigboxInvitationHelper::getStorefrontUrl('index.php?option=com_configbox&view=approvals', $languageTag);
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function describe(array $roles): string
    {
        $lines = [];

        foreach ($roles as $role) {
            $purpose = $this->book->getPurpose($role);
            $lines[] = ($purpose !== '') ? $role->title . ' (' . \rtrim($purpose, '.') . ')' : $role->title;
        }

        return \sprintf((\count($roles) === 1) ? KText::_('STAFF_MAIL_ROLE', 'Your role: %s.') : KText::_('STAFF_MAIL_ROLES', 'Your roles: %s.'), \implode(', ', $lines));
    }

    /**
     * @param list<StaffRole> $roles
     */
    protected function getTitles(array $roles): string
    {
        return \implode(', ', \array_map(static fn (StaffRole $role): string => $role->title, $roles));
    }

    protected function nameInviter(string $name): string
    {
        return ($name !== '') ? $name : ConfigboxInvitationHelper::getStoreName();
    }

    protected function paragraph(string $text): string
    {
        return ConfigboxInvitationHelper::mailParagraph($text);
    }

    protected function quote(string $note): string
    {
        return ($note === '') ? '' : '<blockquote style="margin:0 0 16px 0;padding:8px 12px;border-left:4px solid ' . ConfigboxMailHelper::ACCENT . ';">' . \nl2br(\hsc($note)) . '</blockquote>';
    }

    protected function link(string $url): string
    {
        return '<p style="margin:0 0 16px 0;word-break:break-all;"><a href="' . \hsc($url) . '">' . \hsc($url) . '</a></p>';
    }

    /**
     * @param list<string> $parts HTML
     */
    protected function send(string $to, string $kind, string $subject, array $parts): bool
    {
        return ConfigboxInvitationHelper::send($to, $subject, \implode('', $parts), self::TYPE, $kind);
    }

    /**
     * @param Closure(): bool $work
     */
    protected function inLanguage(string $languageTag, Closure $work): bool
    {
        return ConfigboxInvitationHelper::inLanguage($languageTag, $work) === true;
    }
}
