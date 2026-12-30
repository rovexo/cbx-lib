<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

/**
 * Reads what a token's payload or a stored record says, as the casts of the class from before did: the licence
 * server signs what it sends, so odd types are not expected, and where they come they must not decide anything
 * differently than before.
 */
class Claims
{
    /**
     * @return string As `(string)` made it: a number as its text, TRUE as '1', nothing as ''. A list is 'Array'
     *                (without the warning PHP gave); an object that is no text is ''
     */
    public static function text(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_int($value) || \is_float($value) || \is_bool($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : '';
    }

    /**
     * @return int As `(int)` made it: the number a text starts with, 1 for TRUE and for a list with something in it
     */
    public static function int(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_float($value) || \is_bool($value) || \is_string($value)) {
            return (int) $value;
        }

        if (\is_array($value)) {
            return ($value === []) ? 0 : 1;
        }

        return ($value === null) ? 0 : 1;
    }

    /**
     * @param array<array-key, mixed>|null $from
     * @return mixed What is under the keys, one level each; null where a level is missing or no list
     */
    public static function at(?array $from, string ...$keys): mixed
    {
        $value = $from;

        foreach ($keys as $key) {
            if (!\is_array($value) || !isset($value[$key])) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed> What a JSON text holds when it is a list or a record; else nothing
     */
    public static function decode(?string $json): array
    {
        $decoded = \json_decode((string) $json, true);

        return \is_array($decoded) ? $decoded : [];
    }
}
