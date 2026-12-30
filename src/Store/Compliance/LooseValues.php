<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

/**
 * Reads what the feature list and the country rules hold. Both are open to a store (its own rules file, two
 * events), so a value may be anything: what is no plain value counts as none.
 */
class LooseValues
{
    /**
     * @return string The value as a text; '' for none and for what is no plain value (a list, an object)
     */
    public static function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return int The value as a whole number; 0 for none and for what is no plain value
     */
    public static function number(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @return array<array-key, mixed> The value when it is a list, else an empty one
     */
    public static function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }
}
