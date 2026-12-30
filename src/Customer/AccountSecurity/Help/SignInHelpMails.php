<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use Closure;
use ConfigboxInvitationHelper;
use ConfigboxTimeZoneHelper;
use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Time\Times;

/**
 * The e-mails when somebody lost their passkey or app. A store changes or stops them in onConfigboxCommerceBeforeMail, by
 * type `signinhelp` and kind: `asked` to who may help, `reset` with the link to the person.
 */
class SignInHelpMails
{
    public const TYPE = 'signinhelp';

    public function __construct(protected HostUsers $hostUsers)
    {
    }

    /**
     * @param list<StaffPerson> $helpers
     * @return int How many got it
     */
    public function sendAsked(array $helpers, string $name, bool $isStolen, bool $passwordChanged, Closure $getUrl): int
    {
        $sent = 0;

        foreach ($helpers as $helper) {
            $sent += $this->inLanguage($this->getContact($helper->id)->string('language'), function () use ($helper, $name, $isStolen, $passwordChanged, $getUrl): bool {
                $url = (string) $getUrl($helper);

                return $this->send($helper->email, 'asked', \sprintf(KText::_('SIGNIN_HELP_MAIL_ASKED_SUBJECT', '%s needs help signing in'), $name), [
                    $this->paragraph(\sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), $helper->name)),
                    $this->paragraph(\sprintf($isStolen
                        ? KText::_('SIGNIN_HELP_MAIL_STOLEN', '%s entered the right password, but the device with the passkey or the app was stolen.')
                        : KText::_('SIGNIN_HELP_MAIL_LOST', '%s entered the right password, but has no passkey, app or backup code any more.'), $name)),
                    $passwordChanged ? $this->paragraph(KText::_('SIGNIN_HELP_PASSWORD_CHANGED', 'Careful: the password of this account was changed in the last 24 hours.')) : '',
                    $this->paragraph(KText::_('SIGNIN_HELP_MAIL_CHECK', 'First make sure who is asking: speak in person, or call a number you already know. Then reset the sign-in in CBX.')),
                    ConfigboxInvitationHelper::mailButton($url, KText::_('SIGNIN_HELP_MAIL_BUTTON', 'Open in CBX')),
                    $this->link($url),
                ]);
            }) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * The link to set the sign-in up again. It is no use without the password.
     */
    public function sendReset(int|string $accountId, string $url, string $expiresAt, string $byName): bool
    {
        $contact = $this->getContact((int) $accountId);
        $email = $contact->string('email');

        if ($email === '') {
            return false;
        }

        return $this->inLanguage($contact->string('language'), function () use ($contact, $email, $url, $expiresAt, $byName): bool {
            $store = ConfigboxInvitationHelper::getStoreName();
            $until = (string) Times::getFormattedIn($expiresAt, 'datetime', ConfigboxTimeZoneHelper::getZoneForEmail($email));

            return $this->send($email, 'reset', \sprintf(KText::_('SIGNIN_HELP_MAIL_RESET_SUBJECT', 'Set up your sign-in at %s again'), $store), [
                $this->paragraph(\sprintf(KText::_('INVITATION_MAIL_HELLO', 'Hello %s,'), $contact->string('name'))),
                $this->paragraph(\sprintf(KText::_('SIGNIN_HELP_MAIL_RESET', '%1$s has reset your sign-in at %2$s. Your old passkeys, the authenticator app and the backup codes no longer work.'), $byName, $store)),
                ConfigboxInvitationHelper::mailButton($url, KText::_('SIGNIN_HELP_MAIL_RESET_BUTTON', 'Set up my sign-in again')),
                $this->paragraph(\sprintf(KText::_('SIGNIN_HELP_MAIL_RESET_ONCE', 'You also need your password. The link works once, until %s.'), $until)),
                $this->paragraph(KText::_('INVITATION_MAIL_PLAIN_LINK', 'If the button does not work, copy this address into your browser:')),
                $this->link($url),
                $this->paragraph(\sprintf(KText::_('SIGNIN_HELP_MAIL_NOT_YOU', 'You did not ask for this? Then do not use the link, and tell %s right away.'), $store)),
            ]);
        });
    }

    protected function getContact(int $accountId): Row
    {
        return new Row($this->hostUsers->getPlatformUserContact($accountId) ?? []);
    }

    protected function paragraph(string $text): string
    {
        return ConfigboxInvitationHelper::mailParagraph($text);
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
