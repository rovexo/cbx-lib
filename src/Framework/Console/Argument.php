<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * A word a command takes by its place: `migrate:unblock <name>`.
 */
class Argument
{
    /**
     * @param bool $isList Takes all the words that are left. Only the last argument can.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $text,
        public readonly bool $isRequired = true,
        public readonly bool $isList = false,
        public readonly ?string $default = null,
    ) {
    }
}
