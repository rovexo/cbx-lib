<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Invitations;

/**
 * An invitation of somebody who is to work for the store, with the roles they get.
 */
class StaffInvitation
{
    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const WITHDRAWN = 'withdrawn';

    /** Never written: what an open invitation is once its link has run out */
    public const EXPIRED = 'expired';

    /**
     * @param list<string> $roleIds The host's roles, StaffRole::$id as text
     * @param int $inviterId The host's account of who invites
     * @param string $status SENT, ACCEPTED, WITHDRAWN or EXPIRED
     * @param string $expiresAt In UTC, as the database writes it; so is $sentAt
     * @param int $accountId The host's account that came of it; 0 before that
     */
    public function __construct(
        public readonly int $id,
        public readonly string $email,
        public readonly string $firstName,
        public readonly string $lastName,
        public readonly string $languageTag,
        public readonly array $roleIds,
        public readonly string $note,
        public readonly int $inviterId,
        public readonly string $inviterName,
        public readonly string $status,
        public readonly string $expiresAt,
        public readonly string $sentAt,
        public readonly int $accountId = 0,
    ) {
    }

    public function getName(): string
    {
        return \trim($this->firstName . ' ' . $this->lastName);
    }

    /** Whether its link works */
    public function isOpen(): bool
    {
        return $this->status === self::SENT;
    }

    /** Whether it can be sent again or withdrawn */
    public function isUnfinished(): bool
    {
        return $this->status === self::SENT || $this->status === self::EXPIRED;
    }
}
