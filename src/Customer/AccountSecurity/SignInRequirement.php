<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use ConfigboxInvitationHelper;
use KText;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;

/**
 * What an account still owes after the right password, where the store requires a passkey or an authenticator app.
 *
 * The host's own sign-in asks for the second step of somebody with an authenticator app. It lets somebody through who has
 * only a passkey, and somebody who has nothing. This says which of the two it is; the host's back office and ConfigBox's
 * sign-in page both ask it.
 */
class SignInRequirement
{
    /** Nothing, or the host asks for it */
    public const NOTHING = '';

    /** They have a passkey: the password alone does not do */
    public const USE_PASSKEY = 'use_passkey';

    /** Their sign-in was reset: only the link from the e-mail goes on, or asking for help again */
    public const USE_LINK = 'use_link';

    /** They have nothing yet and must set up a passkey or an authenticator app to go on */
    public const SET_UP = 'set_up';

    public function __construct(
        protected SecuritySupport $support,
        protected HostFactors $host,
        protected AccountKinds $kinds,
        protected SignInPolicies $policies,
        protected OpenResets $resets,
    ) {
    }

    /**
     * @return string One of the constants
     */
    public function getOpenAfterPassword(int|string $hostAccountId): string
    {
        if (empty($hostAccountId) || !$this->support->isAvailable() || $this->host->needsSecondStep($hostAccountId)) {
            return self::NOTHING;
        }

        if ($this->resets->waitsForLink($hostAccountId)) {
            return self::USE_LINK;
        }

        if ($this->policies->get($this->kinds->getOfHostAccount($hostAccountId)) !== SignInPolicies::REQUIRED) {
            return self::NOTHING;
        }

        return ($this->support->hasPasskeys() && $this->hasPasskey($hostAccountId)) ? self::USE_PASSKEY : self::SET_UP;
    }

    /**
     * Whether a sign-in with the password has to be followed by a second step: the host's rule, and the store's.
     */
    public function needsSecondStep(int|string $hostAccountId): bool
    {
        if (!$this->support->isAvailable()) {
            return false;
        }

        return $this->host->needsSecondStep($hostAccountId) || \in_array($this->getOpenAfterPassword($hostAccountId), [self::USE_PASSKEY, self::USE_LINK], true);
    }

    /**
     * Whether the host has an authenticator app to set up.
     */
    public function canSetUpAnApp(): bool
    {
        return $this->support->hasSecondFactor();
    }

    /**
     * What somebody is told whom the host's back office does not let in with the password alone.
     *
     * @param string $open What getOpenAfterPassword() said
     * @return string HTML
     */
    public function getRefusal(string $open): string
    {
        $text = match ($open) {
            self::USE_LINK => KText::_('SIGNIN_REFUSED_USE_LINK', 'Your sign-in was reset. Use the link in the e-mail you got to set it up again. If the link does not work any more, sign in on the website and ask for help again.'),
            self::USE_PASSKEY => KText::_('SIGNIN_REFUSED_USE_PASSKEY', 'This store requires your passkey, not only the password. If you do not have it any more, sign in on the website with your password and a backup code.'),
            default => KText::_('SIGNIN_REFUSED_SET_UP_PASSKEY', 'This store requires a passkey, and you have none yet. Sign in on the website and add one there, then sign in here with it.'),
        };

        return $this->withLink($text);
    }

    /**
     * For the host's own page that asks for a code: where somebody gets help who has none any more.
     *
     * @return string HTML
     */
    public function getHelpText(): string
    {
        return $this->withLink(KText::_('SIGNIN_HELP_ELSEWHERE', 'You have no app and no backup code any more? Sign in on the website and ask for help there.'));
    }

    protected function withLink(string $text): string
    {
        return \sprintf(
            '%s <a href="%s">%s</a>',
            \htmlspecialchars($text),
            \htmlspecialchars((string) ConfigboxInvitationHelper::getStorefrontUrl('index.php?option=com_configbox&view=user&layout=login')),
            \htmlspecialchars((string) KText::_('SIGNIN_ON_THE_WEBSITE', 'Sign in on the website'))
        );
    }

    protected function hasPasskey(int|string $hostAccountId): bool
    {
        foreach ($this->host->getOf($hostAccountId) as $factor) {
            if (($factor['kind'] ?? null) === 'passkey') {
                return true;
            }
        }

        return false;
    }
}
