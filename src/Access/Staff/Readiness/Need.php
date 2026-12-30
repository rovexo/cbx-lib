<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Staff\Readiness;

/**
 * One thing a person needs for what their roles let them do.
 */
class Need
{
    public const IN_PLACE = 'in_place';

    /** Without it the person cannot do the work */
    public const MISSING = 'missing';

    /** Worth knowing; the person can work all the same */
    public const NOTE = 'note';

    /**
     * @param string $state One of the constants
     * @param string $short For the lists, where it is not in place: "No e-mail address"
     * @param string $fix The key of a Fix (NeedFixes) that puts it in place, or ''
     * @param string $url Where somebody puts it in place, or ''
     * @param string $action What the button for the fix or the link says
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $text,
        public readonly string $state = self::IN_PLACE,
        public readonly string $short = '',
        public readonly string $fix = '',
        public readonly string $url = '',
        public readonly string $action = '',
    ) {
    }

    public function isMissing(): bool
    {
        return $this->state === self::MISSING;
    }
}
