<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Journal;

/**
 * Reads the loose records of a turn - its diagnostic record, a tool's result, a model's answer - the way the
 * code from before the types did: each is decoded JSON or put together by hand, so a value may be anything.
 */
class TraceValues
{
    /**
     * A value below a record, by its keys in turn; null where a step is missing or the value is NULL (what
     * `isset()` asks).
     */
    public static function at(mixed $record, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            if (!\is_array($record) || !isset($record[$key])) {
                return null;
            }

            $record = $record[$key];
        }

        return $record;
    }

    /**
     * A value as the text PHP makes of it: a number as written, TRUE as "1", FALSE and NULL as ''. A list reads
     * as the word "Array", as it always did (without PHP's warning); an object that cannot be a text is ''.
     */
    public static function text(mixed $value): string
    {
        if ($value === null || \is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : '';
    }

    /**
     * A value as the whole number PHP makes of it: a text by its leading digits, a list that holds something as 1.
     */
    public static function int(mixed $value): int
    {
        if ($value === null || \is_scalar($value)) {
            return (int) $value;
        }

        return (\is_array($value) && $value === []) ? 0 : 1;
    }

    /**
     * A value as a list: a list as it is, NULL as an empty one, a single value as a list of it.
     *
     * @return array<array-key, mixed>
     */
    public static function items(mixed $value): array
    {
        return (array) $value;
    }
}
