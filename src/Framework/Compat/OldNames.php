<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

use Rovexo\CbxCore\Framework\Autoloader;

/**
 * The name a class had before the namespaces, as a text.
 *
 * `get_class()`, `static::class` and reflection answer with the class's real name, which for a moved class is
 * the namespaced one. This is the one place that turns a class into the text it had before:
 * `KenedoPropertyJoin`, `ConfigboxModelProducts`.
 *
 * The component no longer writes this text where a class name leaves the program or is kept: log lines,
 * packages, exports and generated files say the namespaced name, and NewNames reads what older versions wrote.
 * What still asks here:
 * - a store's code that needs the old text (the customization guides name of(), ofCore() and ofParent());
 * - Mvc\ClassNames, which cuts the short name of a controller, model or view out of the old name;
 * - the address of a picker's search, where a backslash is not safe (JoinProperty::getPickerSearchUrl());
 * - Catalog\Transfer\PackageClassNames::inOldNames(), for a hash that is compared with one an older version kept;
 * - the recorders of tests/php/mvc-nets, so that a recording from before the move compares.
 *
 * A class without an old name (a store's own, one that was never moved, one written new) is its own name.
 */
class OldNames
{
    /**
     * @param object|string $class An object or a class name
     * @return string The first old name of the class; the class's name when it has none
     */
    public static function of(object|string $class): string
    {
        $name = \is_object($class) ? \get_class($class) : \ltrim($class, '\\');

        if (\strpos($name, '\\') === false) {
            return $name;
        }

        return Autoloader::getMap()['legacyNames'][$name][0] ?? $name;
    }

    /**
     * The old name of the component's class a name means: as of(), and for a store's class that stands in for a
     * class of the component (`CbxCustom\...` at the same path) the old name of that class. For the places where
     * the name says WHICH model, controller or view it is - a product transfer package, an address, a short
     * name - and not which PHP class ran.
     *
     * @param object|string $class An object or a class name
     */
    public static function ofCore(object|string $class): string
    {
        $name = \is_object($class) ? \get_class($class) : \ltrim($class, '\\');

        if (\strncmp($name, Autoloader::CUSTOM_PREFIX, 10) === 0) {
            $oldName = Autoloader::getMap()['legacyNames'][Autoloader::CORE_PREFIX . \substr($name, 10)][0] ?? null;

            if ($oldName !== null) {
                return $oldName;
            }
        }

        return self::of($name);
    }

    /**
     * @return string What `get_debug_type()` says of the value, with the old name for an object of a moved class
     */
    public static function typeOf(mixed $value): string
    {
        return self::of(\get_debug_type($value));
    }

    /**
     * @param object|string $class An object or a class name
     * @return string The old name of the class's parent, '' when it has none
     */
    public static function ofParent(object|string $class): string
    {
        $parent = \get_parent_class($class);

        return ($parent === false) ? '' : self::of($parent);
    }
}
