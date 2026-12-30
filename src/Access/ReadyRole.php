<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Rovexo\CbxCore\Framework\Platform\StaffRole;

/**
 * A role CBX offers ready-made. The store changes it afterwards as it likes; CBX never sets it back.
 */
class ReadyRole
{
    /**
     * @param string $key Its name for the program: `quote_desk`
     * @param string $title For people, in the store's language: the title of the host's role
     * @param string $purpose Who it is for, in one sentence
     * @param list<string> $permissions
     * @param string $place StaffRole::BACK_OFFICE or StaffRole::WEBSITE
     * @param bool $onlyOwnPartners Whether it is for regional sales managers
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $purpose,
        public readonly array $permissions,
        public readonly string $place = StaffRole::BACK_OFFICE,
        public readonly bool $onlyOwnPartners = false,
    ) {
    }
}
