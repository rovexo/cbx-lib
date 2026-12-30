<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\WholePlatform;

/**
 * The host's second sign-in step and passkeys, asked the way the sign-in always asked them: each time, and
 * whether or not the host says it has them.
 *
 * The factors are the host's (Joomla: com_users' multi-factor authentication and its passkey plugin; WordPress,
 * Magento and standalone: ConfigBox's own store behind the platform). A factor set up on ConfigBox's page is
 * asked for by the host's own sign-in too.
 *
 * Why not the platform interface `Framework\Platform\AccountSecurity`: the container has that one only on a
 * host that says it has a second step or passkeys, and decides it once per request. WordPress and Magento say
 * no until their own sign-in is guarded, which they tell the platform after the component started - a decision
 * taken before that would switch the second step off for the whole request. And a host that says no still
 * answers for the factors it keeps: staff can still remove them, and a sign-in that waits for its second step
 * can still finish. So everything here goes to the platform when it is asked.
 *
 * Accounts are the host's ids: whole numbers on every host; a text of digits is read as its number.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\HostFactors`.
 */
class HostFactors
{
    public function __construct(protected WholePlatform $platform)
    {
    }

    /**
     * @return array{secondFactor: bool, passkeys: bool} secondFactor: an authenticator app and backup codes;
     *         passkeys: for signing in without a password and as a second step
     */
    public function getSupport(): array
    {
        $support = new Row($this->platform->array('getAccountSecuritySupport'));

        return ['secondFactor' => !empty($support->raw('secondFactor')), 'passkeys' => !empty($support->raw('passkeys'))];
    }

    /**
     * @return array<array-key, array<array-key, mixed>> The account's factors as the host describes and numbers
     *         them: id, kind (authenticator | backup_codes | passkey | other), title, createdAt, lastUsedAt,
     *         remaining, checkedHere - never with a secret. None when the host answers something else
     */
    public function getOf(int|string $hostAccountId): array
    {
        $factors = [];

        foreach ($this->platform->array('getSignInFactors', $hostAccountId) as $at => $factor) {
            if (\is_array($factor)) {
                $factors[$at] = $factor;
            } elseif (\is_object($factor)) {
                $factors[$at] = \get_object_vars($factor);
            }
        }

        return $factors;
    }

    /**
     * Whether a sign-in with the account's password must be followed by a second step: the rule the host's own
     * sign-in applies.
     */
    public function needsSecondStep(int|string $hostAccountId): bool
    {
        return $this->platform->bool('needsSecondSignInStep', $hostAccountId);
    }

    /**
     * Checks a code of the second step. A backup code is used up by a correct check.
     *
     * @param string $kind authenticator | backup_code
     */
    public function checkCode(int|string $hostAccountId, string $kind, string $code): bool
    {
        return $this->platform->bool('checkSecondFactorCode', $hostAccountId, $kind, $code);
    }

    /**
     * Checks what the browser answered to a passkey request.
     */
    public function checkPasskey(int|string $hostAccountId, string $response): bool
    {
        return $this->platform->bool('checkPasskeySignIn', $hostAccountId, $response);
    }

    /**
     * Removes every factor of the account.
     *
     * @return bool False when the host could not, or answered nothing
     */
    public function removeAll(int|string $hostAccountId): bool
    {
        return $this->platform->bool('removeAllSignInFactors', $hostAccountId);
    }

    /**
     * Tells the host that the account just signed in passed its second step, so that the host does not ask
     * again in this session.
     */
    public function confirmSecondStep(): void
    {
        $this->platform->run('confirmSecondSignInStep');
    }

    /**
     * Whether the host has a page of its own for a second step that ConfigBox cannot check.
     */
    public function hasOwnSecondStepPage(): bool
    {
        // Only '' says "none": a host that has the question and answers nothing has always counted as one with a page
        return $this->platform->has('getSecondSignInStepUrl') && $this->platform->call('getSecondSignInStepUrl', '') !== '';
    }
}
