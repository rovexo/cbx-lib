<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Definitions;

/**
 * What a definition's `appliesWhen` says about one other field: the values with which the field applies, and the ones
 * (written with a `!`) with which it does not.
 *
 * kenedo.setPropertyVisibility() in assets/kenedo/kenedo.js reads the same definitions in the browser: keep both in
 * step, or a form hides a field that is still checked here.
 */
class Conditions
{
    /**
     * @param mixed $values A value or a list of them
     * @return array{list<string>, list<string>} One of the first has to match (when there are any), none of the second
     *                                           may; without their `!`
     */
    public function split(mixed $values): array
    {
        $wanted = [];
        $unwanted = [];

        foreach (\is_array($values) ? $values : [$values] as $value) {
            $value = \is_scalar($value) ? (string) $value : '';

            if (\str_starts_with($value, '!')) {
                $unwanted[] = \substr($value, 1);
            } else {
                $wanted[] = $value;
            }
        }

        return [$wanted, $unwanted];
    }
}
