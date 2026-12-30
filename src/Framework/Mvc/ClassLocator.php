<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc;

use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * Says which class is the controller, the model or the view for a name: the ONE place that decides it.
 *
 * The model, view and controller factories (`KenedoModel::getModel()`, `KenedoView::getView()`,
 * `KenedoController::getController()`, `controllerExists()`), the old class loader and the tools that list
 * models or controllers ask here. A name may be
 *
 * - the name from before the namespaces (`ConfigboxModelSalutations`, in any case),
 * - the class under the namespace (`Rovexo\CbxCore\Customer\Models\SalutationsModel`),
 * - a store's class that stands in for it (`CbxCustom\Customer\Models\SalutationsModel`),
 * - the short name (`salutations`, `adminsalutations`).
 *
 * All four mean one class, and the factories keep one object for them.
 *
 * THE ORDER, for a class of the component that moved under the namespace (compat/mvc-map.php lists them):
 *
 * 1. A class that is declared under the old name already is the class: a store's copy in `system_overrides/`
 *    is loaded at boot, and the component's file is never loaded beside it (Autoloader makes the namespaced
 *    name an alias of the copy).
 * 2. Else the class of the list, from `src/`.
 * 3. When the object is made: the store's class at the same path under `CbxCustom\` (in
 *    `<customization>/src/`), if there is one and it extends the class of 1 or 2. Both a copy and a
 *    `CbxCustom` class: they stack - the copy is the class, the `CbxCustom` class extends it and is made.
 *
 * For a name that is NOT in the list:
 *
 * 4. the file rule from before the namespaces - `controllers/<short name>.php`, `models/<short name>.php`,
 *    `views/<short name>/view.html.php` - in the component first (a class that has not moved yet), then in the
 *    store's customization folder (a store's own class, old style). The component's folder is NOT asked for a
 *    short name of the list: the old file of a moved class is gone, and one that an update left behind (an
 *    update copies files and deletes none; helpers/retired_files.txt names them for the clean-up) holds the
 *    class as it was before. It is never loaded - the list decides for every name it knows (isMoved());
 * 5. a namespaced class is itself (a store's own `CbxCustom\Shop\Models\ThingsModel`, a class of the
 *    component written new); asked by an old-style name or by its short name, a store's own namespaced class
 *    is found among `<customization>/src/<Area>/{Controllers,Models,Views}/[Admin/]`.
 *
 * A store's old-style file with the short name of a component class (`<customization>/models/products.php`)
 * was never loaded by the model and view factories and still is not; getStoreFile() names it for the one place
 * that did load it first (`controllerExists()`), which goes on doing so.
 *
 * Templates do not move with a view class: `views/<short name>/tmpl/` stays the home of a view's parts, in
 * the component and in the store's folder. LocatedClass::$home is the path the view is told.
 *
 * A store replaces this class like any service: `CbxCustom\Framework\Mvc\ClassLocator`.
 */
class ClassLocator
{
    public const CONTROLLER = 'controller';
    public const MODEL = 'model';
    public const VIEW = 'view';

    /** The word of each kind in a class name, and the folder of its classes under an area of `src/` */
    public const KINDS = [
        self::CONTROLLER => ['word' => ClassNames::CONTROLLER, 'folder' => 'Controllers'],
        self::MODEL => ['word' => ClassNames::MODEL, 'folder' => 'Models'],
        self::VIEW => ['word' => ClassNames::VIEW, 'folder' => 'Views'],
    ];

    /**
     * @var array{slugs: array<string, array<string, string>>, classes: array<string, array{0: string, 1: string, 2: string, 3: string}>, oldNames: array<string, string>}|null
     */
    protected ?array $map = null;

    /** @var array<string, LocatedClass|false> "kind name" => what was found */
    protected array $found = [];

    /** @var array<string, array<string, string>> kind => short name => a store's own namespaced class */
    protected array $storeClasses = [];

    public function __construct(protected Paths $paths)
    {
    }

    /**
     * The class a name means, when the name is in the list of moved classes or is a namespaced class.
     *
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @param string $name An old name, a namespaced class or a short name
     * @return LocatedClass|null Null for a name that only the file rule from before the namespaces can answer
     *                           (findFile()), and for a name that means nothing
     */
    public function find(string $kind, string $name): ?LocatedClass
    {
        $name = \ltrim($name, '\\');
        $key = $kind . ' ' . $name;

        if (!isset($this->found[$key])) {
            $this->found[$key] = $this->look($kind, $name) ?? false;
        }

        return ($this->found[$key] === false) ? null : $this->found[$key];
    }

    protected function look(string $kind, string $name): ?LocatedClass
    {
        if ($name === '' || !isset(self::KINDS[$kind])) {
            return null;
        }

        $map = $this->getMap();
        $isNamespaced = \strpos($name, '\\') !== false;

        if ($isNamespaced) {
            $class = $map['classes'][$name] ?? null;
            $coreClass = $name;
            if ($class === null && \strncmp($name, Autoloader::CUSTOM_PREFIX, \strlen(Autoloader::CUSTOM_PREFIX)) === 0) {
                // A store's class at the path of a moved class is that class
                $coreClass = Autoloader::CORE_PREFIX . \substr($name, \strlen(Autoloader::CUSTOM_PREFIX));
                $class = $map['classes'][$coreClass] ?? null;
            }
        } else {
            $lower = \strtolower($name);
            $coreClass = $map['oldNames'][$lower] ?? $map['slugs'][$kind][$lower] ?? '';
            $class = $map['classes'][$coreClass] ?? null;
        }

        if ($class !== null) {
            if ($class[0] !== $kind) {
                return null;
            }

            return new LocatedClass($kind, $class[1], ClassNames::DEFAULT_COMPONENT, $class[3], $coreClass, $this->getCoreHome($kind, $class[1]), true);
        }

        if ($isNamespaced) {
            return \class_exists($name) ? $this->getOwnNamespaced($kind, $name) : null;
        }

        // An old-style name, or a short name, that no old-style file answers: a store's own namespaced class
        $word = self::KINDS[$kind]['word'];
        $hasWord = \strpos($name, $word) !== false;
        $oldStyleName = $hasWord ? $name : 'Configbox' . $word . \ucfirst(\strtolower($name));

        if ($this->findFile($kind, $oldStyleName) !== '') {
            return null;
        }

        if ($hasWord && ClassNames::componentOf($name, $word) !== ClassNames::DEFAULT_COMPONENT) {
            return null;
        }

        $storeClass = $this->getStoreClasses($kind)[ClassNames::slugOf($oldStyleName, $word)] ?? null;

        return ($storeClass === null) ? null : $this->getOwnNamespaced($kind, $storeClass);
    }

    /**
     * A namespaced class that has no name from before the namespaces: itself.
     */
    protected function getOwnNamespaced(string $kind, string $class): LocatedClass
    {
        $word = self::KINDS[$kind]['word'];
        $slug = ClassNames::slugOf($class, $word);
        $isStoreClass = \strncmp($class, Autoloader::CUSTOM_PREFIX, \strlen(Autoloader::CUSTOM_PREFIX)) === 0;
        $home = '';

        if ($kind === self::VIEW) {
            $home = $isStoreClass
                ? $this->paths->getDirCustomization() . '/views/' . $slug . '/view.html.php'
                : $this->getCoreHome($kind, $slug);
        }

        return new LocatedClass($kind, $slug, ClassNames::componentOf($class, $word), $class, $class, $home, false);
    }

    /**
     * Loads what was found and says which class the factory makes: the component's (or a store's copy under its
     * old name), or the store's class at the same path under `CbxCustom\` that extends it.
     *
     * @return string The class to make; '' when the class of the list is not there (a broken install)
     */
    public function getClassToMake(LocatedClass $located): string
    {
        if (!$located->moved) {
            return \class_exists($located->class) ? $located->class : '';
        }

        // Either name loads the file and declares the other (Autoloader); a store's copy under the old name is there already
        if (!\class_exists($located->name, false) && !\class_exists($located->class)) {
            return '';
        }

        $base = \class_exists($located->name, false) ? $located->name : $located->class;
        $storeClass = Autoloader::getCustomClassFor($located->class);

        if ($storeClass !== null && \class_exists($storeClass) && \is_subclass_of($storeClass, $base)) {
            return $storeClass;
        }

        return $base;
    }

    /**
     * The file of an old-style class by the rule from before the namespaces: the component's folder first, the
     * store's customization folder second. Says nothing about a class of the list (find() does), and never names
     * the component's old file of one: such a file is a leftover of an earlier version (isMoved()).
     *
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @param string $oldStyleName `ConfigboxModelThings`: component, kind and short name in one word
     * @return string The file's path, '' when neither folder has one
     */
    public function findFile(string $kind, string $oldStyleName): string
    {
        if (!isset(self::KINDS[$kind]) || \strpos($oldStyleName, '\\') !== false) {
            return '';
        }

        $word = self::KINDS[$kind]['word'];
        $slug = ClassNames::slugOf($oldStyleName, $word);
        $component = ClassNames::componentOf($oldStyleName, $word);

        // MERGELEGACY: com_cbcheckout is served by com_configbox
        if ($component === 'com_cbcheckout') {
            $component = ClassNames::DEFAULT_COMPONENT;
        }

        $relative = $this->getRelativeFile($kind, $slug);
        $folders = [$this->paths->getComponentDir($component), $this->paths->getDirCustomization()];

        if ($component === ClassNames::DEFAULT_COMPONENT && $this->isMoved($kind, $slug)) {
            unset($folders[0]);
        }

        foreach ($folders as $folder) {
            if (\is_file($folder . $relative)) {
                return $folder . $relative;
            }
        }

        return '';
    }

    /**
     * Whether the component's class of that kind and short name is in the list of moved classes. For such a class
     * the component has no file at the old path (`controllers/<short name>.php`, `models/<short name>.php`,
     * `views/<short name>/view.html.php`), and a file found there all the same was left behind by an update: it
     * declares the class as it was before the move, under the name that is an alias now. Loading it would either
     * stop the request ("Cannot declare class ..., because the name is already in use") or, loaded first, run the
     * old code. Everything that finds a class file by the rule from before the namespaces asks here first.
     *
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @param string $slug A short name, in any case
     */
    public function isMoved(string $kind, string $slug): bool
    {
        return isset($this->getMap()['slugs'][$kind][\strtolower($slug)]);
    }

    /**
     * Whether a path names the component's old file of a moved class (`<component>/models/products.php`). The
     * factories take a path as their second argument; given that one, they find the class by its name instead.
     *
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @param string $path A path as a caller wrote it: `..` and doubled slashes are resolved, links are not
     */
    public function isOldCorePath(string $kind, string $path): bool
    {
        if (!isset(self::KINDS[$kind]) || $path === '') {
            return false;
        }

        $slug = ($kind === self::VIEW) ? \basename(\dirname($path)) : \basename($path, '.php');

        if (!$this->isMoved($kind, $slug)) {
            return false;
        }

        $old = $this->getCoreHome($kind, \strtolower($slug));

        return self::normalisePath($path) === self::normalisePath($old)
            || (\is_file($path) && \realpath($path) === \realpath($old));
    }

    protected static function normalisePath(string $path): string
    {
        $parts = [];

        foreach (\explode('/', \strtr($path, '\\', '/')) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                \array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return '/' . \implode('/', $parts);
    }

    /**
     * The store's old-style file with the short name of a class of the list (`<customization>/controllers/imprint.php`).
     * The model and the view factory never loaded such a file; `controllerExists()` loads it before the component's
     * class, as it always did.
     *
     * @return string The file's path, '' when the store has none
     */
    public function getStoreFile(LocatedClass $located): string
    {
        $file = $this->paths->getDirCustomization() . $this->getRelativeFile($located->kind, $located->slug);

        return \is_file($file) ? $file : '';
    }

    /**
     * The short names of the component's controllers, models or view classes, moved or not, in the order of a
     * folder listing. For the tools that listed a folder (`glob('models/*.php')`): a moved class is in the answer
     * whether a file is still at its old path or not.
     *
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @return list<string>
     */
    public function getCoreShortNames(string $kind): array
    {
        if (!isset(self::KINDS[$kind])) {
            return [];
        }

        $names = [];
        $folder = $this->paths->getComponentDir(ClassNames::DEFAULT_COMPONENT);
        $pattern = ($kind === self::VIEW) ? '/views/*/view.html.php' : '/' . $kind . 's/*.php';

        foreach (\glob($folder . $pattern) ?: [] as $file) {
            $names[($kind === self::VIEW) ? \basename(\dirname($file)) : \basename($file, '.php')] = true;
        }

        foreach (\array_keys($this->getMap()['slugs'][$kind] ?? []) as $slug) {
            $names[$slug] = true;
        }

        $names = \array_map('strval', \array_keys($names));
        \sort($names, SORT_STRING);

        return $names;
    }

    /**
     * @param string $kind One of the constants CONTROLLER, MODEL, VIEW
     * @param string $slug A short name, in lower case
     * @return bool Whether the component has a class of that kind and short name, moved or not
     */
    public function hasCoreClass(string $kind, string $slug): bool
    {
        if (!isset(self::KINDS[$kind])) {
            return false;
        }

        return isset($this->getMap()['slugs'][$kind][$slug])
            || \is_file($this->paths->getComponentDir(ClassNames::DEFAULT_COMPONENT) . $this->getRelativeFile($kind, $slug));
    }

    /**
     * Whether a text that came from outside (a request's parameter) may be handed to the model factory: it has
     * the form of a model's class name. A page carries the name of a model in either form - the class under the
     * namespace, or the name from before the namespaces from a page that was open during an update.
     *
     * - A name without a backslash: it begins with `ConfigboxModel`, the rule from before the namespaces (a
     *   model of the component by its old name, a store's own old-style model). Whether there is such a model
     *   is the factory's answer.
     * - A namespaced name: a model of the list of moved classes, a store's class at the path of one, or a
     *   store's own class under `CbxCustom\` that is a model. Any other class is refused before it is loaded:
     *   the factory makes an object of what it is given.
     *
     * @param string $name As it came; other characters than letters, digits, `_` and `\` are refused
     */
    public function isModelName(string $name): bool
    {
        $name = \ltrim($name, '\\');

        if ($name === '' || \preg_match('/^[A-Za-z0-9_\\\\]+$/', $name) !== 1) {
            return false;
        }

        if (\strpos($name, '\\') === false) {
            return \stripos($name, 'Configbox' . ClassNames::MODEL) === 0;
        }

        $classes = $this->getMap()['classes'];

        if (isset($classes[$name])) {
            return $classes[$name][0] === self::MODEL;
        }

        if (\strncmp($name, Autoloader::CUSTOM_PREFIX, \strlen(Autoloader::CUSTOM_PREFIX)) !== 0) {
            return false;
        }

        $coreClass = Autoloader::CORE_PREFIX . \substr($name, \strlen(Autoloader::CUSTOM_PREFIX));

        if (isset($classes[$coreClass])) {
            return $classes[$coreClass][0] === self::MODEL;
        }

        return \class_exists($name) && \is_subclass_of($name, Model::class);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}> The moved classes: class => [kind,
     *         short name, 'admin' or 'site', old name]
     */
    public function getMovedClasses(): array
    {
        return $this->getMap()['classes'];
    }

    /**
     * A store's own namespaced classes of a kind: `<customization>/src/<Area>/<Controllers|Models|Views>/[Admin/]`,
     * without those that stand in for a class of the component.
     *
     * @return array<string, string> short name => class
     */
    protected function getStoreClasses(string $kind): array
    {
        if (isset($this->storeClasses[$kind])) {
            return $this->storeClasses[$kind];
        }

        $this->storeClasses[$kind] = [];
        $dir = Autoloader::getCustomDir();

        if ($dir === '') {
            return [];
        }

        $word = self::KINDS[$kind]['word'];
        $folder = self::KINDS[$kind]['folder'];
        $files = \array_merge(
            \glob($dir . '/*/' . $folder . '/*' . $word . '.php') ?: [],
            \glob($dir . '/*/' . $folder . '/Admin/*' . $word . '.php') ?: []
        );
        \sort($files);

        foreach ($files as $file) {
            $relative = \strtr(\substr($file, \strlen($dir) + 1, -4), '/', '\\');

            if (isset($this->getMap()['classes'][Autoloader::CORE_PREFIX . $relative])) {
                continue;
            }

            $class = Autoloader::CUSTOM_PREFIX . $relative;

            if (\class_exists($class)) {
                $this->storeClasses[$kind][ClassNames::slugOf($class, $word)] ??= $class;
            }
        }

        return $this->storeClasses[$kind];
    }

    protected function getRelativeFile(string $kind, string $slug): string
    {
        return ($kind === self::VIEW) ? '/views/' . $slug . '/view.html.php' : '/' . $kind . 's/' . $slug . '.php';
    }

    /**
     * @return string For a view of the component: `views/<short name>/view.html.php` in the component, the path a
     *                view is told. Its folder holds the templates; the file is the old path of the class.
     */
    protected function getCoreHome(string $kind, string $slug): string
    {
        return $this->paths->getComponentDir(ClassNames::DEFAULT_COMPONENT) . $this->getRelativeFile($kind, $slug);
    }

    /**
     * @return array{slugs: array<string, array<string, string>>, classes: array<string, array{0: string, 1: string, 2: string, 3: string}>, oldNames: array<string, string>}
     */
    protected function getMap(): array
    {
        if ($this->map === null) {
            $file = $this->paths->getComponentDir(ClassNames::DEFAULT_COMPONENT) . '/compat/mvc-map.php';
            /** @var array{slugs?: array<string, array<string, string>>, classes?: array<string, array{0: string, 1: string, 2: string, 3: string}>, oldNames?: array<string, string>} $map */
            $map = \is_file($file) ? require $file : [];
            $this->map = [
                'slugs' => $map['slugs'] ?? [],
                'classes' => $map['classes'] ?? [],
                'oldNames' => $map['oldNames'] ?? [],
            ];
        }

        return $this->map;
    }
}
