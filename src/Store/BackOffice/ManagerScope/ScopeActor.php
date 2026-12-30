<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use ReflectionClass;

/**
 * Whose regional scope a request asks about when it is not its own back-office user's: a process without a
 * signed-in user that decides for somebody named (the test automation, a command run for somebody).
 *
 * Two ways to name the account:
 *
 * - actAs(), for code that takes this service;
 * - the public static property of the name from before the namespaces
 *   (`ConfigboxCommerce2ManagerScope::$actingUserId = 448`), which ConfigboxApprovals::actAs() and test code set
 *   directly. A property cannot forward, so it is read here, at the moment the identity is worked out
 *   (ManagerIdentity) - exactly when the old class read it.
 *
 * Naming somebody does not make the identity forget whom it found before: whoever names an account calls
 * ScopeMemory::forget() afterwards (the old class's forget() and flushCache()), as the callers of the old
 * property do.
 *
 * WHAT IS NO ACCOUNT ID NAMES NOBODY_KNOWN. The old property takes any value. A whole number, as a number or as
 * its text (spaces around it do not count), is the account. Anything else - TRUE, a text like "abc" or "12abc",
 * a number with a fraction, a list, an object - is NOBODY_KNOWN: the identity takes that for a manager without
 * sales partners, who sees nothing.
 *
 * NOT A PERMISSION. The account named is only whose sales partners the scope narrows to. A caller that acts for
 * somebody checks that person's rights itself.
 */
class ScopeActor
{
    /** Somebody was named, with a value that is no account id: nobody the host could know */
    public const NOBODY_KNOWN = -1;

    /** The class from before the namespaces, whose public static $actingUserId names the account as well */
    protected const OLD_CLASS = 'ConfigboxCommerce2ManagerScope';

    /** The account named through actAs(); null for none */
    protected ?int $userId = null;

    /**
     * Names the account whose scope the rest of the request asks about; null for the request's own user again.
     */
    public function actAs(?int $userId): void
    {
        $this->userId = $userId;
    }

    /**
     * @return int|null The account named, by actAs() or else by the old class's property; null when the scope is
     *                  the request's own back-office user's
     */
    public function getUserId(): ?int
    {
        return $this->userId ?? $this->getUserIdOfOldName();
    }

    /**
     * What the public static property of the old class says. A class that was never loaded in this process
     * holds nothing, and is not loaded for the question.
     *
     * @return int|null The account; NOBODY_KNOWN for a value that is no account id (see the class)
     */
    protected function getUserIdOfOldName(): ?int
    {
        if (!\class_exists(static::OLD_CLASS, false)) {
            return null;
        }

        $value = (new ReflectionClass(static::OLD_CLASS))->getStaticProperties()['actingUserId'] ?? null;

        if ($value === null) {
            return null;
        }

        if (\is_int($value)) {
            return $value;
        }

        // Spaces around the number are what PHP reads past as well
        if (\is_string($value) && \preg_match('/^\s*-?[0-9]{1,18}\s*$/', $value) === 1) {
            return (int) \trim($value);
        }

        return self::NOBODY_KNOWN;
    }
}
