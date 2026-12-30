<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * A role of the host as CBX shows and changes it.
 */
class StaffRole
{
    /** People who sign in to the back office */
    public const BACK_OFFICE = 'back_office';

    /** People who only sign in to the website (approvers) */
    public const WEBSITE = 'website';

    /**
     * @param int|string $id The host's
     * @param int $depth How deep it is in the host's tree of roles, 0 for the top
     * @param array<string, array{state: string, from: string}> $rights permission => StaffRights::GIVEN, INHERITED or DENIED
     *        and the title of the role or place it comes from. A permission that is not here is not given
     * @param bool $isFull Whether it may do everything in the host
     * @param bool $opensCbx Whether its people may sign in to the back office and open CBX there
     * @param bool $signsInOnWebsite Whether its people may sign in on the website
     * @param bool $onlyOwnPartners Whether it is for regional sales managers
     * @param int $people How many accounts have it
     * @param string $fingerprint Changes when the rights change: StaffRights::saveRole()
     */
    public function __construct(
        public readonly int|string $id,
        public readonly string $title,
        public readonly int $depth = 0,
        public readonly array $rights = [],
        public readonly bool $isFull = false,
        public readonly bool $opensCbx = false,
        public readonly bool $signsInOnWebsite = false,
        public readonly bool $onlyOwnPartners = false,
        public readonly int $people = 0,
        public readonly string $fingerprint = '',
    ) {
    }

    /**
     * Whether the role has anything to do with CBX: it opens it, or gives or closes something in it.
     */
    public function concernsCbx(): bool
    {
        return $this->isFull || $this->opensCbx || $this->onlyOwnPartners || $this->rights !== [];
    }
}
