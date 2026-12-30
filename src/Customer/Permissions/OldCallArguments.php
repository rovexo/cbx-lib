<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Permissions;

/**
 * Reads what callers of ConfigboxPermissionHelper passed, for the typed services behind it.
 *
 * The old methods had no types: ids came as numbers, as text, as NULL, FALSE or '' - and whatever else a caller
 * had at hand. The services take a whole number or null. This says in one place which is meant, so that every
 * old method reads its argument the same way. Pure functions: nothing is asked, nothing is kept.
 */
class OldCallArguments
{
    /**
     * A customer (#__cbx_users), as the customer-group questions took it.
     *
     * @return int|null Null for the customer of the request (NULL, 0, '', FALSE - what PHP calls equal to NULL); the
     *                  number, also as text; -1, an id nobody has, for what is no number (the text 'abc', '0', a
     *                  list): such a customer has no record and is in the store's default group, as before
     */
    public static function toCustomerId(mixed $value): ?int
    {
        if ($value == null) {
            return null;
        }

        return (\is_scalar($value) && (int) $value !== 0) ? (int) $value : -1;
    }

    /**
     * An account of the website, as the back-office questions took it.
     *
     * @return int|null Null for NULL: the user of the request. A whole number, also as text ('42', 42.0), is that
     *                  account. What is empty ('', FALSE, an empty list) is 0, which the hosts read as they read it
     *                  before (Joomla and WordPress: the user of the request). Everything else - text that is no
     *                  number, a number with decimals, TRUE, a list, an object - is -1, an id nobody has: what
     *                  cannot be an id never names an account.
     */
    public static function toAccountId(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (\is_int($value)) {
            return $value;
        }

        if (\is_numeric($value) && (int) $value == $value) {
            return (int) $value;
        }

        return $value ? -1 : 0;
    }

    /**
     * The name of a cart action.
     *
     * NULL, FALSE and a list become '' - no action, which the observers refuse the way they always did (the order
     * observer of the component stops the request for an action it has no list for). TRUE and an object are not
     * passed on at all: the old code read TRUE as every action at once and failed on an object.
     *
     * @return string|null A text as it is, a number as text; null for what the caller refuses without asking
     */
    public static function toAction(mixed $value): ?string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_int($value) || \is_float($value)) {
            return (string) $value;
        }

        return ($value === true || \is_object($value)) ? null : '';
    }
}
