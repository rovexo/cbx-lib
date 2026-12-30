<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

/**
 * Loads the classes of the namespaced code and keeps the names from before it working.
 *
 * Three kinds of names are served:
 *
 * 1. `Rovexo\CbxCore\...` - the component's own classes, PSR-4 under `src/`.
 * 2. `CbxCustom\...` - a store's classes, PSR-4 under `<customization folder>/src/`.
 * 3. Names from before the namespaces (`ConfigboxVatIdAnswer`) that `compat/map.php` lists as an
 *    alias of a moved class.
 *
 * An alias is declared the moment its class is loaded, never later. That is what makes
 * `instanceof`, type declarations and `catch` with the old name true for every object of the
 * class: declared only when somebody asks for the old name, an object made earlier under the new
 * name would not match it.
 *
 * A store's `system_overrides/` file that declares a class under an old name keeps winning: when
 * the new name is asked for and the old one is there already, the new name becomes an alias of
 * the store's class and the component's file is never loaded.
 */
class Autoloader
{
    public const CORE_PREFIX = 'Rovexo\\CbxCore\\';
    public const CUSTOM_PREFIX = 'CbxCustom\\';

    protected const CORE_PREFIX_LENGTH = 15;
    protected const PROPERTY_TYPES_PREFIX = 'Rovexo\\CbxCore\\Framework\\Properties\\Types\\';
    protected const PROPERTY_TYPES_PREFIX_LENGTH = 42;
    protected const CUSTOM_PREFIX_LENGTH = 10;

    protected static bool $registered = false;

    protected static string $coreDir = '';

    protected static string $mapFile = '';

    /** @var (callable(): string)|null Says where the store's customization folder is */
    protected static $customDirResolver = null;

    /** @var string|null The store's customization folder; null until asked */
    protected static ?string $customizationDir = null;

    /** @var string|null The store's `src/` folder; '' when the store has none; null until asked */
    protected static ?string $customDir = null;

    /** @var array{aliases: array<string, string>, legacyNames: array<string, list<string>>, facades: array<string, array<string, array<string, string>>>}|null */
    protected static ?array $map = null;

    /** @var (callable(string, string): void)|null Told each old name that is asked for before its class is loaded */
    protected static $oldNameListener = null;

    /**
     * @param string $coreDir The component's `src/` folder
     * @param string $mapFile `compat/map.php`
     * @param (callable(): string)|null $customDirResolver Returns the store's customization folder
     */
    public static function register(string $coreDir, string $mapFile, ?callable $customDirResolver = null): void
    {
        self::$coreDir = rtrim($coreDir, '/');
        self::$mapFile = $mapFile;
        self::$customDirResolver = $customDirResolver;
        self::$customDir = null;
        self::$customizationDir = null;
        self::$map = null;

        if (!self::$registered) {
            // In front of every other loader: this one declares the old names along with a class.
            // A loader that got to the file first (Composer's, on Magento) would leave them out.
            spl_autoload_register([self::class, 'load'], true, true);
            self::$registered = true;
        }
    }

    /**
     * Says where the store's customization folder is while CBX has not started, for a console that lists the commands.
     * The start says it again, and is believed. Once somebody said it, this changes nothing.
     */
    public static function knowCustomizationBeforeStart(string $customizationDir): void
    {
        if (self::$customDirResolver === null) {
            self::$customDirResolver = static fn (): string => $customizationDir;
            self::$customDir = null;
            self::$customizationDir = null;
        }
    }

    /**
     * Names who is told when a class is asked for by a name from before the namespaces and loaded for it: the
     * name as it was asked, and the class. That happens once per name and process at most - from then on the
     * name is an alias, and PHP asks nobody. `Framework\Compat\OldStyleUse` writes such a use of a store to the
     * log; the start-up says so once the platform is there.
     *
     * @param (callable(string, string): void)|null $listener Must not throw; null for nobody
     */
    public static function tellOldNames(?callable $listener): void
    {
        self::$oldNameListener = $listener;
    }

    public static function load(string $class): void
    {
        if (strncmp($class, self::CORE_PREFIX, self::CORE_PREFIX_LENGTH) === 0) {
            self::loadCoreClass($class);
            return;
        }

        if (strncmp($class, self::CUSTOM_PREFIX, self::CUSTOM_PREFIX_LENGTH) === 0) {
            $file = self::getCustomClassFile($class);
            if ($file !== null) {
                require_once $file;
            }
            return;
        }

        // A name from before the namespaces: loading its class declares it
        if (strpos($class, '\\') === false) {
            $target = self::getMap()['aliases'][strtolower($class)] ?? null;
            if ($target !== null) {
                class_exists($target);

                if (self::$oldNameListener !== null) {
                    (self::$oldNameListener)($class, $target);
                }
            }
        }
    }

    protected static function loadCoreClass(string $class): void
    {
        $legacyNames = self::getMap()['legacyNames'][$class] ?? [];

        // A store's class under the old name takes the new one as well
        foreach ($legacyNames as $legacyName) {
            if (class_exists($legacyName, false) || interface_exists($legacyName, false)) {
                class_alias($legacyName, $class);
                return;
            }
        }

        // A store may bring a property type of a shipped type's name (`<customization>/properties/<type>.php`,
        // class KenedoProperty<Type>): its file is asked first, as it always was, and takes both names
        if ($legacyNames !== [] && strncmp($class, self::PROPERTY_TYPES_PREFIX, self::PROPERTY_TYPES_PREFIX_LENGTH) === 0) {
            $storeFile = self::getStorePropertyTypeFile($legacyNames[0]);
            if ($storeFile !== null) {
                require_once $storeFile;
                if (class_exists($legacyNames[0], false)) {
                    class_alias($legacyNames[0], $class);
                    return;
                }
            }
        }

        $file = self::$coreDir . '/' . strtr(substr($class, self::CORE_PREFIX_LENGTH), '\\', '/') . '.php';

        if (!is_file($file)) {
            return;
        }

        require_once $file;

        foreach ($legacyNames as $legacyName) {
            class_alias($class, $legacyName);
        }
    }

    /**
     * @param string $legacyName The old name of a shipped property type, e.g. `KenedoPropertyDropdown`
     * @return string|null The store's file for a type of that name, null when the store has none
     */
    protected static function getStorePropertyTypeFile(string $legacyName): ?string
    {
        // Not known before the platform is: asked that early, there is no store folder yet
        if (self::$customDirResolver === null || strncasecmp($legacyName, 'KenedoProperty', 14) !== 0) {
            return null;
        }

        if (self::$customizationDir === null) {
            self::$customizationDir = rtrim((string) (self::$customDirResolver)(), '/');
        }

        $file = self::$customizationDir . '/properties/' . strtolower(substr($legacyName, 14)) . '.php';

        return (self::$customizationDir !== '' && is_file($file)) ? $file : null;
    }

    /**
     * @return string|null The file of a store's class, null when the store has no such file
     */
    public static function getCustomClassFile(string $class): ?string
    {
        $dir = self::getCustomDir();

        if ($dir === '') {
            return null;
        }

        $file = $dir . '/' . strtr(substr($class, self::CUSTOM_PREFIX_LENGTH), '\\', '/') . '.php';

        return is_file($file) ? $file : null;
    }

    /**
     * @return string The store's `src/` folder, '' when the store has none
     */
    public static function getCustomDir(): string
    {
        if (self::$customDir === null) {
            // Not known before the platform is: asked that early, the answer is "none" for now
            if (self::$customDirResolver === null) {
                return '';
            }
            $dir = rtrim((string) (self::$customDirResolver)(), '/') . '/src';
            self::$customDir = is_dir($dir) ? $dir : '';
        }

        return self::$customDir;
    }

    /**
     * The store's class that stands in for a component class: the same path under `CbxCustom\`.
     *
     * @param string $class A `Rovexo\CbxCore\` class
     * @return string|null The store's class name, null when the store has no file for it
     */
    public static function getCustomClassFor(string $class): ?string
    {
        if (strncmp($class, self::CORE_PREFIX, self::CORE_PREFIX_LENGTH) !== 0 || self::getCustomDir() === '') {
            return null;
        }

        $customClass = self::CUSTOM_PREFIX . substr($class, self::CORE_PREFIX_LENGTH);

        return (self::getCustomClassFile($customClass) !== null) ? $customClass : null;
    }

    /**
     * @return array{aliases: array<string, string>, legacyNames: array<string, list<string>>, facades: array<string, array<string, array<string, string>>>}
     */
    public static function getMap(): array
    {
        if (self::$map === null) {
            $map = is_file(self::$mapFile) ? require self::$mapFile : [];
            self::$map = [
                'aliases' => $map['aliases'] ?? [],
                'legacyNames' => $map['legacyNames'] ?? [],
                'facades' => $map['facades'] ?? [],
            ];
        }

        return self::$map;
    }
}
