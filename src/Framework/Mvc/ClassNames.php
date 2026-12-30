<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Rovexo\CbxCore\Framework\Compat\OldNames;

/**
 * The short name ("slug") and the component of a controller, a model or a view class: the ONE place that
 * says them.
 *
 * The slug (`adminproducts`, `products`, `cart`) is in addresses, menu items, permissions, template folders,
 * CSS classes, SQL aliases, event arguments and the names of customization files. Before the namespaces it
 * was cut out of the class name wherever it was needed (`ConfigboxModelProducts` at "Model"). A namespaced
 * name such as `...\Catalog\Models\ProductsModel` has the word twice, and a cut gives a wrong answer without
 * failing. So a class says its slug, and every place asks here:
 *
 * 1. a name from before the namespaces (a core class that has not moved, a store's own `ConfigboxModelSpecial`,
 *    a store's `ConfigboxModelSpecial extends ConfigboxModelProducts`): the cut it always was, character for
 *    character, odd inputs included. Nothing is loaded for the answer - the model factory asks for the file of
 *    a class before it loads it;
 * 2. a namespaced class that declares the constant `SLUG` ITSELF: that. (An inherited one does not count: a
 *    store's subclass is another screen with another slug);
 * 3. a namespaced class with an old name (`#[LegacyName]`): the cut of that old name;
 * 4. any other namespaced class: its short name without the kind (`ProductsModel` is `products`).
 *
 * The component (`com_configbox`) goes the same way, with the constant `COMPONENT`.
 */
class ClassNames
{
    public const MODEL = 'Model';
    public const CONTROLLER = 'Controller';
    public const VIEW = 'View';

    /** What a class says when it is not the component's own (`com_configbox`) */
    public const DEFAULT_COMPONENT = 'com_configbox';

    /** @var array<string, string> "kind class" => slug of namespaced classes (the answer cannot change) */
    protected static array $slugs = [];

    /**
     * @param string $class A class name: namespaced, or from before the namespaces
     * @param string $kind One of the constants MODEL, CONTROLLER, VIEW
     * @return string The slug, in lower case
     */
    public static function slugOf(string $class, string $kind): string
    {
        if (\strpos($class, '\\') === false) {
            return self::cut($class, $kind);
        }

        $class = \ltrim($class, '\\');
        $key = $kind . ' ' . $class;

        if (isset(self::$slugs[$key])) {
            return self::$slugs[$key];
        }

        $declared = self::ownConstant($class, 'SLUG');

        if ($declared !== null) {
            return self::$slugs[$key] = $declared;
        }

        $oldName = OldNames::ofCore($class);

        return self::$slugs[$key] = (\strpos($oldName, '\\') === false) ? self::cut($oldName, $kind) : self::cutShortName($class, $kind);
    }

    /**
     * @param string $class A class name: namespaced, or from before the namespaces
     * @param string $kind One of the constants MODEL, CONTROLLER, VIEW
     * @return string The component, e.g. `com_configbox`
     */
    public static function componentOf(string $class, string $kind): string
    {
        if (\strpos($class, '\\') === false) {
            // As it always was: what stands before the kind, also when the kind is not in the name ('com_')
            return 'com_' . \strtolower(\substr($class, 0, (int) \strpos($class, $kind)));
        }

        $class = \ltrim($class, '\\');
        $declared = self::ownConstant($class, 'COMPONENT');

        if ($declared !== null) {
            return $declared;
        }

        $oldName = OldNames::ofCore($class);

        return (\strpos($oldName, '\\') === false) ? self::componentOf($oldName, $kind) : self::DEFAULT_COMPONENT;
    }

    /**
     * @return string|null The text of a constant the class declares itself; null when it has none, inherits it,
     *                     or cannot be loaded
     */
    protected static function ownConstant(string $class, string $constant): ?string
    {
        if (!\class_exists($class) || !\defined($class . '::' . $constant)) {
            return null;
        }

        $reflection = new \ReflectionClassConstant($class, $constant);

        if ($reflection->getDeclaringClass()->getName() !== (new \ReflectionClass($class))->getName()) {
            return null;
        }

        $value = $reflection->getValue();

        return \is_string($value) ? $value : null;
    }

    /**
     * The readable name with its capitals (`Pages` for ConfigboxModelPages, `SalesOrder` for
     * ConfigboxModelSalesOrder): for the places that show or key by it. slugOf() is the same in lower case,
     * unless the class declares another slug.
     *
     * @param string $class A class name: namespaced, or from before the namespaces
     * @param string $kind One of the constants MODEL, CONTROLLER, VIEW
     */
    public static function nameOf(string $class, string $kind): string
    {
        if (\strpos($class, '\\') === false) {
            return \substr($class, (int) \strpos($class, $kind) + \strlen($kind));
        }

        $class = \ltrim($class, '\\');
        $oldName = OldNames::ofCore($class);

        if (\strpos($oldName, '\\') === false) {
            return self::nameOf($oldName, $kind);
        }

        $position = \strrpos($class, '\\');
        $short = ($position === false) ? $class : \substr($class, $position + 1);

        if (\strlen($short) > \strlen($kind) && \substr_compare($short, $kind, -\strlen($kind)) === 0) {
            return \substr($short, 0, -\strlen($kind));
        }

        return $short;
    }

    /**
     * The cut from before the namespaces: what follows the kind in the name, in lower case. A name without the
     * kind loses its first characters, as it always did (`strpos()` gives false, which counts as 0).
     */
    public static function cut(string $class, string $kind): string
    {
        return \strtolower(\substr($class, (int) \strpos($class, $kind) + \strlen($kind)));
    }

    /**
     * `...\Catalog\Models\ProductsModel` is `products`: the short name without the kind at its end.
     */
    protected static function cutShortName(string $class, string $kind): string
    {
        return \strtolower(self::nameOf($class, $kind));
    }

    /**
     * For a process that answers many requests and for tests: what was remembered is dropped.
     */
    public static function forget(): void
    {
        self::$slugs = [];
    }
}
