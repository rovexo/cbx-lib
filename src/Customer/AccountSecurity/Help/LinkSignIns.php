<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use ConfigboxInvitationHelper;
use ConfigboxRateLimitHelper;
use KText;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityStates;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\SignIn\SignInCompletion;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Signs somebody in with the link of a reset and their password, so that they can set up a new passkey or app.
 */
class LinkSignIns
{
    public function __construct(
        protected HelpRequestStore $store,
        protected HostUsers $hostUsers,
        protected SignInCompletion $completion,
        protected Customers $customers,
        protected SecurityStates $states,
    ) {
    }

    /**
     * @return HelpRequest|null Null for a link that does not work (any more)
     */
    public function getByToken(string $token): ?HelpRequest
    {
        if (\preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $request = $this->store->getByTokenHash((string) ConfigboxInvitationHelper::hashToken($token));

        return ($request === null || $request->hasRunOut($this->store->now())) ? null : $request;
    }

    /**
     * @throws ValidationException
     */
    public function signIn(string $token, string $password): void
    {
        $request = $this->getByToken($token) ?? throw new ValidationException($this->getDeadText());

        if (!$this->isWithinLimits($request->accountId)) {
            throw new ValidationException(KText::_('SIGNIN_LINK_TOO_MANY', 'Too many attempts. Please try again in a few minutes.'));
        }

        if ($password === '' || !$this->isRight((int) $request->accountId, $password)) {
            throw new ValidationException('', [['field' => 'password', 'label' => '', 'message' => KText::_('SIGNIN_LINK_WRONG_PASSWORD', 'That is not your password.')]]);
        }

        if (!$this->store->claim($request->id, (string) ConfigboxInvitationHelper::hashToken($token))) {
            throw new ValidationException($this->getDeadText());
        }

        if (!$this->completion->complete($request->accountId, $request->customerId, false, true)) {
            throw new ValidationException(KText::_('SIGNIN_LINK_NOT_SIGNED_IN', 'You could not be signed in. Please ask the store for help.'));
        }

        // Asked to set up something new, whatever the store asks of others; the customer record may be new by now
        $customerId = (int) $this->customers->getIdByHostAccount((int) $request->accountId);

        if ($customerId !== 0) {
            $this->states->noteSetupRequested($customerId, $this->store->now());
        }
    }

    public function getDeadText(): string
    {
        return KText::_('SIGNIN_LINK_DEAD', 'This link does not work any more. Sign in with your password and ask for help again.');
    }

    /**
     * The same limits as at sign-in: per address, and per account.
     */
    protected function isWithinLimits(int|string $accountId): bool
    {
        $perAddress = ConfigboxRateLimitHelper::hit('signin');
        $perAccount = ConfigboxRateLimitHelper::hit('signin_second_step', 'link:' . $accountId);

        return !empty($perAddress['allowed']) && !empty($perAccount['allowed']);
    }

    protected function isRight(int $accountId, string $password): bool
    {
        return $this->hostUsers->authenticateAccount($accountId, $password) ?? $this->hostUsers->authenticate($this->hostUsers->getUserName($accountId), $password);
    }
}
