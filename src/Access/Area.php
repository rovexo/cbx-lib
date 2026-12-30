<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

/**
 * One area of the store that permissions are given for: the catalogue, the quotes ...
 */
class Area
{
    /**
     * @param string $name As it stands in a permission: `quotes` in `quotes:view`. Small letters, digits and _
     * @param string $label For people, translated
     * @param string $covers What belongs to it, in one sentence, translated
     * @param string $hint What to watch out for, translated; '' for nothing
     * @param list<string> $levels The levels it can be given at: Permissions::LEVEL_VIEW, LEVEL_MANAGE
     * @param bool $isOwn Whether the store added it (a customization)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $covers,
        public readonly string $hint = '',
        public readonly array $levels = [Permissions::LEVEL_VIEW, Permissions::LEVEL_MANAGE],
        public readonly bool $isOwn = false,
    ) {
    }
}
