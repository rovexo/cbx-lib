<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use KenedoPlatform;
use ReflectionMethod;
use Stringable;

/**
 * The way to the platform object from before the interfaces (`KenedoPlatform::p()`), for the default
 * implementations under `Legacy\`: they take this class in their constructor, so that a test hands in
 * a platform of its own and nothing calls the static class from inside a method.
 *
 * The old platform's methods are untyped, and the four platforms do not agree on what "none" is
 * (`''`, `0`, `false`, `NULL`, no such method). The readers here ask a method and give its answer in
 * one type. A method the platform does not have answers "none" like one that has nothing to say.
 *
 * The platform is asked for when it is first needed, not when this class is made: a host may hand in
 * its own (`KenedoPlatform::setPlatform()`) after the services were wired.
 */
class LegacyPlatform
{
    /** @var array<string, bool> Whether the platform has a method of its own, per method that was asked for */
    protected array $ownMethods = [];

    /**
     * @param object|null $platform A platform to ask in the place of `KenedoPlatform::p()` (tests)
     */
    public function __construct(protected ?object $platform = null)
    {
    }

    public function get(): object
    {
        return $this->platform ?? KenedoPlatform::p();
    }

    /**
     * Whether the platform has a method: many are optional and only some hosts have them.
     *
     * What OldPlatform only passes on to an interface does not count: the interface is where the question came from.
     * A platform class that extends it has the methods it declares itself. Code that is not behind an interface takes
     * WholePlatform.
     */
    public function has(string $method): bool
    {
        $platform = $this->get();

        if (!$platform instanceof OldPlatform) {
            return \method_exists($platform, $method);
        }

        $key = $platform::class . '::' . $method;

        return $this->ownMethods[$key] ??= \method_exists($platform, $method)
            && !(\method_exists(OldPlatformForwards::class, $method)
                && (new ReflectionMethod($platform, $method))->getDeclaringClass()->getName() === OldPlatform::class);
    }

    /**
     * @return mixed What the method gave; null when the platform has no such method
     */
    public function call(string $method, mixed ...$arguments): mixed
    {
        return $this->has($method) ? $this->get()->{$method}(...$arguments) : null;
    }

    /**
     * @return string A text as it is; a number as text; '' for NULL, FALSE, a list and what cannot be text
     */
    public function string(string $method, mixed ...$arguments): string
    {
        return self::toString($this->call($method, ...$arguments));
    }

    /**
     * @return string|null As string(), but null for NULL and FALSE: for answers where '' and "none" differ
     */
    public function stringOrNull(string $method, mixed ...$arguments): ?string
    {
        $value = $this->call($method, ...$arguments);

        return ($value === null || $value === false) ? null : self::toString($value);
    }

    /**
     * @return int A number (as text too) as a whole number; 0 for NULL, FALSE, '' and what is no number
     */
    public function int(string $method, mixed ...$arguments): int
    {
        return self::toInt($this->call($method, ...$arguments));
    }

    /**
     * @return int|null As int(), but null for NULL, FALSE and what is no number
     */
    public function intOrNull(string $method, mixed ...$arguments): ?int
    {
        $value = $this->call($method, ...$arguments);

        return (\is_int($value) || \is_float($value) || (\is_string($value) && \is_numeric($value))) ? (int) $value : null;
    }

    /**
     * @return float|null A number (as text too); null for NULL, FALSE and what is no number
     */
    public function floatOrNull(string $method, mixed ...$arguments): ?float
    {
        $value = $this->call($method, ...$arguments);

        return (\is_int($value) || \is_float($value) || (\is_string($value) && \is_numeric($value))) ? (float) $value : null;
    }

    /**
     * @return bool TRUE and FALSE as they are; otherwise as PHP reads it (1, '1', a filled list are true; NULL, 0,
     *              '', '0' are false)
     */
    public function bool(string $method, mixed ...$arguments): bool
    {
        return (bool) $this->call($method, ...$arguments);
    }

    /**
     * @return bool|null As bool(), but null for NULL: for answers where "no" and "the host does not say" differ
     */
    public function boolOrNull(string $method, mixed ...$arguments): ?bool
    {
        $value = $this->call($method, ...$arguments);

        return ($value === null) ? null : (bool) $value;
    }

    /**
     * @return array<array-key, mixed> A list or a map as it is; [] for everything else
     */
    public function array(string $method, mixed ...$arguments): array
    {
        $value = $this->call($method, ...$arguments);

        return \is_array($value) ? $value : [];
    }

    /**
     * @return array<array-key, mixed>|null As array(), but null for what is no array
     */
    public function arrayOrNull(string $method, mixed ...$arguments): ?array
    {
        $value = $this->call($method, ...$arguments);

        return \is_array($value) ? $value : null;
    }

    /**
     * @return list<mixed> The values of a list or a map, numbered from 0; [] for everything else
     */
    public function list(string $method, mixed ...$arguments): array
    {
        return \array_values($this->array($method, ...$arguments));
    }

    /**
     * @return object|null An object as it is; null for everything else (FALSE and NULL among it)
     */
    public function objectOrNull(string $method, mixed ...$arguments): ?object
    {
        $value = $this->call($method, ...$arguments);

        return \is_object($value) ? $value : null;
    }

    /**
     * Calls a method whose answer does not matter.
     */
    public function run(string $method, mixed ...$arguments): void
    {
        $this->call($method, ...$arguments);
    }

    public static function toString(mixed $value): string
    {
        if (\is_string($value)) {
            return $value;
        }

        if (\is_int($value) || \is_float($value) || $value === true || $value instanceof Stringable) {
            return (string) $value;
        }

        return '';
    }

    public static function toInt(mixed $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        return (\is_float($value) || \is_bool($value) || (\is_string($value) && \is_numeric($value))) ? (int) $value : 0;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string> The texts and numbers among them, as texts
     */
    public static function toStrings(array $values): array
    {
        $strings = [];

        foreach ($values as $value) {
            if (\is_string($value) || \is_int($value) || \is_float($value)) {
                $strings[] = (string) $value;
            }
        }

        return $strings;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<object> The objects among them; a map (an array) becomes an object
     */
    public static function toObjects(array $values): array
    {
        $objects = [];

        foreach ($values as $value) {
            if (\is_object($value)) {
                $objects[] = $value;
            } elseif (\is_array($value)) {
                $objects[] = (object) $value;
            }
        }

        return $objects;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<int> The whole numbers among them (as text too)
     */
    public static function toInts(array $values): array
    {
        $ints = [];

        foreach ($values as $value) {
            if (\is_int($value) || (\is_string($value) && \is_numeric($value))) {
                $ints[] = (int) $value;
            }
        }

        return $ints;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, mixed> The entries with a name as their key
     */
    public static function toRecord(array $values): array
    {
        $record = [];

        foreach ($values as $key => $value) {
            if (\is_string($key)) {
                $record[$key] = $value;
            }
        }

        return $record;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return array<string, string> The entries with a name as their key and a text or number as their value
     */
    public static function toStringMap(array $values): array
    {
        $map = [];

        foreach ($values as $key => $value) {
            if (\is_string($value) || \is_int($value) || \is_float($value)) {
                $map[(string) $key] = (string) $value;
            }
        }

        return $map;
    }

    /**
     * An id of a host's group: a number on Joomla, a role's name on WordPress.
     *
     * @return int|string 0 for "none" (NULL, FALSE, '', 0 and what is no id)
     */
    public static function toGroupId(mixed $value): int|string
    {
        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && $value !== '') {
            return (\preg_match('/^[0-9]+$/', $value) === 1) ? (int) $value : $value;
        }

        return 0;
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<int|string> The ids of groups among them
     */
    public static function toGroupIds(array $values): array
    {
        return \array_values(\array_filter(\array_map(self::toGroupId(...), $values), static fn (int|string $id): bool => $id !== 0));
    }

    /**
     * @return object An object as it is; one made of a list's entries; an empty one for everything else
     */
    public static function toObject(mixed $value): object
    {
        return \is_object($value) ? $value : (object) (\is_array($value) ? $value : []);
    }

    /**
     * For what may be one or several: the addresses of a mail, its files.
     *
     * @return string|list<string>|null Null for NULL
     */
    public static function toTextOrTexts(mixed $value): string|array|null
    {
        if ($value === null) {
            return null;
        }

        return \is_array($value) ? self::toStrings($value) : self::toString($value);
    }
}
