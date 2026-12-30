<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use ConfigboxInvitationHelper;
use ConfigboxStaffAudit;
use KText;
use Rovexo\CbxCore\Access\Actor;
use Rovexo\CbxCore\Access\CurrentActor;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorResets;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Resets the sign-in of somebody who lost their passkey or app: everything they had stops working, and they get a link
 * that works once, for a day, together with their password. Until they set up something new, the password alone lets
 * nobody in (OpenResets).
 *
 * AROUND IT: `onCbxBeforeSignInReset(int|string $accountId, string $reason, bool $isStolen)`, where a store's code refuses with
 * a ValidationException, and `onCbxSignInReset(int|string $accountId, bool $isStolen)`.
 */
class SignInResets
{
    public const VALID_SECONDS = 86400;

    public function __construct(
        protected HelpRequestStore $store,
        protected ResetRights $rights,
        protected FactorResets $factors,
        protected SignInHelpMails $mails,
        protected AccountSecurity $host,
        protected Customers $customers,
        protected CurrentActor $actor,
        protected Urls $urls,
    ) {
    }

    /**
     * A colleague resets. They say that they made sure who is asking.
     *
     * @return bool Whether the e-mail with the link went out. The reset holds either way; it can be done again
     * @throws ValidationException
     */
    public function reset(int|string $accountId, string $reason, bool $hasSpoken, bool $isStolen): bool
    {
        if (!$this->rights->mayReset($accountId)) {
            throw new ValidationException($this->getRefusal($accountId));
        }

        if (!$hasSpoken) {
            throw new ValidationException('', [['field' => 'spoken', 'label' => '', 'message' => KText::_('SIGNIN_RESET_SPEAK_FIRST', 'Please speak to the person first, and confirm it here.')]]);
        }

        [$url, $expiresAt, $byName] = $this->carryOut($accountId, $reason, $isStolen);
        ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EDIT, 'signin_reset', (int) $accountId, 'backoffice', $isStolen ? 'Sign-in reset, device stolen' : 'Sign-in reset');

        return $this->mails->sendReset($accountId, $url, $expiresAt, $byName);
    }

    /**
     * On the server, with the server's key: for the only full administrator of a store, whom nobody else can reset.
     *
     * @return string The link. It is shown there, because the e-mail may be what does not work
     * @throws ValidationException
     */
    public function resetOnServer(int|string $accountId, string $reason, bool $isStolen): string
    {
        if ($this->actor->get()->kind !== Actor::SERVER_KEY) {
            throw new ValidationException(KText::_('SIGNIN_RESET_SERVER_KEY', 'This command runs with the server key only.'));
        }

        if ($this->rights->getHelpers($accountId) !== []) {
            throw new ValidationException(KText::_('SIGNIN_RESET_ASK_COLLEAGUE', 'A colleague can reset this account in the back office. The command is for an account nobody else can reset.'));
        }

        // Before anything is taken away: without the website's address the link would lead nowhere
        $host = (string) \parse_url($this->urls->getUrlBase(), \PHP_URL_HOST);

        if ($host === '' || \str_ends_with($host, '.invalid')) {
            throw new ValidationException(KText::_('SIGNIN_RESET_NEEDS_ADDRESS', 'Nothing was reset: the command does not know the address of your website, and the link would lead nowhere. Add --live-site=https://www.example.com with your address.'));
        }

        [$url, $expiresAt, $byName] = $this->carryOut($accountId, $reason, $isStolen);
        $this->mails->sendReset($accountId, $url, $expiresAt, $byName);

        return $url;
    }

    /**
     * @return array{0: string, 1: string, 2: string} The link, until when it works in UTC, and who did it
     * @throws ValidationException
     */
    protected function carryOut(int|string $accountId, string $reason, bool $isStolen): array
    {
        $reason = \trim($reason);

        if ($reason === '') {
            throw new ValidationException('', [['field' => 'reason', 'label' => '', 'message' => KText::_('ACCOUNT_SECURITY_RESET_REASON_MISSING', 'Please say why the sign-in security is reset.')]]);
        }

        Observers::triggerEvent('onCbxBeforeSignInReset', [$accountId, $reason, $isStolen]);

        // The link first: from here on the password alone is not enough, also while the old ways are being removed
        [$token, $hash] = ConfigboxInvitationHelper::newToken();
        $expiresAt = \gmdate('Y-m-d H:i:s', \time() + self::VALID_SECONDS);
        $customerId = (int) $this->customers->getIdByHostAccount((int) $accountId);
        [, $byName] = $this->factors->getActor();
        $this->store->noteReset($accountId, $customerId, $isStolen, $byName, $hash, $expiresAt);

        $result = $this->factors->removeAll($accountId, $customerId, $reason);

        if (!$result['ok']) {
            throw new ValidationException($result['message']);
        }

        if ($isStolen) {
            $this->host->endAllSessions((int) $accountId);
        }

        Observers::triggerEvent('onCbxSignInReset', [$accountId, $isStolen]);

        return [ConfigboxInvitationHelper::getStorefrontUrl('index.php?option=com_configbox&view=signinlink&token=' . $token), $expiresAt, $byName];
    }

    /**
     * What to say after reset().
     */
    public function getFeedback(bool $wasSent, string $name): string
    {
        return \sprintf($wasSent
            ? KText::_('SIGNIN_RESET_DONE', 'The sign-in was reset. %s got an e-mail with a link that works for 24 hours.')
            : KText::_('SIGNIN_RESET_NOT_SENT', 'The sign-in was reset, but the e-mail to %s could not be sent. Check the e-mail address and the e-mail settings of your website, then reset again.'), $name);
    }

    protected function getRefusal(int|string $accountId): string
    {
        return $this->rights->isStaff($accountId)
            ? KText::_('SIGNIN_RESET_REFUSED_STAFF', 'You cannot reset this person. Nobody can reset themselves, and a full administrator can only be reset by another one.')
            : KText::_('SIGNIN_RESET_REFUSED', 'You cannot reset this account.');
    }
}
