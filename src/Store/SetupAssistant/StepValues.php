<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

/**
 * Reads what a step's definition holds. The definitions are open to a store (its own step classes, the event
 * onConfigboxGetSetupSteps), so a value may be anything: what is no plain value counts as none.
 */
class StepValues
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
     * @return int The value as the whole number PHP's (int) always read from it: a filled list or an object is 1
     */
    public static function wholeNumber(mixed $value): int
    {
        if (\is_array($value)) {
            return $value ? 1 : 0;
        }

        if (\is_object($value)) {
            return 1;
        }

        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @return int|string An account or a group of the host: a number or a text as it came, any other plain value
     *                    as its text, nobody ('') for a list or an object
     */
    public static function id(mixed $value): int|string
    {
        if (\is_int($value) || \is_string($value)) {
            return $value;
        }

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<array-key, mixed> The value when it is a list; a plain value as a list of that one (what PHP's
     *                                 (array) makes of it); nothing for NULL
     */
    public static function map(mixed $value): array
    {
        if (\is_array($value)) {
            return $value;
        }

        return ($value === null || \is_object($value)) ? [] : [$value];
    }

    /**
     * @return list<string> The plain values of a list, as texts
     */
    public static function texts(mixed $value): array
    {
        $out = [];

        foreach (self::map($value) as $item) {
            if (\is_scalar($item)) {
                $out[] = (string) $item;
            }
        }

        return $out;
    }
}
