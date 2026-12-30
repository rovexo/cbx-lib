<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use ConfigboxRateLimitHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The second step of the sign-in that waits: the ways it can be done, and the check.
 *
 * Wrong codes are counted twice: per waiting sign-in (PendingSignIns::MAX_TRIES, then it has to start over)
 * and per account over time (the rate limit `signin_second_step`), so that starting over again and again
 * does not give more tries.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SecondStep`.
 */
class SecondStep
{
    /** The second step passed */
    public const OK = 'ok';

    /** The code or the passkey was not right */
    public const WRONG = 'wrong';

    /** Too many tries: the sign-in has to start again */
    public const LOCKED = 'locked';

    /** Nothing waits (any more) */
    public const EXPIRED = 'expired';

    public function __construct(
        protected PendingSignIns $pending,
        protected SecuritySupport $support,
        protected HostFactors $host
    ) {
    }

    /**
     * The ways an account can do its second step.
     *
     * @return list<string> Of authenticator, backup_code, passkey, elsewhere (a factor only the host's own page
     *                      checks), in the order the host lists the factors, backup codes last
     */
    #[LegacyName('ConfigboxAccountSecurity::getSecondStepMethods')]
    public function getMethods(int|string $hostAccountId): array
    {
        $methods = [];
        $hasOther = false;

        foreach ($this->host->getOf($hostAccountId) as $factor) {
            $kind = $factor['kind'] ?? null;

            if ($kind === 'authenticator') {
                $methods['authenticator'] = true;
            } elseif ($kind === 'backup_codes' && (new Row($factor))->int('remaining') > 0) {
                $methods['backup_code'] = true;
            } elseif ($kind === 'passkey' && $this->support->hasPasskeys()) {
                $methods['passkey'] = true;
            } elseif ($kind === 'other') {
                $hasOther = true;
            }
        }

        if ($hasOther && $this->host->hasOwnSecondStepPage()) {
            $methods['elsewhere'] = true;
        }

        // A backup code is for when nothing else is at hand
        if (isset($methods['backup_code'])) {
            unset($methods['backup_code']);
            $methods['backup_code'] = true;
        }

        return \array_keys($methods);
    }

    /**
     * Checks the second step of the sign-in that waits. A passed step leaves the sign-in waiting: whoever
     * asked finishes it (SignInCompletion::completePending()), and a second check after that finds nothing.
     *
     * @param string $method authenticator | backup_code | passkey; anything else is a wrong try
     * @param string $value The code, or for a passkey what the browser answered
     * @return string OK | WRONG | LOCKED (too many tries - start again) | EXPIRED (nothing waits)
     */
    #[LegacyName('ConfigboxAccountSecurity::checkPendingSecondStep')]
    public function check(string $method, string $value): string
    {
        $pending = $this->pending->get();

        if ($pending === null) {
            return self::EXPIRED;
        }

        $waiting = new Row($pending);
        $hostAccountId = $waiting->raw('platformUserId');
        $hostAccountId = (\is_int($hostAccountId) || \is_string($hostAccountId)) ? $hostAccountId : $waiting->string('platformUserId');

        if (!$this->isWithinLimit((string) $hostAccountId) || $waiting->int('tries') >= PendingSignIns::MAX_TRIES) {
            $this->pending->clear();

            return self::LOCKED;
        }

        $passed = false;

        if ($method === 'passkey') {
            $passed = $this->host->checkPasskey($hostAccountId, $value);
        } elseif ($method === 'authenticator' || $method === 'backup_code') {
            $passed = $this->host->checkCode($hostAccountId, $method, $value);
        }

        if (!$passed) {
            if ($this->pending->countWrongTry($pending) >= PendingSignIns::MAX_TRIES) {
                $this->pending->clear();

                return self::LOCKED;
            }

            return self::WRONG;
        }

        return self::OK;
    }

    /**
     * Counts a try against the account's limit of second steps over time.
     *
     * @return bool False when the account has used up its tries for now
     */
    protected function isWithinLimit(string $hostAccountId): bool
    {
        $limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'account:' . $hostAccountId);

        return !empty($limit['allowed']);
    }
}
