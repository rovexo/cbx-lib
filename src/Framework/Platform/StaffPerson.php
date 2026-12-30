<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * An account of the host that works in CBX or decides something for the store, as CBX shows it.
 */
class StaffPerson
{
    /**
     * @param list<int|string> $roleIds The host's roles the person has, StaffRole::$id. All of them, also those that
     *        give nothing in CBX
     * @param bool $isBlocked Whether the host lets the person sign in nowhere
     * @param bool $isFull Whether the person may do everything in the host
     * @param string $lastVisit When the person was last signed in, in UTC as the database writes it; '' for never or unknown
     * @param string $fingerprint Changes when the person's roles change: StaffRights::setRoles()
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $username = '',
        public readonly string $email = '',
        public readonly array $roleIds = [],
        public readonly bool $isBlocked = false,
        public readonly bool $isFull = false,
        public readonly string $lastVisit = '',
        public readonly string $fingerprint = '',
    ) {
    }
}
