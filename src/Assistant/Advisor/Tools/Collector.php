<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use Error;
use stdClass;

/**
 * The turn's collector, as the tools write to it.
 *
 * The collector is a plain object without declared fields (the advisor's turn, the checkout assistant's turn and
 * the test automation each make their own, with different fields), so a tool appends to a list that may not be
 * there yet. Pure functions.
 */
class Collector
{
    /**
     * @return stdClass The collector
     * @throws Error When a tool that writes to the collector was run without one
     */
    public static function need(?stdClass $turn): stdClass
    {
        if ($turn === null) {
            throw new Error('Attempt to assign property on null: the tool was run without the turn\'s collector');
        }

        return $turn;
    }

    /**
     * Appends an entry to one of the collector's lists (as `$turn->list[] = $entry`); the list is made when missing.
     */
    public static function add(stdClass $turn, string $list, mixed $entry): void
    {
        $entries = $turn->{$list} ?? [];

        if (!\is_array($entries)) {
            throw new Error('Cannot use a scalar value as an array: the collector\'s ' . $list);
        }

        $entries[] = $entry;
        $turn->{$list} = $entries;
    }

    /**
     * Sets an entry of one of the collector's lists by its key (as `$turn->list[$key] = $entry`).
     */
    public static function put(stdClass $turn, string $list, int|string $key, mixed $entry): void
    {
        $entries = $turn->{$list} ?? [];

        if (!\is_array($entries)) {
            throw new Error('Cannot use a scalar value as an array: the collector\'s ' . $list);
        }

        $entries[$key] = $entry;
        $turn->{$list} = $entries;
    }

    /**
     * @return array<array-key, mixed> One of the collector's lists; empty when it is not there
     */
    public static function rows(?stdClass $turn, string $list): array
    {
        return ($turn !== null) ? Loose::rows($turn->{$list} ?? null) : [];
    }
}
