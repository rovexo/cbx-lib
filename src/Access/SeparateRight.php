<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

/**
 * A right that no level of an area includes and that is always given on purpose: a decision, or personal data.
 */
class SeparateRight
{
    /**
     * @param string $permission The whole name: `quotes:price`
     * @param string $label For people, translated
     * @param string $allows What it allows, in one sentence, translated
     * @param string $hint What to watch out for, translated; '' for nothing
     * @param bool $isDecision Whether it decides about a request (and somebody can be named for it)
     */
    public function __construct(
        public readonly string $permission,
        public readonly string $label,
        public readonly string $allows,
        public readonly string $hint = '',
        public readonly bool $isDecision = true,
    ) {
    }
}
