<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

/**
 * Somebody cannot do the second step of their sign-in any more: their request for help, or the reset that answered it.
 */
class HelpRequest
{
    /** They asked; nobody has reset the sign-in yet */
    public const ASKED = 'asked';

    /** Reset: the link went out */
    public const SENT = 'sent';

    /** The link was used, and no new passkey or app is set up yet */
    public const OPENED = 'opened';

    /** Set up again, or not needed any more */
    public const FINISHED = 'finished';

    /**
     * @param string $status One of the constants
     * @param string $askedAt In UTC, '' when nobody asked; so are the other times
     */
    public function __construct(
        public readonly int $id,
        public readonly int|string $accountId,
        public readonly int $customerId,
        public readonly string $status,
        public readonly bool $isStolen,
        public readonly string $askedAt,
        public readonly string $resetByName,
        public readonly string $resetAt,
        public readonly string $expiresAt,
    ) {
    }

    /** Whether the old sign-in is gone and the new one is not set up: the password alone lets nobody in */
    public function isReset(): bool
    {
        return $this->status === self::SENT || $this->status === self::OPENED;
    }

    public function hasRunOut(string $now): bool
    {
        return $this->status === self::SENT && $this->expiresAt < $now;
    }
}
