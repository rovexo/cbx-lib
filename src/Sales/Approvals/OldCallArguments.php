<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use Stringable;
use TypeError;

/**
 * Reads what callers of ConfigboxApprovalRecipients and ConfigboxApprovals passed, for the typed services
 * behind them.
 *
 * The old methods had no types: an account came as a number, as text, as NULL - and whatever else a caller had
 * at hand. This says in one place which is meant, so that every old method reads its argument the same way.
 * Pure functions: nothing is asked, nothing is kept.
 */
class OldCallArguments
{
    /**
     * An account or a group of the host.
     *
     * @return int|string A number or a text as it came; any other single value as its text (TRUE is '1', NULL
     *                    and FALSE are '', 5.0 is '5'), which names the account it always named; a list or an
     *                    object is nobody ('')
     */
    public static function toId(mixed $value): int|string
    {
        if (\is_int($value) || \is_string($value)) {
            return $value;
        }

        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * An id of a record, a number of rows: a single value as the whole number PHP reads from it, a list or a
     * record 0 (nothing has that id).
     */
    public static function toWholeNumber(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * A kind of approval, a row of the lists or a setting's key: the name PHP made of the value when it was
     * the key of a list.
     *
     * @return string NULL is '', TRUE '1', FALSE '0', a number with decimals its whole part
     * @throws TypeError For a list or an object, which PHP refused as a key as well: nobody is told about, and
     *                   nothing is written for, a kind that has no name
     */
    public static function toKey(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_bool($value) || \is_float($value)) {
            return (string) (int) $value;
        }

        if ($value !== null && !\is_int($value)) {
            throw new TypeError('Cannot use a value of type ' . \get_debug_type($value) . ' as the name of a kind of approval or of a setting');
        }

        return (string) $value;
    }

    /**
     * @return string A single value as its text; a list or an object without a text of its own is ''
     */
    public static function toText(mixed $value): string
    {
        return (\is_scalar($value) || $value instanceof Stringable) ? (string) $value : '';
    }
}
