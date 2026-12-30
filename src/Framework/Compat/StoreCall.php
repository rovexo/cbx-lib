<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

/**
 * Calls what a store wrote - an observer, a function named in a field's definition - by the rules of the store's file.
 *
 * In a file with strict types PHP turns `call_user_func($callback, '17')` into a plain call, and that follows the rules
 * of the calling file: a store's `function (int $id)` would refuse the '17' that a database gives, which it has always
 * been called with. The detour here is what makes PHP call it itself, and then '17' becomes 17.
 */
class StoreCall
{
    /**
     * @template T
     * @param callable(never ...): T $callable
     * @return T
     */
    public static function call(callable $callable, mixed ...$arguments): mixed
    {
        return self::callWith($callable, $arguments);
    }

    /**
     * @template T
     * @param callable(never ...): T $callable
     * @param array<array-key, mixed> $arguments An entry that is a reference is one for the callable too
     * @return T
     */
    public static function callWith(callable $callable, array $arguments): mixed
    {
        return (\call_user_func_array(...))($callable, $arguments);
    }
}
