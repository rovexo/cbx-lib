<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * The sign-in that waits for its second step. The password was right and the account has a second factor:
 * the sign-in waits in ConfigBox's session until the second step passed. Nothing is signed in to the host
 * before that - the host would otherwise put its own second-step page in front of every request.
 *
 * One sign-in waits per session; a new one takes the place of the one before. It lapses after SECONDS, and
 * after MAX_TRIES wrong codes it has to start over (SecondStep).
 *
 * What waits: cbUserId (the customer, 0 when the record is still to be found), platformUserId (the host
 * account, as text), remember, context (signin | oauth), expires (a time stamp), tries (wrong codes so far).
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\PendingSignIns`.
 */
class PendingSignIns
{
    /** How long a sign-in waits for its second step, in seconds */
    public const SECONDS = 600;

    /** Wrong codes one waiting sign-in may take before it has to start over */
    public const MAX_TRIES = 5;

    /** The session's key of the sign-in that waits for its second step */
    public const SESSION_KEY = 'cbx_signin_pending';

    /** The session's key of a passkey sign-in (without a password) that was started */
    public const PASSKEY_SESSION_KEY = 'cbx_passkey_signin';

    public function __construct(protected Session $session)
    {
    }

    /**
     * Lets a sign-in wait for its second step.
     *
     * @param int $customerId 0 when the customer record is found or made after the step
     * @param string $context Where it started: signin | oauth
     */
    #[LegacyName('ConfigboxAccountSecurity::startPendingSignIn')]
    public function start(int $customerId, int|string $hostAccountId, bool $remember, string $context = 'signin'): void
    {
        $this->session->set(self::SESSION_KEY, [
            'cbUserId' => $customerId,
            'platformUserId' => (string) $hostAccountId,
            'remember' => $remember,
            'context' => $context,
            'expires' => $this->now() + self::SECONDS,
            'tries' => 0,
        ]);
    }

    /**
     * @return array<array-key, mixed>|null cbUserId, platformUserId, remember, context, expires, tries, as the
     *                                      session keeps them; null when none waits or it ran out of time
     */
    #[LegacyName('ConfigboxAccountSecurity::getPendingSignIn')]
    public function get(): ?array
    {
        $pending = $this->session->get(self::SESSION_KEY);

        if (!\is_array($pending) || empty($pending['platformUserId'])) {
            return null;
        }

        $expires = $pending['expires'] ?? null;

        if ((\is_scalar($expires) ? (int) $expires : 0) < $this->now()) {
            $this->clear();

            return null;
        }

        return $pending;
    }

    #[LegacyName('ConfigboxAccountSecurity::clearPendingSignIn')]
    public function clear(): void
    {
        $this->session->delete(self::SESSION_KEY);
    }

    /**
     * Counts a wrong code for the sign-in that waits.
     *
     * @param array<array-key, mixed> $pending What get() gave
     * @return int How many wrong codes it has taken now
     */
    public function countWrongTry(array $pending): int
    {
        $tries = $pending['tries'] ?? null;
        $pending['tries'] = (\is_scalar($tries) ? (int) $tries : 0) + 1;

        $this->session->set(self::SESSION_KEY, $pending);

        return $pending['tries'];
    }

    protected function now(): int
    {
        return \time();
    }
}
