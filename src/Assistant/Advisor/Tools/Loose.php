<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

/**
 * Reads the loose data the advisor's tools deal in: what a model sent as a tool's input and what a runtime API
 * task answered (decoded JSON, so texts, numbers, booleans, NULL and arrays of them).
 *
 * Pure functions that give exactly what PHP's own casts gave in the old class, without their warnings: a key
 * that is missing reads as NULL, a list read as a number is 1 (0 when empty) and as a text is `Array`.
 */
class Loose
{
    /**
     * What is at a path of keys.
     *
     * @return mixed NULL where a step is no array or the key is not there (also where the value is NULL)
     */
    public static function at(mixed $data, int|string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!\is_array($data) || !isset($data[$key])) {
                return null;
            }

            $data = $data[$key];
        }

        return $data;
    }

    /**
     * As `(int) $value`.
     */
    public static function int(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        if ($value === null || \is_scalar($value)) {
            return (int) $value;
        }

        if (\is_array($value)) {
            return ($value === []) ? 0 : 1;
        }

        return 1;
    }

    /**
     * As `(float) $value`.
     */
    public static function float(mixed $value): float
    {
        if ($value === null || \is_scalar($value)) {
            return (float) $value;
        }

        if (\is_array($value)) {
            return ($value === []) ? 0.0 : 1.0;
        }

        return 1.0;
    }

    /**
     * As `(string) $value`.
     */
    public static function text(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if ($value === null || \is_scalar($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        return \is_array($value) ? 'Array' : '';
    }

    /**
     * @return array<array-key, mixed> The value when it is an array, else an empty one
     */
    public static function rows(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }
}
