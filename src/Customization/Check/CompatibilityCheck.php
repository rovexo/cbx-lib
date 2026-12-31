<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * Says whether a store's customization folder still fits a version of the component - by reading
 * both as source, without loading or running either.
 *
 * Errors are what PHP or the component would stop on: a class, a static method or a static property
 * that is gone, a method whose declaration no longer fits the one it overrides (a parameter fewer, a
 * return type missing). Warnings need a look. Notes name what still works under an old name and what the new
 * one is.
 *
 * @phpstan-import-type ClassInfo from SourceParser
 * @phpstan-import-type MethodInfo from SourceParser
 * @phpstan-type Finding array{severity: string, code: string, message: string, file: string, line: int}
 * @phpstan-type CompatMap array{aliases: array<string, string>, legacyNames: array<string, list<string>>, facades: array<string, array<string, array<string, string>>>, moved?: array<string, array{0: string, 1: string, 2: string, 3: string}>, coreShortNames?: array<string, list<string>>, removedPaths?: array<string, array{0: string, 1: string}>, stateChangingVerbs?: list<string>, tableNames?: array<string, string>, modelFiles?: array<string, string>}
 */
class CompatibilityCheck
{
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public const NOTE = 'note';

    /** Class names that are the component's by their prefix */
    protected const COMPONENT_NAME = '/^(Configbox|Kenedo|K[A-Z][a-z]|Cb[A-Z]|Commerce2|Observer[A-Z]|InterfaceKenedo)/';

    /** The encoded engine: there, but not readable */
    protected const ENGINE_CLASSES = ['ConfigboxRulesHelper', 'ConfigboxCalculation', 'ConfigboxAddonHelper', 'ConfigboxConfiguratorHelper'];

    protected const COMPONENT_DIRS = [
        'src', 'helpers', 'models', 'controllers', 'views', 'classes', 'observers', 'payments', 'payment_providers',
        'psp_connectors', 'einvoice', 'vatid', 'parts', 'external/kenedo',
    ];

    /** Old names that are aliases of classes under these namespaces get no "old name" note: they are not going away */
    protected const LASTING_ALIAS_PREFIXES = ['Rovexo\\CbxCore\\Framework\\'];

    protected const COMPONENT_EXCLUDES = ['/helpers/encoded/', '/helpers/updates/', '/tmpl/', '/external/kenedo/external/', '/vendor/'];

    /**
     * What every rule is for, by its id (the `code` of a finding), with the severities it comes in. The order is the
     * order of the guide's table (docs/customization/cbx_upgrade_to_services.md).
     *
     * @var array<string, array{severity: string, means: string}>
     */
    public const RULES = [
        'class.gone' => ['severity' => 'error', 'means' => 'A class is used that neither the component nor the folder has'],
        'class.unqualified' => ['severity' => 'error', 'means' => 'A file with a namespace names a class of the component or of PHP without a use line or a backslash'],
        'method.gone' => ['severity' => 'error', 'means' => 'A static method is called that the class does not have, or parent::x() that no parent has'],
        'method.gone-inherited' => ['severity' => 'error', 'means' => 'self::x() or static::x() in a class that extends a class of the component, and neither has x()'],
        'property.gone' => ['severity' => 'error', 'means' => 'Class::$property that is not there'],
        'reflection.gone' => ['severity' => 'error', 'means' => 'Reflection asks a class of the component for a property or a method it does not have'],
        'constructor.arguments' => ['severity' => 'error', 'means' => 'parent::__construct() gets fewer arguments than the service\'s constructor needs'],
        'method.declaration' => ['severity' => 'error or warning', 'means' => 'A method overrides one with another declaration'],
        'property.type' => ['severity' => 'error', 'means' => 'A property is declared with another type than the parent\'s'],
        'property.static' => ['severity' => 'error', 'means' => 'A property is static and the parent\'s is not, or the other way round'],
        'class.final' => ['severity' => 'error', 'means' => 'The folder extends a class that is final'],
        'package.gone' => ['severity' => 'error', 'means' => 'A PHP package is used that the component no longer brings, and the folder has no copy'],
        'package.own' => ['severity' => 'note', 'means' => 'The same, and the folder brings its own copy'],
        'script.gone' => ['severity' => 'error', 'means' => 'A script names a library that was removed'],
        'script.replaces-module' => ['severity' => 'error', 'means' => 'cbGetCustomRequirePaths() names a module of the component'],
        'script.needs-ui' => ['severity' => 'warning', 'means' => 'A script calls a jQuery UI widget without naming cbj.ui'],
        'script.loader-internals' => ['severity' => 'warning', 'means' => 'A script reads RequireJS internals or the old loader tags'],
        'script.global' => ['severity' => 'note', 'means' => 'A script reads window.jQuery, window.bootstrap, window.define or another global the component does not set'],
        'script.amd' => ['severity' => 'note', 'means' => 'How many scripts are in the AMD format: they keep working'],
        'catch.task-end' => ['severity' => 'warning', 'means' => 'catch (Throwable) or catch (Error) around a redirect or an end of the request'],
        'request.superglobal' => ['severity' => 'warning', 'means' => 'A controller reads $_GET, $_POST or $_REQUEST'],
        'task.guard' => ['severity' => 'note', 'means' => 'Tasks of an own controller that answer only a POST with the form token, because of the first word of their name'],
        'task.unguarded' => ['severity' => 'note', 'means' => 'Tasks of an own back-office controller whose name does not say whether they change something: they count as reading'],
        'screen.permission' => ['severity' => 'warning', 'means' => 'A back-office screen of the store does not say which permission it needs, so only full administrators can open it'],
        'api.area' => ['severity' => 'warning', 'means' => 'A model of the store is in the API and does not say which area its records belong to, so no key opens them'],
        'template.incomplete' => ['severity' => 'warning', 'means' => 'A copy of one of the component\'s templates lacks a part people need'],
        'sql.prefix' => ['severity' => 'note', 'means' => 'A statement names a table with its prefix written out instead of #__'],
        'table.compare' => ['severity' => 'warning', 'means' => 'Something is compared with the old name of a table of the component (getTableName() == \'#__configbox_products\'): the component answers the new name, so it is never equal'],
        'form.group' => ['severity' => 'warning', 'means' => 'A field group the folder adds to a form begins inside a group of the component that is closed: its fields are hidden in there'],
        'copy' => ['severity' => 'warning or note', 'means' => 'A file of the folder declares a class of the component'],
        'copy.service' => ['severity' => 'warning or note', 'means' => 'The copied class forwards to a service now'],
        'name.old' => ['severity' => 'note', 'means' => 'An old name that still works; the note names the new one'],
        'override.both' => ['severity' => 'warning', 'means' => 'A copy of a moved controller, model or view class and a CbxCustom class at its path: both are in effect'],
        'override.shadow' => ['severity' => 'warning', 'means' => 'A file at the old-style place of a controller, model or view of the component (controllers/cart.php)'],
        'custom.not-subclass' => ['severity' => 'warning', 'means' => 'A CbxCustom class at the path of a moved controller, model or view that does not extend it: never made'],
        'extends.moved' => ['severity' => 'note', 'means' => 'Classes that extend a moved controller, model or view by its old name: they go on working'],
        'path.core' => ['severity' => 'error or warning', 'means' => 'A line names the old file of a class that moved under src/ (controllers/, models/, views/*/view.html.php, external/kenedo/{classes,helpers,properties}): the file is gone, require of it stops the request'],
        'path.list' => ['severity' => 'warning', 'means' => 'A list of the component\'s classes made from its old folders (glob(), scandir()): it is empty or not complete, and PHP says nothing'],
        'name.text' => ['severity' => 'note', 'means' => 'get_class() or reflection next to the old name of a moved class, or to "Model", "View", "Controller"'],
    ];

    /** The guide a finding names its recipe in */
    protected const GUIDE = 'docs/customization/cbx_upgrade_to_services.md';

    /**
     * Every PHP file of the folder is read, templates (tmpl/, templates/) and the folder's own libraries (libs/, lib/)
     * included: a template is PHP between its HTML, and a method that is gone stops the page it draws. A store's update
     * scripts (updates/) are read too: a new site of the store runs every one of them. Left out is what others wrote
     * (vendor/, node_modules/) and assets/, which holds scripts.
     */
    protected const CUSTOMIZATION_EXCLUDES = ['/vendor/', '/node_modules/', '/assets/'];

    /**
     * Model names the model factory still answers to (KenedoModel::getModel()), by lower-case name.
     * Besides these, ConfigboxModelAdmin<Name> is served as ConfigboxModel<Name>.
     */
    protected const RETIRED_MODEL_NAMES = [
        'cbcheckoutmodelorder' => 'ConfigboxModelOrderRecord',
        'configboxmodelgrandorder' => 'ConfigboxModelCart',
        'configboxmodelorder' => 'ConfigboxModelCartPosition',
        'configboxmodeladminoptions' => 'ConfigboxModelAnswers',
        'configboxmodeladminoptionassignments' => 'ConfigboxModelAnswers',
        'configboxmodeladminxrefelementoptions' => 'ConfigboxModelAnswers',
        'configboxmodeladminelements' => 'ConfigboxModelQuestions',
    ];

    /**
     * Packages the component used to bring along (external/libraries) and no longer does, by the start of
     * their class names. A store whose code uses one has to bring it itself.
     */
    protected const REMOVED_PACKAGES = [
        'PhpOffice\\PhpSpreadsheet\\' => 'phpoffice/phpspreadsheet',
        'ZipStream\\' => 'maennchen/zipstream-php',
        'Complex\\' => 'markbaker/complex',
        'Matrix\\' => 'markbaker/matrix',
        'Psr\\SimpleCache\\' => 'psr/simple-cache',
        'Composer\\Pcre\\' => 'composer/pcre',
    ];

    /**
     * Script libraries the component used to bring along (assets/kenedo/external) and no longer does, by
     * the name its scripts asked for them with.
     */
    protected const REMOVED_SCRIPTS = [
        'cbj.dragtable' => 'jQuery Dragtable (configbox/sortable moves table columns now)',
        'cbj.touchpunch' => 'jQuery UI Touch Punch',
        'cbj.colorbox' => 'Colorbox',
        'cbj.spectrum' => 'Spectrum (configbox/colorpicker is the colour picker now)',
        'codemirror' => 'CodeMirror',
    ];

    /**
     * Widgets of jQuery UI a script can only use after asking for 'cbj.ui'. (Not tooltip, tabs, button ...:
     * Bootstrap has methods of the same names.)
     */
    protected const JQUERY_UI_WIDGETS = ['sortable', 'draggable', 'droppable', 'resizable', 'selectable', 'datepicker'];

    /**
     * What a script could only read from RequireJS itself, or from the tag the old loader came with. The
     * component's scripts are ES modules now and RequireJS is there only once a script in the AMD format
     * was asked for.
     */
    protected const LOADER_INTERNALS = '/cb-require-tag|cb-main-file-tag|\\b(requirejs|require|cbrequire)\\.s\\.contexts|\\bcbrequire\\.(undef|config)\\(/';

    /**
     * A RequireJS path (cbGetCustomRequirePaths()) with the name of a module of the component: the
     * component's scripts find each other through the import map, so such a path replaces nothing.
     */
    protected const CORE_MODULE_PATH = '/[\'"](cbj|bootstrap|kenedo|tomselect|modelviewer|configbox\/(?!custom\/)[\w\/.-]+)[\'"]\s*=>/';

    /** Folders of a customization folder whose scripts are someone else's */
    protected const SCRIPT_EXCLUDES = ['/vendor/', '/libs/', '/lib/', '/node_modules/'];

    /**
     * Globals a script cannot count on: the component's copies of the libraries are ES modules and set none, and
     * RequireJS is there only once a script in the AMD format was asked for.
     */
    protected const SCRIPT_GLOBALS = '/\\bwindow\\.(define|requirejs|jQuery|bootstrap|TomSelect)\\b/';

    /** The call a script in the AMD format starts with: define(...), not x.define(...) */
    protected const AMD_DEFINE = '/(?<![.\\w$])define\\s*\\(/';

    protected const VISIBILITY = ['private' => 0, 'protected' => 1, 'public' => 2];

    /** @var list<Finding> */
    protected array $findings = [];

    /** @var array<string, array{count: int, file: string, line: int, new: string}> Old names in use, by old name */
    protected array $oldNames = [];

    /** @var array<string, array{count: int, file: string, line: int}> Removed packages in use, by package name */
    protected array $removedPackages = [];

    /** PHP's own view of the request: not what a task reads */
    protected const REQUEST_SUPERGLOBALS = ['$_GET', '$_POST', '$_REQUEST'];

    protected CatchAllFinder $catchAlls;

    protected ParentConstructorCalls $parentCalls;

    protected ReflectionReads $reflectionReads;

    protected WrittenPrefixes $writtenPrefixes;

    /** @var array<string, bool> Whether a file declares a class without a name (new class { ... }), by file */
    protected array $anonymousClasses = [];

    /**
     * @param CompatMap $map The component's compat/map.php
     * @param CatchAllFinder|null $catchAlls Finds the catch-alls that swallow the end of a task; the component's by default
     * @param ParentConstructorCalls|null $parentCalls Finds the calls of a parent's constructor; the component's by default
     * @param ReflectionReads|null $reflectionReads Finds what reflection is asked for; the component's by default
     * @param WrittenPrefixes|null $writtenPrefixes Finds the tables named with a written-out prefix; the component's by default
     */
    public function __construct(
        protected SourceIndex $component,
        protected array $map,
        ?CatchAllFinder $catchAlls = null,
        ?ParentConstructorCalls $parentCalls = null,
        ?ReflectionReads $reflectionReads = null,
        ?WrittenPrefixes $writtenPrefixes = null,
    ) {
        $this->catchAlls = $catchAlls ?? new CatchAllFinder();
        $this->parentCalls = $parentCalls ?? new ParentConstructorCalls();
        $this->reflectionReads = $reflectionReads ?? new ReflectionReads();
        $this->writtenPrefixes = $writtenPrefixes ?? new WrittenPrefixes();
    }

    /**
     * @return array{index: SourceIndex, map: CompatMap}
     */
    public static function readComponent(string $componentDir): array
    {
        $componentDir = rtrim($componentDir, '/');
        $index = new SourceIndex();

        foreach (self::COMPONENT_DIRS as $dir) {
            $index->addDirectory($componentDir . '/' . $dir, self::COMPONENT_EXCLUDES, $componentDir);
        }

        $mapFile = $componentDir . '/compat/map.php';
        $read = is_file($mapFile) ? require $mapFile : [];
        $map = [
            'aliases' => $read['aliases'] ?? [],
            'legacyNames' => $read['legacyNames'] ?? [],
            'facades' => $read['facades'] ?? [],
        ];

        // The controllers, models and view classes that moved under the namespace, and the short names of all of them
        $mvcFile = $componentDir . '/compat/mvc-map.php';
        $mvc = is_file($mvcFile) ? require $mvcFile : [];
        $map['moved'] = $mvc['classes'] ?? [];
        $map['stateChangingVerbs'] = GuardedTasks::readVerbs($componentDir);
        $tablesFile = $componentDir . '/compat/table-names.php';
        $map['tableNames'] = is_file($tablesFile) ? require $tablesFile : [];
        $map['modelFiles'] = FormGroups::readModelFiles($componentDir);
        $map['coreShortNames'] = [];

        foreach (['controller' => '/controllers/*.php', 'model' => '/models/*.php', 'view' => '/views/*/view.html.php'] as $kind => $pattern) {
            $names = array_keys($mvc['slugs'][$kind] ?? []);
            foreach (glob($componentDir . $pattern) ?: [] as $file) {
                $names[] = ($kind === 'view') ? basename(dirname($file)) : basename($file, '.php');
            }
            $names = array_values(array_unique(array_map('strval', $names)));
            sort($names);
            $map['coreShortNames'][$kind] = $names;
        }

        // The old files of the moved classes, which are gone (helpers/retired_files.txt names them for the installer)
        $map['removedPaths'] = MovedClassRules::readRemovedPaths($componentDir, $map['aliases'], $map['moved']);

        $index->addAliases($map['aliases']);
        $index->addOpaqueClasses(self::ENGINE_CLASSES);

        return ['index' => $index, 'map' => $map];
    }

    /**
     * @return list<Finding>
     */
    public function check(string $customizationDir): array
    {
        $this->findings = [];
        $this->oldNames = [];
        $this->removedPackages = [];
        $this->anonymousClasses = [];

        $custom = new SourceIndex();
        $custom->addDirectory(rtrim($customizationDir, '/'), self::CUSTOMIZATION_EXCLUDES);

        foreach ($custom->getClasses() as $class) {
            $this->checkClass($class, $custom);
        }

        foreach ($custom->getReferences() as $file => $references) {
            foreach ($references as $reference) {
                $this->checkReference($reference, $file, $custom);
            }
        }

        foreach (array_keys($custom->getReferences()) as $file) {
            $this->checkCatchAlls($file);
            $this->checkSuperglobals($file, rtrim($customizationDir, '/'));
            $this->checkReflectionReads($file, $custom);
            $this->checkWrittenPrefixes($file);
            $this->checkTableNameComparisons($file);
            $this->checkFormGroups($file);
        }

        foreach ($this->oldNames as $oldName => $use) {
            $this->add(
                self::NOTE,
                'name.old',
                $oldName . ' still works; it is ' . $use['new'] . ' now (used ' . $use['count'] . ' times)',
                $use['file'],
                $use['line']
            );
        }

        foreach ($this->removedPackages as $package => $use) {
            $own = $this->findOwnPackage(rtrim($customizationDir, '/'), $package);

            if ($own !== null) {
                $this->add(
                    self::NOTE,
                    'package.own',
                    'The component no longer brings ' . $package . ' (used ' . $use['count'] . ' times); the folder\'s own copy in ' . $own
                        . ' serves, as long as its autoloader is loaded before the first use',
                    $use['file'],
                    $use['line']
                );
            } else {
                $this->add(
                    self::ERROR,
                    'package.gone',
                    'The component no longer brings ' . $package . ' (used ' . $use['count'] . ' times): add it to the folder\'s own packages',
                    $use['file'],
                    $use['line']
                );
            }
        }

        $this->checkScripts(rtrim($customizationDir, '/'));
        $this->checkGuardedTasks($custom);
        $this->checkTasksWithoutGuard($custom);
        $this->checkUndeclaredScreens($custom);
        $this->checkUndeclaredEntities($custom);
        $this->checkIncompleteTemplates($customizationDir);

        // Controllers, models and view classes that moved under the namespace
        $movedRules = new MovedClassRules($this->map['moved'] ?? [], $this->map['coreShortNames'] ?? [], $this->map['removedPaths'] ?? []);
        foreach ($movedRules->find(rtrim($customizationDir, '/'), $custom, $this->component) as $finding) {
            $this->findings[] = $finding;
        }

        return $this->findings;
    }

    /**
     * A class of the folder that calls `parent::__construct()` with fewer arguments than the component's
     * constructor needs now: a service gains one when it starts to ask another service. PHP stops with "Too
     * few arguments" when the class is first made.
     *
     * @param ClassInfo $class A class with a parent that reaches into the component
     */
    protected function checkParentConstructorCalls(array $class, SourceIndex $custom): void
    {
        $inherited = $custom->findMethod((string) $class['parent'], '__construct', [$this->component]);

        // No constructor up there, or one of the folder's own classes
        if ($inherited === null || $custom->get($inherited['class']['name']) === $inherited['class']) {
            return;
        }

        $needed = [];

        foreach ($inherited['method']['parameters'] as $parameter) {
            if (!$parameter['optional'] && !$parameter['variadic']) {
                $needed[] = '$' . $parameter['name'];
            }
        }

        $source = ($needed === []) ? false : @file_get_contents($class['file']);

        if ($source === false) {
            return;
        }

        $position = strrpos($class['name'], '\\');
        $shortName = strtolower(($position === false) ? $class['name'] : substr($class['name'], $position + 1));

        foreach ($this->parentCalls->find($source) as $call) {
            if ($call['class'] === null || strtolower($call['class']) !== $shortName || $call['unpacks'] || $call['arguments'] >= count($needed)) {
                continue;
            }

            $this->add(
                self::ERROR,
                'constructor.arguments',
                $class['name'] . ' passes ' . $call['arguments'] . ' of ' . count($needed) . ' arguments to parent::__construct(): '
                    . $inherited['class']['name'] . '::__construct() needs ' . implode(', ', $needed),
                $class['file'],
                $call['line']
            );
        }
    }

    /**
     * A `catch (Throwable)` or `catch (Error)` around a redirect or another end of the task: where tasks end
     * by exception, it catches the end of the task (CatchAllFinder says when).
     */
    protected function checkCatchAlls(string $file): void
    {
        $source = @file_get_contents($file);

        if ($source === false) {
            return;
        }

        foreach ($this->catchAlls->find($source) as $found) {
            $this->add(
                self::WARNING,
                'catch.task-end',
                'catch (' . $found['type'] . ') is around ' . $found['call'] . '() of line ' . $found['callLine']
                    . ': where tasks end by exception (the setting tasks_end_by_exception, and every host that answers many requests in one'
                    . ' process) the end of the task is thrown as TaskEnded and caught here. Put'
                    . ' "catch (\\Rovexo\\CbxCore\\Framework\\Http\\TaskEnded $ended) { throw $ended; }" before it',
                $file,
                $found['line']
            );
        }
    }

    /**
     * Reflection that asks a class of the component for a property or a method it no longer has: PHP throws a
     * ReflectionException there. Mostly test code that emptied what a static class remembered, or called one of its
     * protected methods - both are a service's now.
     */
    protected function checkReflectionReads(string $file, SourceIndex $custom): void
    {
        $source = @file_get_contents($file);

        if ($source === false || stripos($source, 'Reflection') === false) {
            return;
        }

        foreach ($this->reflectionReads->find($source) as $read) {
            $info = $this->component->get($read['class']);

            // Not the component's, replaced by the folder, or not readable to the end
            if ($info === null || $custom->get($read['class']) !== null || !$this->component->isFullyKnown($read['class'])) {
                continue;
            }

            $there = ($read['kind'] === 'property')
                ? $this->component->findProperty($read['class'], $read['member']) !== null
                : $this->component->findMethod($read['class'], $read['member']) !== null;

            if ($there) {
                continue;
            }

            $forwards = isset($info['constants']['CBX_FACADE']);

            $this->add(
                self::ERROR,
                'reflection.gone',
                'Reflection asks ' . $info['name'] . ' for the ' . $read['kind'] . ' ' . $read['member'] . ', which it does not have'
                    . ($forwards ? ' (the class forwards to services now: what it remembered and its protected methods are theirs)' : '')
                    . '. Ask the service instead: its forget() to empty a memory, a double in the container for a prepared answer ('
                    . self::GUIDE . '#r-reflection)',
                $file,
                $read['line']
            );
        }
    }

    /**
     * A statement that names a table of the component with its prefix written out. It works on the database it was
     * written for; the note is there because a copy of the store with another prefix has no such table.
     */
    protected function checkWrittenPrefixes(string $file): void
    {
        $source = @file_get_contents($file);

        if ($source === false || (strpos($source, '_configbox_') === false && strpos($source, '_cbcheckout_') === false)) {
            return;
        }

        foreach ($this->writtenPrefixes->find($source) as $found) {
            $count = count($found['tables']);
            $first = $found['tables'][0];
            $table = substr($first, (int) strpos($first, '_') + 1);

            $this->add(
                self::NOTE,
                'sql.prefix',
                'The statement names ' . $count . ' ' . (($count === 1) ? 'table' : 'tables') . ' with the prefix written out ('
                    . implode(', ', array_slice($found['tables'], 0, 3)) . (($count > 3) ? ', ...' : '') . '): it works on a database with this'
                    . ' prefix only. Write #__ for the prefix (#__' . ($this->map['tableNames'][$table] ?? $table) . ') ('
                    . self::GUIDE . '#r-sql)',
                $file,
                $found['line']
            );
        }
    }

    /**
     * A comparison with a table's old name: in a statement the name is translated, here it is a text that no longer
     * equals what the component answers.
     */
    protected function checkTableNameComparisons(string $file): void
    {
        $source = @file_get_contents($file);

        if ($source === false || (strpos($source, 'configbox_') === false && strpos($source, 'cbcheckout_') === false)) {
            return;
        }

        foreach ((new TableNameComparisons($this->map['tableNames'] ?? []))->find($source) as $found) {
            $this->add(
                self::WARNING,
                'table.compare',
                'Something is compared with ' . $found['old'] . ', the old name of a table. The component answers the new one (getTableName(), the table'
                    . ' names in property definitions), so the two are never equal, and no error says so. Write ' . $found['new'] . ' (' . self::GUIDE . '#r-sql)',
                $file,
                $found['line']
            );
        }
    }

    /**
     * A group the folder adds to a form that begins inside a closed group of the component (FormGroups).
     */
    protected function checkFormGroups(string $file): void
    {
        if (basename(dirname($file)) !== 'model_property_customization') {
            return;
        }

        foreach ((new FormGroups($this->map['modelFiles'] ?? []))->find($file) as $found) {
            $this->add(
                self::WARNING,
                'form.group',
                'The group "' . $found['group'] . '" at position ' . $found['position'] . ' begins inside the component\'s group "' . $found['around'] . '" ('
                    . $found['from'] . ' to ' . $found['to'] . '), which is closed: nobody sees its fields. Move the group with all its fields to positions from '
                    . FormGroups::STORE_POSITIONS_FROM . ' up, where the component puts nothing (' . self::GUIDE . '#r-model-properties)',
                $file,
                $found['line']
            );
        }
    }

    /**
     * One note for each controller of the folder with tasks the request guard holds by their name (GuardedTasks).
     */
    protected function checkGuardedTasks(SourceIndex $custom): void
    {
        foreach ((new GuardedTasks($this->map['stateChangingVerbs'] ?? []))->find($custom, $this->component) as $found) {
            $count = count($found['tasks']);

            $this->add(
                self::NOTE,
                'task.guard',
                $found['class'] . ' has ' . $count . (($count === 1) ? ' task that answers' : ' tasks that answer') . ' only a POST with the form token, because of the'
                    . ' first word of the name: ' . implode(', ', $found['tasks']) . '. Forms and scripts of the component\'s kind send it. A webhook, a link'
                    . ' or a scheduler gets 405 or 403: declare such a task in getTaskGuards() (' . self::GUIDE . '#r-task-guard)',
                $found['file'],
                $found['line']
            );
        }
    }

    /**
     * One warning for each copied template that lacks a part (IncompleteTemplates).
     */
    protected function checkIncompleteTemplates(string $customizationDir): void
    {
        foreach ((new IncompleteTemplates())->find($customizationDir) as $found) {
            $this->add(
                self::WARNING,
                'template.incomplete',
                'The copy of the template ' . $found['template'] . ' lacks a part. Missing: ' . $found['missing'] . '. The lines to add: docs/customization/cbx_services_breaking_changes.md, bc-signin-help',
                $found['file'],
                1
            );
        }
    }

    /**
     * One note for each back-office controller of the folder with tasks nobody can judge by their name (TasksWithoutGuard).
     */
    protected function checkTasksWithoutGuard(SourceIndex $custom): void
    {
        foreach ((new TasksWithoutGuard($this->map['stateChangingVerbs'] ?? []))->find($custom, $this->component) as $found) {
            $this->add(
                self::NOTE,
                'task.unguarded',
                $found['class'] . ' has tasks whose name does not say whether they change something: ' . implode(', ', $found['tasks']) . '. They count as reading: a plain'
                    . ' address runs them, and the view permission of the area is enough. Name each that writes in getTaskGuards(): '
                    . "'" . $found['tasks'][0] . "' => self::GUARD_FORM (" . self::GUIDE . '#r-task-guard)',
                $found['file'],
                $found['line']
            );
        }
    }

    /**
     * One warning for each model of the folder that is in the API and names no area (UndeclaredEntities).
     */
    protected function checkUndeclaredEntities(SourceIndex $custom): void
    {
        foreach ((new UndeclaredEntities())->find($custom, $this->component) as $found) {
            $this->add(
                self::WARNING,
                'api.area',
                $found['class'] . ' is in the API' . (($found['entity'] !== '') ? ' as "' . $found['entity'] . '"' : '') . ' and does not say which area its records belong to,'
                    . ' so no API key opens them. Name it: public function getApiArea() { return \'catalog\'; } (docs/customization/com_configbox_permissions.md)',
                $found['file'],
                $found['line']
            );
        }
    }

    /**
     * One warning for each back-office screen of the folder that names no permission (UndeclaredScreens).
     */
    protected function checkUndeclaredScreens(SourceIndex $custom): void
    {
        foreach ((new UndeclaredScreens())->find($custom, $this->component) as $found) {
            $this->add(
                self::WARNING,
                'screen.permission',
                'The screen "' . $found['screen'] . '" does not say which permission it needs, so only full administrators can open it. Name its area in '
                    . $found['class'] . ': protected function getPermissionArea() { return \'catalog\'; } (docs/customization/com_configbox_permissions.md)',
                $found['file'],
                $found['line']
            );
        }
    }

    /**
     * A file with a namespace that writes `KRequest` or `Throwable` without a `use` line: PHP looks for the class
     * in the file's own namespace and stops with "Class not found" - or, for a catch and an instanceof, says
     * nothing and never matches.
     *
     * @return string|null The class that is meant, null when the name is no such case
     */
    protected function getClassMeantByUnqualifiedName(string $name, SourceIndex $custom): ?string
    {
        $position = strrpos($name, '\\');

        if ($position === false || strncmp($name, 'CbxCustom\\', 10) !== 0 || $custom->has($name)) {
            return null;
        }

        $short = substr($name, $position + 1);
        $isPhps = (class_exists($short, false) || interface_exists($short, false)) && (new \ReflectionClass($short))->isInternal();

        return ($isPhps || $custom->has($short) || $this->component->has($short)) ? $short : null;
    }

    /**
     * An own controller, model or view written the new way is found by its short name too: `ConfigboxModelThings`
     * is `CbxCustom\Shop\Models\ThingsModel`, or the class whose constant SLUG says `things`.
     */
    protected function hasNamespacedClassFor(string $kind, string $oldStyleName, SourceIndex $custom): bool
    {
        $word = ucfirst($kind);
        $slug = strtolower((string) preg_replace('/^(Configbox|Cbcheckout)' . $word . '/i', '', $oldStyleName));

        foreach ($custom->getClasses() as $class) {
            if (preg_match('/^CbxCustom\\\\\w+\\\\' . $word . 's\\\\(?:Admin\\\\)?(\w+)' . $word . '$/', $class['name'], $match) !== 1) {
                continue;
            }

            $own = strtolower($match[1]);

            if (isset($class['constants']['SLUG'])
                && preg_match('/\bSLUG\s*=\s*[\'"]([^\'"]+)/', (string) @file_get_contents($class['file']), $said) === 1
            ) {
                $own = $said[1];
            }

            if ($own === $slug) {
                return true;
            }
        }

        return false;
    }

    /**
     * `self::x()` or `static::x()` in a class of the folder that extends a class of the component, where neither the
     * class nor a parent has a method x(): PHP stops with "Call to undefined method" when the line runs. The usual
     * cause: the parent is a static class that forwards to services now, and x() was one of its protected methods.
     *
     * Says nothing where it cannot be sure: a parent or a trait that is not readable, a class that answers calls it
     * does not declare (__call, __callStatic), a file with a class without a name (whose `self` is not the class
     * around it), and `static::x()` when any class of the folder declares x().
     *
     * @param array{kind: string, class: string, member: string|null, line: int, context: string|null} $reference
     */
    protected function checkOwnCall(array $reference, string $file, SourceIndex $custom): void
    {
        $context = ($reference['context'] !== null) ? $custom->get($reference['context']) : null;
        $member = $reference['member'];

        if ($context === null || $member === null || $context['kind'] !== 'class' || $context['parent'] === null) {
            return;
        }

        if ($custom->findAncestorIn($context['name'], $this->component, [$this->component]) === null
            || !$custom->isFullyKnown($context['name'], [$this->component], true)
            || !$custom->isFullyKnown($context['name'], [$this->component], false)
            || $custom->findMethod($context['name'], $member, [$this->component]) !== null
            || $this->hasAnonymousClass($file)
        ) {
            return;
        }

        $forwarding = null;
        $seen = [];

        for ($info = $context; $info !== null && !isset($seen[strtolower($info['name'])]); $info = ($info['parent'] !== null) ? ($custom->get($info['parent']) ?? $this->component->get($info['parent'])) : null) {
            $seen[strtolower($info['name'])] = true;

            foreach ($info['traits'] as $trait) {
                $traitInfo = $custom->get($trait) ?? $this->component->get($trait);
                // A trait that uses traits: what those bring is not looked up
                if ($traitInfo === null || $traitInfo['traits'] !== []) {
                    return;
                }
            }

            if ($forwarding === null && isset($info['constants']['CBX_FACADE']) && $this->component->get($info['name']) === $info) {
                $forwarding = $info['name'];
            }
        }

        if (strtolower($reference['class']) === 'static') {
            foreach ($custom->getClasses() as $class) {
                if (isset($class['methods'][strtolower($member)])) {
                    return;
                }
            }
        }

        $this->add(
            self::ERROR,
            'method.gone-inherited',
            $context['name'] . ' calls ' . strtolower($reference['class']) . '::' . $member . '(), which neither the class nor a parent has'
                . (($forwarding !== null)
                    ? ' (' . $forwarding . ' forwards to services now, and its protected methods are theirs). Find the service\'s method and ask the service ('
                    : ': PHP stops where the line runs. Call a method that is there (')
                . self::GUIDE . '#r-subclass)',
            $file,
            $reference['line']
        );
    }

    /**
     * Whether a file declares a class without a name. Inside one, `self` and `static` are that class and not the
     * class around it, which is the one the reading of the file names.
     */
    protected function hasAnonymousClass(string $file): bool
    {
        if (!isset($this->anonymousClasses[$file])) {
            $source = @file_get_contents($file);
            $this->anonymousClasses[$file] = $source === false || preg_match('/\\bnew\\s+(readonly\\s+)?class\\b/i', $source) === 1;
        }

        return $this->anonymousClasses[$file];
    }

    /**
     * A controller of the folder that reads $_GET, $_POST or $_REQUEST: a task run by the console or an MCP tool
     * has its parameters in its own request, and on a host that answers many requests in one process PHP's
     * superglobals are not the request at all. One warning per file, at the first read.
     */
    protected function checkSuperglobals(string $file, string $customizationDir): void
    {
        $relative = ltrim(substr($file, \strlen($customizationDir)), '/');

        if (!str_starts_with($relative, 'controllers/')) {
            return;
        }

        $source = @file_get_contents($file);

        if ($source === false) {
            return;
        }

        $names = [];
        $line = 0;

        foreach (\PhpToken::tokenize($source) as $token) {
            if ($token->id === T_VARIABLE && \in_array($token->text, static::REQUEST_SUPERGLOBALS, true)) {
                $names[$token->text] = ($names[$token->text] ?? 0) + 1;
                $line = ($line === 0) ? $token->line : $line;
            }
        }

        if ($names === []) {
            return;
        }

        ksort($names);
        $uses = [];
        foreach ($names as $name => $count) {
            $uses[] = $name . ' (' . $count . ' x)';
        }

        $this->add(
            self::WARNING,
            'request.superglobal',
            'The controller reads ' . implode(', ', $uses) . ': a task run by the console or an MCP tool has its parameters in its'
                . ' own request, and a host that answers many requests in one process has none of them in PHP\'s superglobals. Read'
                . ' them with KRequest::getInt(), getString(), getKeyword() ... instead',
            $file,
            $line
        );
    }

    /**
     * Scripts and templates of the folder that ask for a script library the component no longer brings, or
     * that count on the script loader as it was before the component's scripts became ES modules.
     */
    protected function checkScripts(string $customizationDir): void
    {
        if (!is_dir($customizationDir)) {
            return;
        }

        $files = [];
        $above = strlen(rtrim($customizationDir, '/'));

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($customizationDir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }
            $path = $file->getPathname();
            if (preg_match('/\.(js|php|phtml)$/', $path) !== 1 || substr($path, -7) === '.min.js') {
                continue;
            }
            foreach (self::SCRIPT_EXCLUDES as $exclude) {
                if (strpos($path, $exclude, $above) !== false) {
                    continue 2;
                }
            }
            $files[] = $path;
        }

        sort($files);

        /** @var array{count: int, file: string, line: int}|null $amd The scripts in the AMD format: how many, and the first */
        $amd = null;

        foreach ($files as $path) {
            $lines = file($path, FILE_IGNORE_NEW_LINES);

            if ($lines === false) {
                continue;
            }

            $globals = [];
            $globalLine = 0;
            $isAmd = false;

            foreach ($lines as $index => $line) {
                if (preg_match_all(self::SCRIPT_GLOBALS, $line, $matches) > 0) {
                    $globals += array_flip($matches[0]);
                    $globalLine = ($globalLine === 0) ? $index + 1 : $globalLine;
                }
                if (!$isAmd && substr($path, -3) === '.js' && preg_match(self::AMD_DEFINE, $line) === 1) {
                    $isAmd = true;
                    $amd ??= ['count' => 0, 'file' => $path, 'line' => $index + 1];
                    $amd['count']++;
                }
            }

            if ($globals !== []) {
                $this->add(
                    self::NOTE,
                    'script.global',
                    'The script reads ' . implode(', ', array_keys($globals)) . ': the component sets no such global, so it is the host\'s copy or'
                    . ' nothing (RequireJS is on the page only once a script in the AMD format was asked for). Name \'cbj\' and \'bootstrap\' in'
                    . ' the script\'s define() or cbrequire() list, or import them (' . self::GUIDE . '#r-script-amd)',
                    $path,
                    $globalLine
                );
            }

            if (substr($path, -3) === '.js' && strpos(implode("\n", $lines), 'cbj.ui') === false) {
                foreach ($lines as $index => $line) {
                    if (preg_match('/\.(' . implode('|', self::JQUERY_UI_WIDGETS) . ')\(/', $line, $match) === 1) {
                        $this->add(
                            self::WARNING,
                            'script.needs-ui',
                            'The script uses jQuery UI\'s ' . $match[1] . '() without asking for \'cbj.ui\': the component\'s own scripts no longer load'
                            . ' jQuery UI, so name \'cbj.ui\' in the script\'s define() or cbrequire() list',
                            $path,
                            $index + 1
                        );
                        break;
                    }
                }
            }

            foreach ($lines as $index => $line) {
                if (preg_match(self::LOADER_INTERNALS, $line, $match) === 1) {
                    $this->add(
                        self::WARNING,
                        'script.loader-internals',
                        'The script reads ' . $match[0] . ', a part of the old script loader that is no longer on every page: ask with'
                        . ' cbrequire.defined(\'name\') whether a module is loaded, and read the server\'s settings from the config of configbox/server',
                        $path,
                        $index + 1
                    );
                    break;
                }
            }

            if (substr($path, -4) === '.php' && strpos(implode("\n", $lines), 'cbGetCustomRequirePaths') !== false) {
                foreach ($lines as $index => $line) {
                    if (preg_match(self::CORE_MODULE_PATH, $line, $match) === 1) {
                        $this->add(
                            self::ERROR,
                            'script.replaces-module',
                            'cbGetCustomRequirePaths() names \'' . $match[1] . '\', a module of the component: its scripts find each other through the'
                            . ' import map now, so this path replaces nothing. Write the replacement as an ES module and name it in cbGetCustomScriptModules()',
                            $path,
                            $index + 1
                        );
                    }
                }
            }

            foreach (self::REMOVED_SCRIPTS as $name => $library) {
                foreach ($lines as $index => $line) {
                    if (strpos($line, "'" . $name . "'") !== false || strpos($line, '"' . $name . '"') !== false) {
                        $this->add(
                            self::ERROR,
                            'script.gone',
                            'The component no longer brings ' . $library . ': \'' . $name . '\' loads nothing; bring the library in the folder\'s own assets',
                            $path,
                            $index + 1
                        );
                        break;
                    }
                }
            }
        }

        if ($amd !== null) {
            $this->add(
                self::NOTE,
                'script.amd',
                $amd['count'] . ' ' . (($amd['count'] === 1) ? 'script is' : 'scripts are') . ' in the AMD format (define(...)): they keep working,'
                . ' loaded by RequireJS when first asked for. Converting to ES modules is optional: node build/amd-to-esm.mjs <file or folder> ('
                . self::GUIDE . '#r-script-amd)',
                $amd['file'],
                $amd['line']
            );
        }
    }

    /**
     * @return string|null Where the customization folder has the package itself (relative to the folder), null when nowhere
     */
    protected function findOwnPackage(string $customizationDir, string $package): ?string
    {
        foreach (['vendor', 'libs/vendor', 'lib/vendor', 'libraries/vendor'] as $vendorDir) {
            if (is_dir($customizationDir . '/' . $vendorDir . '/' . $package)) {
                return $vendorDir . '/' . $package;
            }
        }

        return null;
    }

    /**
     * @param ClassInfo $class
     */
    protected function checkClass(array $class, SourceIndex $custom): void
    {
        $twin = $this->component->get($class['name']);

        if ($twin !== null) {
            $this->checkCopy($class, $twin);
        }

        if ($class['parent'] === null) {
            return;
        }

        $parent = $custom->get($class['parent']) ?? $this->component->get($class['parent']);

        if ($parent !== null && $parent['final']) {
            $this->add(self::ERROR, 'class.final', $class['name'] . ' extends ' . $parent['name'] . ', which is final', $class['file'], $class['line']);
        }

        // Only what reaches into the component matters here
        if ($custom->findAncestorIn($class['name'], $this->component, [$this->component]) === null) {
            return;
        }

        foreach ($class['methods'] as $method) {
            if (strtolower($method['name']) === '__construct') {
                continue;
            }

            $inherited = $custom->findMethod($class['parent'], $method['name'], [$this->component]);

            if ($inherited === null || $inherited['method']['visibility'] === 'private' || $custom->get($inherited['class']['name']) === $inherited['class']) {
                continue;
            }

            foreach ($this->compareMethods($method, $inherited['method']) as [$severity, $problem]) {
                $this->add(
                    $severity,
                    'method.declaration',
                    $class['name'] . '::' . $method['name'] . '() ' . $problem . ' (' . $inherited['class']['name'] . '::' . $inherited['method']['name'] . '())',
                    $class['file'],
                    $method['line']
                );
            }
        }

        $this->checkParentConstructorCalls($class, $custom);

        foreach ($class['properties'] as $property) {
            $inherited = $custom->findParentProperty($class['name'], $property['name'], [$this->component]);

            if ($inherited === null || $inherited['property']['visibility'] === 'private' || $custom->get($inherited['class']['name']) === $inherited['class']) {
                continue;
            }

            $where = ' (' . $inherited['class']['name'] . '::$' . $property['name'] . ')';

            if ($inherited['property']['type'] !== null && $this->normaliseType($inherited['property']['type']) !== $this->normaliseType((string) $property['type'])) {
                $this->add(self::ERROR, 'property.type', $class['name'] . '::$' . $property['name'] . ' has to be declared as ' . $inherited['property']['type'] . $where, $class['file'], $property['line']);
            }
            if ($inherited['property']['static'] !== $property['static']) {
                $this->add(self::ERROR, 'property.static', $class['name'] . '::$' . $property['name'] . ' is ' . ($property['static'] ? '' : 'not ') . 'static, the one it redeclares is' . ($property['static'] ? ' not' : '') . $where, $class['file'], $property['line']);
            }
        }
    }

    /**
     * A class of the customization folder that has the name of a component class: a
     * system_overrides copy, which replaces the class whole.
     *
     * @param ClassInfo $copy
     * @param ClassInfo $original
     */
    protected function checkCopy(array $copy, array $original): void
    {
        $missing = [];

        foreach ($original['methods'] as $key => $method) {
            if ($method['visibility'] !== 'private' && !isset($copy['methods'][$key])) {
                $missing[] = $method['name'];
            }
        }

        $this->add(
            ($missing !== []) ? self::WARNING : self::NOTE,
            'copy',
            $copy['name'] . ' replaces the component\'s class whole'
            . (($missing !== []) ? '; the component has ' . count($missing) . ' methods the copy lacks: ' . implode(', ', array_slice($missing, 0, 8)) . ((count($missing) > 8) ? ', ...' : '') : ''),
            $copy['file'],
            $copy['line']
        );

        // A copy of a static class that forwards to services now
        foreach ($this->map['facades'] as $service => $legacyClasses) {
            foreach ($legacyClasses as $legacyClass => $methods) {
                if (strcasecmp($legacyClass, $copy['name']) !== 0) {
                    continue;
                }
                $serviceInfo = $this->component->get($service);
                $bypassed = [];
                foreach ($methods as $serviceMethod => $legacyMethod) {
                    $declared = $serviceInfo['methods'][strtolower($serviceMethod)] ?? null;
                    if (isset($copy['methods'][strtolower($legacyMethod)]) && $declared !== null && !$this->isPlainlyTyped($declared)) {
                        $bypassed[] = $legacyMethod;
                    }
                }
                $position = strrpos($service, '\\');
                $shortName = ($position === false) ? $service : substr($service, $position + 1);
                $this->add(
                    ($bypassed !== []) ? self::WARNING : self::NOTE,
                    'copy.service',
                    $copy['name'] . ' is ' . $shortName . ' now: extend it in src/ instead of keeping a copy'
                    . (($bypassed !== []) ? '; new code no longer asks the copy for ' . implode(', ', $bypassed) : ''),
                    $copy['file'],
                    $copy['line']
                );
            }
        }
    }

    /**
     * @param array{kind: string, class: string, member: string|null, line: int, context: string|null} $reference
     */
    protected function checkReference(array $reference, string $file, SourceIndex $custom): void
    {
        $name = $reference['class'];
        $lower = strtolower($name);

        foreach (self::REMOVED_PACKAGES as $prefix => $package) {
            if (strncasecmp(ltrim($name, '\\'), $prefix, strlen($prefix)) === 0) {
                $this->removedPackages[$package] ??= ['count' => 0, 'file' => $file, 'line' => $reference['line']];
                $this->removedPackages[$package]['count']++;
                return;
            }
        }

        if (in_array($reference['kind'], ['model', 'view', 'controller'], true)) {
            if (preg_match('/^(Configbox|Cbcheckout)(Model|View|Controller)\w+$/i', $name) && !$custom->has($name) && !$this->component->has($name)) {
                $served = $this->getServedModelName($name, $custom);
                if ($served !== null) {
                    $this->noteOldName($name, $served, $file, $reference['line']);
                } elseif (!$this->hasNamespacedClassFor($reference['kind'], $name, $custom)) {
                    $this->add(self::ERROR, 'class.gone', 'There is no ' . $reference['kind'] . ' class ' . $name, $file, $reference['line']);
                }
            }
            return;
        }

        $meant = $this->getClassMeantByUnqualifiedName($name, $custom);

        if ($meant !== null) {
            $this->add(
                self::ERROR,
                'class.unqualified',
                'The file has a namespace, so ' . $meant . ' is read as ' . $name . ', which is not there'
                    . (in_array($reference['kind'], ['catch', 'instanceof', 'type'], true) ? ' (PHP does not say so here: it never matches)' : '')
                    . '. Add "use ' . $meant . ';" or write \\' . $meant . ' (' . self::GUIDE . '#r-mvc-new)',
                $file,
                $reference['line']
            );
            return;
        }

        // ConfigboxModelAdminQuestions::class is a text, handed to the model factory as a rule
        if ($reference['kind'] === 'name' && !$custom->has($name) && !$this->component->has($name)) {
            $served = $this->getServedModelName($name, $custom);
            if ($served !== null) {
                $this->noteOldName($name, $served, $file, $reference['line']);
                return;
            }

            // The text ConfigboxModelThings::class for a class written the new way: the factory finds it
            if (preg_match('/^(?:Configbox|Cbcheckout)(Model|View|Controller)\w+$/i', $name, $kind) === 1
                && $this->hasNamespacedClassFor(strtolower($kind[1]), $name, $custom)
            ) {
                return;
            }
        }

        if ($lower === 'parent' && $reference['kind'] === 'static-call' && $reference['context'] !== null && $reference['member'] !== null) {
            $context = $custom->get($reference['context']);
            if ($context !== null && $context['parent'] !== null
                && $custom->isFullyKnown($context['parent'], [$this->component], false)
                && $custom->findMethod($context['parent'], $reference['member'], [$this->component]) === null
            ) {
                $this->add(self::ERROR, 'method.gone', $reference['context'] . ' calls parent::' . $reference['member'] . '(), which no parent has', $file, $reference['line']);
            }
            return;
        }

        if (($lower === 'self' || $lower === 'static') && $reference['kind'] === 'static-call') {
            $this->checkOwnCall($reference, $file, $custom);
            return;
        }

        if (in_array($lower, ['self', 'static', 'parent'], true) || $custom->get($name) !== null) {
            return;
        }

        $isComponentClass = $this->component->has($name);

        if (!$isComponentClass) {
            $looksLikeOurs = strpos($name, '\\') === false
                ? (bool) preg_match(self::COMPONENT_NAME, $name)
                : strncmp($name, 'Rovexo\\CbxCore\\', 15) === 0;

            // Old class names stand without an import, the entry to the services does not
            if ($name === 'Cbx') {
                $this->add(self::ERROR, 'class.gone', 'There is no class Cbx without its import: use Rovexo\\CbxCore\\Cbx; is missing at the top of the file', $file, $reference['line']);
                return;
            }

            if ($looksLikeOurs && !class_exists($name, false) && !interface_exists($name, false)) {
                $this->add(self::ERROR, 'class.gone', 'There is no class ' . $name . ' (' . $reference['kind'] . ')', $file, $reference['line']);
            }
            return;
        }

        if (isset($this->map['aliases'][$lower]) && !$this->isLastingOldName($this->map['aliases'][$lower])) {
            $this->noteOldName($name, $this->map['aliases'][$lower], $file, $reference['line']);
        }

        if ($reference['kind'] === 'static-property' && $reference['member'] !== null) {
            $property = $this->component->findProperty($name, $reference['member']);

            // PHP stops there ("Access to undeclared static property"), reading or writing
            if (($property === null || !$property['property']['static']) && $this->component->isFullyKnown($name)) {
                $forwards = isset($this->component->get($name)['constants']['CBX_FACADE']);
                $this->add(
                    self::ERROR,
                    'property.gone',
                    'There is no static property ' . $name . '::$' . $reference['member']
                    . ($forwards ? ' (the class forwards to services now, and what it remembered is theirs)' : ''),
                    $file,
                    $reference['line']
                );
            }
            return;
        }

        if ($reference['kind'] !== 'static-call' || $reference['member'] === null) {
            return;
        }

        $found = $this->component->findMethod($name, $reference['member']);

        if ($found === null) {
            if ($this->component->isFullyKnown($name)) {
                $this->add(self::ERROR, 'method.gone', 'There is no method ' . $name . '::' . $reference['member'] . '()', $file, $reference['line']);
            }
            return;
        }

        foreach ($this->map['facades'] as $service => $legacyClasses) {
            foreach ($legacyClasses as $legacyClass => $methods) {
                $serviceMethod = array_search($found['method']['name'], $methods, true);
                if (strcasecmp($legacyClass, $found['class']['name']) === 0 && $serviceMethod !== false) {
                    $position = strrpos($service, '\\');
                    $this->noteOldName(
                        $legacyClass . '::' . $found['method']['name'] . '()',
                        (($position === false) ? $service : substr($service, $position + 1)) . '::' . $serviceMethod . '()',
                        $file,
                        $reference['line']
                    );
                }
            }
        }
    }

    /**
     * @param SourceIndex|null $custom The folder's own classes: its model is served under the name with "Admin" too
     * @return string|null The model class the model factory serves for a retired name, null when it serves none
     */
    protected function getServedModelName(string $name, ?SourceIndex $custom = null): ?string
    {
        $served = self::RETIRED_MODEL_NAMES[strtolower($name)] ?? null;

        if ($served === null && preg_match('/^ConfigboxModelAdmin(\w+)$/i', $name, $match)) {
            $served = 'ConfigboxModel' . ucfirst($match[1]);
        }

        if ($served === null) {
            return null;
        }

        $info = $custom?->get($served) ?? $this->component->get($served);

        return ($info !== null) ? $info['name'] : null;
    }

    /**
     * @param MethodInfo $child
     * @param MethodInfo $parent
     * @return list<array{0: string, 1: string}> Severity and what is wrong
     */
    protected function compareMethods(array $child, array $parent): array
    {
        $problems = [];

        if ($parent['final']) {
            $problems[] = [self::ERROR, 'overrides a final method'];
        }
        if ($parent['static'] !== $child['static']) {
            $problems[] = [self::ERROR, 'is ' . ($child['static'] ? '' : 'not ') . 'static, the method it overrides is' . ($child['static'] ? ' not' : '')];
        }
        if (self::VISIBILITY[$child['visibility']] < self::VISIBILITY[$parent['visibility']]) {
            $problems[] = [self::ERROR, 'is ' . $child['visibility'] . ', the method it overrides is ' . $parent['visibility']];
        }

        if ($parent['returnType'] !== null) {
            if ($child['returnType'] === null) {
                $problems[] = [self::ERROR, 'has to declare the return type ' . $parent['returnType']];
            } elseif (!$this->isSameOrNarrower($child['returnType'], $parent['returnType'])) {
                $problems[] = [self::WARNING, 'returns ' . $child['returnType'] . ', the method it overrides ' . $parent['returnType']];
            }
        }

        $childParameters = $child['parameters'];
        $childCount = count($childParameters);
        $variadicAt = null;

        foreach ($childParameters as $position => $parameter) {
            if ($parameter['variadic']) {
                $variadicAt = $position;
            }
        }

        foreach ($parent['parameters'] as $position => $parentParameter) {
            $childParameter = $childParameters[$position] ?? (($variadicAt !== null) ? $childParameters[$variadicAt] : null);

            if ($childParameter === null) {
                $problems[] = [self::ERROR, 'takes ' . $childCount . ' parameters, the method it overrides ' . count($parent['parameters'])];
                break;
            }
            if ($childParameter['byReference'] !== $parentParameter['byReference']) {
                $problems[] = [self::ERROR, 'takes $' . $childParameter['name'] . ($childParameter['byReference'] ? '' : ' not') . ' by reference, unlike the method it overrides'];
            }
            if ($parentParameter['optional'] && !$childParameter['optional']) {
                $problems[] = [self::ERROR, 'requires $' . $childParameter['name'] . ', which the method it overrides does not'];
            }
            if ($childParameter['type'] !== null && $this->normaliseType($childParameter['type']) !== 'mixed') {
                if ($parentParameter['type'] === null) {
                    $problems[] = [self::ERROR, 'narrows $' . $childParameter['name'] . ' to ' . $childParameter['type'] . ', the method it overrides takes anything'];
                } elseif (!$this->isSameOrNarrower($parentParameter['type'], $childParameter['type'])) {
                    $problems[] = [self::WARNING, 'takes $' . $childParameter['name'] . ' as ' . $childParameter['type'] . ', the method it overrides as ' . $parentParameter['type']];
                }
            }
        }

        foreach (array_slice($childParameters, count($parent['parameters'])) as $extra) {
            if (!$extra['optional']) {
                $problems[] = [self::ERROR, 'requires the extra parameter $' . $extra['name']];
            }
        }

        return $problems;
    }

    /**
     * @param MethodInfo $method
     */
    protected function isPlainlyTyped(array $method): bool
    {
        $plain = ['int', 'float', 'string', 'bool', 'array', 'callable', 'iterable', 'object', 'mixed', 'void', 'null', 'false', 'true', 'never'];
        $types = [$method['returnType']];

        foreach ($method['parameters'] as $parameter) {
            $types[] = $parameter['type'];
        }

        foreach ($types as $type) {
            if ($type !== null && !in_array(strtolower($type), $plain, true)) {
                return false;
            }
        }

        return true;
    }

    protected function normaliseType(string $type): string
    {
        $type = strtolower(str_replace(' ', '', ltrim($type, '\\')));

        if ($type !== '' && $type[0] === '?') {
            $type = substr($type, 1) . '|null';
        }

        // An old name that is an alias is the class it stands for: `KenedoView $view` over a method that takes
        // `Rovexo\CbxCore\Framework\Mvc\View $view` is the same declaration
        $aliases = $this->map['aliases'];
        $parts = array_map(
            static function (string $part) use ($aliases): string {
                $part = ltrim($part, '\\');

                return isset($aliases[$part]) ? strtolower($aliases[$part]) : $part;
            },
            explode('|', $type),
        );
        sort($parts);

        return implode('|', $parts);
    }

    /**
     * Whether a type allows nothing the other does not: the same type, or a part of its union.
     * Says nothing about classes that extend one another - those come out as "not", and a warning.
     */
    protected function isSameOrNarrower(string $type, string $than): bool
    {
        $wider = explode('|', $this->normaliseType($than));

        if (in_array('mixed', $wider, true)) {
            return true;
        }

        return array_diff(explode('|', $this->normaliseType($type)), $wider) === [];
    }

    /**
     * The framework's old names (KenedoModel, KText, KenedoPropertyJoin ...) stay for good: a store has thousands of
     * uses, and a note for each name would bury the findings that ask for work.
     *
     * @param string $class The class an old name is an alias of
     */
    protected function isLastingOldName(string $class): bool
    {
        // A controller, model or view class that moved: its old name is what stores and the engine ask the
        // factories with, and stays
        if (isset($this->map['moved'][$class])) {
            return true;
        }

        foreach (self::LASTING_ALIAS_PREFIXES as $prefix) {
            if (strncmp($class, $prefix, strlen($prefix)) === 0) {
                return true;
            }
        }

        return false;
    }

    protected function noteOldName(string $oldName, string $newName, string $file, int $line): void
    {
        if (!isset($this->oldNames[$oldName])) {
            $this->oldNames[$oldName] = ['count' => 0, 'file' => $file, 'line' => $line, 'new' => $newName];
        }

        $this->oldNames[$oldName]['count']++;
    }

    protected function add(string $severity, string $code, string $message, string $file, int $line): void
    {
        $this->findings[] = ['severity' => $severity, 'code' => $code, 'message' => $message, 'file' => $file, 'line' => $line];
    }
}
