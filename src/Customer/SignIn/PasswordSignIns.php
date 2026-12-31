<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use ConfigboxRateLimitHelper;
use ConfigboxSignInLockout;
use Rovexo\CbxCore\Customer\AccountSecurity\PendingSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\SignIns;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Signing in with an e-mail address and a password: one way for every host.
 *
 * The e-mail address finds the ConfigBox customer, and the host checks the password of the account that
 * customer is linked to. Somebody who has an account of the website but never used ConfigBox (an editor, a
 * customer of the host's own shop) has no customer record yet: then the address is taken as the host's login
 * name, and the customer record is made on the way.
 *
 * In this order: too many attempts from the visitor's address (LIMITED); the account is locked after wrong
 * passwords, said whether the password is right or not (LOCKED); the password (FAILED, counted towards the
 * lock); suspended by the person's company, said only after the password passed (SUSPENDED); an account with
 * a second factor waits for its second step and is not signed in to the host yet (SECOND_STEP); otherwise the
 * customer is signed in to the host and to ConfigBox's session (OK).
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\PasswordSignIns`.
 */
class PasswordSignIns
{
    /** Signed in */
    public const OK = 'ok';

    /** No account with that e-mail address and password */
    public const FAILED = 'failed';

    /** The password was right, the second step waits (PendingSignIns::get()) */
    public const SECOND_STEP = 'second_step';

    /** Too many attempts from this address - try later */
    public const LIMITED = 'limited';

    /**
     * The password was right, but an administrator of the person's buying company suspended the account. Said
     * only after the password passed, so it tells nobody else whether the address has an account.
     */
    public const SUSPENDED = 'suspended';

    /**
     * The account had too many wrong passwords and is locked for a while. Said whether the password is right or
     * not, and the same for what names no account - so it tells nobody whether an address has an account.
     */
    public const LOCKED = 'locked';

    public function __construct(
        protected HostUsers $hostUsers,
        protected Customers $customers,
        protected SignIns $signIns,
        protected SuspendedAccounts $suspendedAccounts,
        protected SignInRequirement $requirement,
        protected PendingSignIns $pending,
        protected SignInCompletion $completion
    ) {
    }

    /**
     * Signs a customer in - into the host AND into ConfigBox's session.
     *
     * @param string $login E-mail address (or the host's login name)
     * @param bool $remember Keep the customer signed in, where the host can
     * @return bool Whether the customer is signed in now - false also when a second step waits. attempt() says
     *              why not
     */
    #[LegacyName('ConfigboxLoginHelper::signIn')]
    public function signIn(string $login, string $password, bool $remember = false): bool
    {
        return $this->attempt($login, $password, $remember) === self::OK;
    }

    /**
     * Checks the e-mail address and password, and signs the customer in - or leaves the sign-in waiting for its
     * second step.
     *
     * @param string $login E-mail address (or the host's login name)
     * @param string $context Where the sign-in happens: signin (the sign-in page and modal) | oauth (an agent's
     *                        consent)
     * @return string OK, FAILED, SECOND_STEP, LIMITED, SUSPENDED or LOCKED
     */
    #[LegacyName('ConfigboxLoginHelper::attemptSignIn')]
    public function attempt(string $login, string $password, bool $remember = false, string $context = 'signin'): string
    {
        $login = \trim($login);

        if ($login === '' || $password === '') {
            return self::FAILED;
        }

        if (!$this->isWithinLimit()) {
            return self::LIMITED;
        }

        $remember = ($remember && $this->hostUsers->supportsRememberedLogin());

        $customerId = (int) $this->customers->getIdByEmail($login);
        $customer = ($customerId !== 0) ? Row::of($this->customers->get($customerId, false)) : null;
        $linkedAccount = ($customer !== null) ? $customer->raw('platform_user_id') : null;
        $linkedAccount = (!empty($linkedAccount) && (\is_int($linkedAccount) || \is_string($linkedAccount))) ? $linkedAccount : 0;

        // The lock per account: while it lasts, no password is checked at all
        $namedAccount = ($linkedAccount !== 0) ? $linkedAccount : $this->hostUsers->getUserIdByUsername($login);
        $lockSubject = $this->getLockSubject($login, ($namedAccount !== 0) ? $namedAccount : '');

        if ($this->getLockSecondsLeft($lockSubject) > 0) {
            return self::LOCKED;
        }

        if ($linkedAccount !== 0 && $this->signIns->authenticate($customerId, $password)) {
            $hostAccountId = $linkedAccount;
        } else {
            // No customer with that address (or one not linked to the host): the host's own account, by login
            // name. Not the account whose password was just checked above: a second check would count the wrong
            // password twice in the host's own lock (Magento locks a customer after its number of failures)
            $checkedAccount = ($linkedAccount !== 0) ? (string) $linkedAccount : '';
            $customerId = 0;
            $hostAccountId = $this->hostUsers->getUserIdByUsername($login);

            if ($hostAccountId === 0 && $linkedAccount === 0) {
                // Every wrong sign-in takes one check of a password
                $this->spendPasswordCheck();
            }

            if ($hostAccountId === 0 || (string) $hostAccountId === $checkedAccount || !$this->hostUsers->authenticate($login, $password)) {
                return $this->recordFailure($lockSubject, ($namedAccount !== 0) ? $namedAccount : '') ? self::LOCKED : self::FAILED;
            }
        }

        // The password was right: the count of wrong ones starts over
        $this->clearLock($lockSubject);

        $this->pending->clear();

        if ($this->suspendedAccounts->isAccountSuspended((int) $hostAccountId)) {
            return self::SUSPENDED;
        }

        if ($this->requirement->needsSecondStep($hostAccountId)) {
            $this->pending->start($customerId, $hostAccountId, $remember, $context);

            return self::SECOND_STEP;
        }

        return $this->completion->complete($hostAccountId, $customerId, $remember, false) ? self::OK : self::FAILED;
    }

    /**
     * The work of one password check, without an account. With PHP's own algorithm and cost; a store whose host keeps
     * its passwords another way replaces this.
     *
     * @return string Of no use to the caller
     */
    protected function spendPasswordCheck(): string
    {
        return \password_hash('cbx', \PASSWORD_DEFAULT);
    }

    /**
     * Counts an attempt against the limit of sign-ins from the visitor's address.
     *
     * @return bool False when the address has used up its attempts for now
     */
    protected function isWithinLimit(): bool
    {
        $limit = ConfigboxRateLimitHelper::hit('signin');

        return !empty($limit['allowed']);
    }

    /**
     * @param int|string $hostAccountId '' for a login that names no account
     * @return string What the wrong passwords are counted for: the account, else the login as it was typed
     */
    protected function getLockSubject(string $login, int|string $hostAccountId): string
    {
        return (string) ConfigboxSignInLockout::getSubject($login, $hostAccountId);
    }

    /**
     * @return int How long the lock still lasts, in seconds; 0 for none
     */
    protected function getLockSecondsLeft(string $lockSubject): int
    {
        return (int) ConfigboxSignInLockout::getSecondsLeft($lockSubject);
    }

    /**
     * Counts a wrong password.
     *
     * @param int|string $hostAccountId '' for a login that names no account
     * @return bool Whether that locked the account
     */
    protected function recordFailure(string $lockSubject, int|string $hostAccountId): bool
    {
        return (bool) ConfigboxSignInLockout::recordFailure($lockSubject, $hostAccountId);
    }

    protected function clearLock(string $lockSubject): void
    {
        ConfigboxSignInLockout::clear($lockSubject);
    }
}
