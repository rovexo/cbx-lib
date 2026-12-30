<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Knowledge;

use Error;
use Stringable;

/**
 * Reads values nobody typed: what a store's observer declared, what a record holds, what a setting says. The
 * advisor's old code cast them with (string) and (int); these give the same text and number for every value.
 */
class LooseValue
{
    /**
     * A value as the text PHP makes of it: a number as written, TRUE as "1", FALSE and NULL as ''. A list reads
     * as the word "Array", as it always did (without PHP's warning); an object that cannot be a text is an Error,
     * as it always was.
     */
    public static function text(mixed $value): string
    {
        if ($value === null || \is_scalar($value)) {
            return (string) $value;
        }

        if (\is_array($value)) {
            return 'Array';
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        throw new Error('Object of class ' . \get_debug_type($value) . ' could not be converted to string');
    }

    /**
     * A value as the whole number PHP makes of it: a text by its leading digits, NULL as 0, a list as 0 when it is
     * empty and 1 otherwise, an object as 1 (without PHP's warning).
     */
    public static function number(mixed $value): int
    {
        if ($value === null || \is_scalar($value)) {
            return (int) $value;
        }

        if (\is_array($value)) {
            return $value === [] ? 0 : 1;
        }

        return 1;
    }

    /**
     * A value as the number PHP makes of it, with its decimals: a text by its leading number, NULL as 0.0, a list
     * as 0.0 when it is empty and 1.0 otherwise, an object as 1.0.
     */
    public static function decimal(mixed $value): float
    {
        if ($value === null || \is_scalar($value)) {
            return (float) $value;
        }

        if (\is_array($value)) {
            return $value === [] ? 0.0 : 1.0;
        }

        return 1.0;
    }

    /**
     * A value as a list: a list as it is, NULL as an empty one, a single value as a list of it, an object as its
     * public properties.
     *
     * @return array<array-key, mixed>
     */
    public static function items(mixed $value): array
    {
        return (array) $value;
    }
}
