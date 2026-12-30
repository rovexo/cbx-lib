<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

use Rovexo\CbxCore\Framework\Autoloader;

/**
 * The name a class has today, for a name that is written down and for a name that was written down at any time.
 *
 * What the component writes where a class name leaves the program or is kept - a transfer package, an export,
 * the entity lists, the generated types, a page's data, a stored map - is the class's name under the namespace
 * (`Rovexo\CbxCore\Catalog\Models\ProductsModel`). Older versions wrote the name from before the namespaces
 * (`ConfigboxModelProducts`), and such text is still around: in packages, in rows of the database, in a page
 * that was open during the update, in a store's own code. This is the one place that turns either form into
 * today's name, so a writer says `NewNames::ofCore($model)` and a reader says `NewNames::of($whatWasWritten)`
 * and both hold the same text.
 *
 * - A name from before the namespaces that is an alias (`compat/map.php`) is the class behind it, in any case
 *   of the letters. That holds for an object whose class IS declared under the old name too (a store's copy
 *   in `system_overrides/`): it is that class of the component.
 * - Any other name is itself: a store's own old-style class (`ConfigboxModelSpecial`), a namespaced class.
 *
 * Nothing is loaded for an answer. The other direction is OldNames.
 */
class NewNames
{
    /**
     * @param object|string $class An object, or a class name in either form
     * @return string The namespaced name of a class that has an old name; the name itself for any other
     */
    public static function of(object|string $class): string
    {
        $name = \is_object($class) ? \get_class($class) : \ltrim($class, '\\');

        if (\strpos($name, '\\') !== false) {
            return $name;
        }

        return Autoloader::getMap()['aliases'][\strtolower($name)] ?? $name;
    }

    /**
     * The name of the component's class a name means: as of(), and for a store's class that stands in for a
     * class of the component (`CbxCustom\...` at the same path) the name of that class. For the places where
     * the name says WHICH model, controller or view it is - a transfer package, the entity lists, a page's
     * data - and not which PHP class ran: the text is the same on a store with a stand-in and on one without.
     *
     * A stand-in is known by the list of classes that have an old name (every controller, model and view of
     * the component, the framework's classes). A store's class at the path of any other class is itself.
     *
     * @param object|string $class An object, or a class name in either form
     */
    public static function ofCore(object|string $class): string
    {
        $name = self::of($class);

        if (\strncmp($name, Autoloader::CUSTOM_PREFIX, 10) === 0) {
            $coreName = Autoloader::CORE_PREFIX . \substr($name, 10);

            if (isset(Autoloader::getMap()['legacyNames'][$coreName])) {
                return $coreName;
            }
        }

        return $name;
    }

    /**
     * Whether two written names mean one class of the component: either may be the old name, the namespaced
     * name or a store's stand-in, in any case of the letters (PHP's class names have none).
     */
    public static function same(object|string $one, object|string $other): bool
    {
        return \strcasecmp(self::ofCore($one), self::ofCore($other)) === 0;
    }

    /**
     * A list that is keyed by class names, keyed by today's names: for a map that was stored or handed in by
     * code of any version (`[class => [old id => new id]]`, `[class => ids]`). The order stays. Where both forms
     * of one class are keys, their values are joined when both are lists (one after the other) or both maps
     * (the entries under today's name win); a value of another kind under today's name stays.
     *
     * @param array<array-key, mixed> $byClass
     * @return array<array-key, mixed>
     */
    public static function inKeys(array $byClass): array
    {
        $out = [];

        foreach ($byClass as $class => $value) {
            $name = \is_string($class) ? self::ofCore($class) : $class;

            if (!\array_key_exists($name, $out)) {
                $out[$name] = $value;
                continue;
            }

            $kept = ($name === $class) ? $value : $out[$name];
            $other = ($name === $class) ? $out[$name] : $value;

            if (\is_array($kept) && \is_array($other)) {
                $out[$name] = (\array_is_list($kept) && \array_is_list($other)) ? \array_merge($other, $kept) : $kept + $other;
            } else {
                $out[$name] = $kept;
            }
        }

        return $out;
    }
}
