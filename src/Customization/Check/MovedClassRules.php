<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customization\Check;

/**
 * What a customization folder can trip over now that controllers, models and view classes of the component move
 * under the namespace (src/<Area>/{Controllers,Models,Views}/, compat/mvc-map.php).
 *
 * The old names stay aliases, so most of a folder goes on working untouched. The old FILES are gone: a line that
 * loads one by its path fails. These rules find the places where two things answer to one name, where a file of
 * the component is named by its old path, and where a class name is read as a text.
 *
 * @phpstan-import-type ClassInfo from SourceParser
 * @phpstan-type Finding array{severity: string, code: string, message: string, file: string, line: int}
 * @phpstan-type MovedClasses array<string, array{0: string, 1: string, 2: string, 3: string}>
 */
class MovedClassRules
{
    protected const GUIDE = 'docs/customization/cbx_upgrade_to_services.md';

    protected const FOLDERS = ['controller' => 'controllers', 'model' => 'models', 'view' => 'views'];

    /**
     * @param MovedClasses $moved The component's moved classes: class => [kind, short name, side, old name]
     * @param array<string, list<string>> $coreShortNames kind => the short names of the component's classes, moved or not
     * @param array<string, array{0: string, 1: string}> $removedPaths The old files of the moved classes, which are
     *        gone: path from the component's folder, in lower case => [old name of the class, its file under src/]
     *        (readRemovedPaths())
     */
    public function __construct(protected array $moved, protected array $coreShortNames, protected array $removedPaths = [])
    {
    }

    /**
     * @return list<Finding>
     */
    public function find(string $customizationDir, SourceIndex $custom, SourceIndex $component): array
    {
        $customizationDir = rtrim($customizationDir, '/');

        return array_merge(
            $this->findBothForms($customizationDir, $custom),
            $this->findShadowFiles($customizationDir),
            $this->findStandInsThatDoNotExtend($customizationDir, $custom, $component),
            $this->findChildrenOfMovedClasses($custom),
            $this->findCorePaths($custom, $customizationDir),
            $this->findListsOfCoreFolders($custom, $customizationDir),
            $this->findNamesReadAsText($custom)
        );
    }

    /**
     * A copy of a moved class under its old name (system_overrides/) AND a `CbxCustom` class at its path: they
     * stack - the copy is the class, the `CbxCustom` class extends it and is made. One of the two is almost
     * always a leftover.
     *
     * @return list<Finding>
     */
    protected function findBothForms(string $customizationDir, SourceIndex $custom): array
    {
        $findings = [];

        foreach ($this->moved as $class => $row) {
            $copy = $custom->get($row[3]);
            $standIn = $this->getStandInFile($customizationDir, $class);

            if ($copy === null || $standIn === null) {
                continue;
            }

            $findings[] = [
                'severity' => CompatibilityCheck::WARNING,
                'code' => 'override.both',
                'message' => 'The folder has a copy of ' . $row[3] . ' (' . $this->relative($customizationDir, $copy['file']) . ') and a class at its path'
                    . ' under CbxCustom (' . $this->relative($customizationDir, $standIn) . '). Both are in effect: the copy is the class, the CbxCustom class'
                    . ' extends the copy and is the one that is made. Keep one of them (' . self::GUIDE . '#r-mvc-override)',
                'file' => $standIn,
                'line' => 1,
            ];
        }

        return $findings;
    }

    /**
     * A file of the folder at the old-style place of a component class (controllers/cart.php, models/products.php,
     * views/cart/view.html.php). The model and the view factory never load it: the component's class answers to the
     * name. A controller file is loaded in front of the component's class when a request names the controller, and
     * not when code asks for the controller first.
     *
     * @return list<Finding>
     */
    protected function findShadowFiles(string $customizationDir): array
    {
        $findings = [];

        foreach (self::FOLDERS as $kind => $folder) {
            foreach ($this->coreShortNames[$kind] ?? [] as $slug) {
                $file = $customizationDir . '/' . $folder . '/' . $slug . (($kind === 'view') ? '/view.html.php' : '.php');

                if (!is_file($file)) {
                    continue;
                }

                $findings[] = [
                    'severity' => CompatibilityCheck::WARNING,
                    'code' => 'override.shadow',
                    'message' => $this->relative($customizationDir, $file) . ' has the short name of a ' . $kind . ' of the component. '
                        . (($kind === 'controller')
                            ? 'It is loaded in the place of the component\'s class only when a request names the controller before any code asked for it; do not count on it.'
                            : 'It is never loaded: the component\'s class answers to the name.')
                        . ' To replace a method, write a class under CbxCustom at the path of the component\'s class (' . self::GUIDE . '#r-mvc-override)',
                    'file' => $file,
                    'line' => 1,
                ];
            }
        }

        return $findings;
    }

    /**
     * A class under `CbxCustom` at the path of a moved class that does not extend it: the factories make the
     * component's class and never this one.
     *
     * @return list<Finding>
     */
    protected function findStandInsThatDoNotExtend(string $customizationDir, SourceIndex $custom, SourceIndex $component): array
    {
        $findings = [];

        foreach ($this->moved as $class => $row) {
            $file = $this->getStandInFile($customizationDir, $class);

            if ($file === null) {
                continue;
            }

            $standIn = $custom->get('CbxCustom\\' . substr($class, strlen('Rovexo\\CbxCore\\')));
            $extends = false;

            if ($standIn !== null) {
                // By the namespaced name or by the old one, directly or through classes of the folder
                for ($current = $standIn, $steps = 0; $current !== null && $current['parent'] !== null && $steps < 20; $steps++) {
                    $parent = ltrim($current['parent'], '\\');
                    if (strcasecmp($parent, $class) === 0 || strcasecmp($parent, $row[3]) === 0) {
                        $extends = true;
                        break;
                    }
                    $current = $custom->get($parent);
                }
            }

            if (!$extends) {
                $findings[] = [
                    'severity' => CompatibilityCheck::WARNING,
                    'code' => 'custom.not-subclass',
                    'message' => $this->relative($customizationDir, $file) . ' is at the path of ' . $class . ' and does not extend it: the '
                        . $row[0] . ' factory makes the component\'s class and never this one. Let it extend \\' . $class . ' ('
                        . self::GUIDE . '#r-mvc-override)',
                    'file' => $file,
                    'line' => ($standIn === null) ? 1 : $standIn['line'],
                ];
            }
        }

        return $findings;
    }

    /**
     * Classes of the folder that extend a moved class by its old name: they go on working, the old name is an alias.
     * One note per parent, so that a folder with twenty question types reads as one line.
     *
     * @return list<Finding>
     */
    protected function findChildrenOfMovedClasses(SourceIndex $custom): array
    {
        $byOldName = [];
        foreach ($this->moved as $class => $row) {
            $byOldName[strtolower($row[3])] = [$row[3], $class];
        }

        $children = [];
        foreach ($custom->getClasses() as $class) {
            $parent = ($class['parent'] === null) ? '' : strtolower(ltrim($class['parent'], '\\'));
            if (isset($byOldName[$parent])) {
                $children[$parent][] = $class;
            }
        }

        $findings = [];
        ksort($children);
        foreach ($children as $parent => $classes) {
            $names = array_map(static fn (array $class): string => $class['name'], $classes);
            $findings[] = [
                'severity' => CompatibilityCheck::NOTE,
                'code' => 'extends.moved',
                'message' => count($classes) . ' ' . ((count($classes) === 1) ? 'class extends ' : 'classes extend ') . $byOldName[$parent][0]
                    . ', which is ' . $byOldName[$parent][1] . ' now (' . implode(', ', array_slice($names, 0, 5)) . ((count($names) > 5) ? ', ...' : '')
                    . '). Nothing to do: the old name is an alias of the class and stays (' . self::GUIDE . '#r-controller)',
                'file' => $classes[0]['file'],
                'line' => $classes[0]['line'],
            ];
        }

        return $findings;
    }

    /**
     * A line that names the old file of a class that moved under `src/`: a controller, a model or a view class of
     * the component (`controllers/cart.php`, `models/products.php`, `views/cart/view.html.php`) or a class of the
     * framework (`external/kenedo/classes/KenedoModel.php`, `external/kenedo/helpers/file.php`,
     * `external/kenedo/properties/string.php`). Those files are gone ($removedPaths); the classes are found by
     * their names. `require` and `require_once` of such a path stop the request ("Failed to open stream: No such
     * file or directory", then "Failed opening required"); `include` warns and goes on without the class;
     * `is_file()` and its like answer false; `file_get_contents()` and its like warn and answer false.
     *
     * The path is recognised however it is put together - after `getComponentDir()`, a constant of the host
     * (`JPATH_SITE`), `__DIR__ . '/../..'`, `dirname(__FILE__)`, a variable - by the text it ends with. A path
     * that leads into the customization folder itself (the store's own `models/products.php`) is none of it, and
     * neither is a file of the component that is still there (`external/kenedo/helpers/init.php`, a template).
     *
     * @return list<Finding>
     */
    protected function findCorePaths(SourceIndex $custom, string $customizationDir): array
    {
        $findings = [];

        if ($this->removedPaths === []) {
            return [];
        }

        foreach (array_keys($custom->getReferences()) as $file) {
            $source = @file_get_contents($file);

            if ($source === false || preg_match('/(controllers|models|views|kenedo)[\/\\\\]/', $source) !== 1) {
                continue;
            }

            $componentVariables = $this->getPathVariables($source, self::COMPONENT_MARKERS);
            $customizationVariables = $this->getPathVariables($source, self::CUSTOMIZATION_MARKERS);

            foreach ($this->getStatements($source) as [$line, $statement]) {
                // 'a/' . 'b.php' is one text
                $joined = (string) preg_replace('/\'\s*\.\s*\'|"\s*\.\s*"/', '', $statement);

                if (preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)"/', $joined, $literals, PREG_SET_ORDER) < 1) {
                    continue;
                }

                foreach ($literals as $literal) {
                    $text = (string) preg_replace('#/+#', '/', strtr((($literal[1] ?? '') !== '') ? $literal[1] : ($literal[2] ?? ''), '\\', '/'));

                    if (preg_match('#(?:^|/)((?:controllers|models)/[A-Za-z0-9_]+\.php|views/[A-Za-z0-9_]+/view\.html\.php|external/kenedo/(?:classes|helpers|properties)/[A-Za-z0-9_]+\.php)$#', $text, $match) !== 1) {
                        continue;
                    }

                    $path = $match[1];
                    $removed = $this->removedPaths[strtolower($path)] ?? null;

                    if ($removed === null) {
                        continue;
                    }

                    $where = $this->whereThePathLeads($statement, $text, $path, $file, $customizationDir, $componentVariables, $customizationVariables);

                    if ($where === 'customization') {
                        continue;
                    }

                    $findings[] = $this->corePathFinding($statement, $path, $removed, $where === 'component', $file, $line);
                    break;
                }
            }
        }

        return $findings;
    }

    /** What makes a list of the files in a folder */
    protected const LISTING = '/\b(?:glob|scandir|opendir|dir)\s*\(|\b(?:Recursive)?DirectoryIterator\s*\(|\b(?:FilesystemIterator|GlobIterator)\s*\(/';

    /** A folder that held the moved classes, as the end of a path or before a pattern; `views` only where the class files are asked for */
    protected const CLASS_FOLDERS = '#(?:^|/)(controllers|models|external/kenedo/(?:classes|helpers|properties)|views/\*+/view\.html\.php)(?=/?$|/[^/]*\*[^/]*$)#';

    /**
     * A list of the component's classes made from the folder they were in: `glob($componentDir . '/models/*.php')`,
     * `scandir()`, a directory iterator. The folders hold no moved class any more, so the list is empty or has only
     * what is left, and PHP says nothing: an audit, a test or a menu made from it just covers less.
     *
     * Followed through one variable (`$dir = ... . '/models'; glob($dir . '/*.php')`). A list of the store's own
     * folder is none of it.
     *
     * @return list<Finding>
     */
    protected function findListsOfCoreFolders(SourceIndex $custom, string $customizationDir): array
    {
        $findings = [];

        // A component whose classes did not move has them in the folders
        if ($this->removedPaths === []) {
            return [];
        }

        foreach (array_keys($custom->getReferences()) as $file) {
            $source = @file_get_contents($file);

            if ($source === false || preg_match(self::LISTING, $source) !== 1) {
                continue;
            }

            $componentVariables = $this->getPathVariables($source, self::COMPONENT_MARKERS);
            $customizationVariables = $this->getPathVariables($source, self::CUSTOMIZATION_MARKERS);
            $folderVariables = [];

            foreach ($this->getStatements($source) as [$line, $statement]) {
                $isListing = preg_match_all(self::LISTING, $statement, $calls, PREG_OFFSET_CAPTURE) > 0;

                if (!$isListing) {
                    if (preg_match('/^\s*\$(\w+)\s*=(?!=)/', $statement, $variable) === 1) {
                        $folder = $this->getClassFolder($statement);
                        $folderVariables[$variable[1]] = ($folder === '') ? null : [
                            $folder,
                            $this->whereThePathLeads($statement, $folder, $folder, $file, $customizationDir, $componentVariables, $customizationVariables),
                        ];
                    }
                    continue;
                }

                // Each call by itself: one statement often lists the component's folder and the store's own
                foreach ($calls[0] as $i => $call) {
                    $end = $calls[0][$i + 1][1] ?? \strlen($statement);
                    $text = substr($statement, $call[1], $end - $call[1]);
                    $folder = $this->getClassFolder($text);

                    if ($folder !== '') {
                        $where = $this->whereThePathLeads($text, $folder, $folder, $file, $customizationDir, $componentVariables, $customizationVariables);
                    } elseif (preg_match('/^[^$]*\$(\w+)/', $text, $used) === 1 && isset($folderVariables[$used[1]])) {
                        [$folder, $where] = $folderVariables[$used[1]];
                    } else {
                        continue;
                    }

                    if ($where === 'customization') {
                        continue;
                    }

                    $findings[] = [
                        'severity' => CompatibilityCheck::WARNING,
                        'code' => 'path.list',
                        'message' => 'A list of the files in ' . $folder . ': the component\'s classes are not there any more, so the list is empty or not complete, and'
                            . ' PHP says nothing. Ask ClassLocator::getCoreShortNames() for the short names'
                            . (($where === 'component') ? '' : '. (The check cannot follow where the path starts: nothing to do if it is the store\'s own folder)')
                            . ' (' . self::GUIDE . '#r-core-path)',
                        'file' => $file,
                        'line' => $line,
                    ];
                    break;
                }
            }
        }

        return $findings;
    }

    /**
     * @return string The folder of the component's classes a statement names in a text ('models'), '' for none
     */
    protected function getClassFolder(string $statement): string
    {
        $joined = (string) preg_replace('/\'\s*\.\s*\'|"\s*\.\s*"/', '', $statement);

        if (preg_match_all('/\'([^\']*)\'|"([^"]*)"/', $joined, $texts, PREG_SET_ORDER) > 0) {
            foreach ($texts as $text) {
                if (preg_match(self::CLASS_FOLDERS, strtr((($text[1] ?? '') !== '') ? $text[1] : ($text[2] ?? ''), '\\', '/'), $match) === 1) {
                    return $match[1];
                }
            }
        }

        return '';
    }

    /** What says that a path leads into the component's folder */
    protected const COMPONENT_MARKERS = 'getComponentDir|KPATH_DIR_CB|KPATH_ROOT|JPATH_COMPONENT|JPATH_SITE|JPATH_ROOT|JPATH_BASE|JPATH_ADMINISTRATOR'
        . '|com_configbox|CONFIGBOX_DIR|getAppDir|\/app\/|ABSPATH|WP_PLUGIN_DIR|WP_CONTENT_DIR|plugin_dir_path|getRootDirectory';

    /** What says that a path leads into the store's customization folder */
    protected const CUSTOMIZATION_MARKERS = 'getDirCustomization|KPATH_DIR_CUSTOMIZATION|CONFIGBOX_DIR_CUSTOMIZATION';

    /**
     * @param array<string, true> $componentVariables
     * @param array<string, true> $customizationVariables
     * @return string 'component', 'customization' or 'unknown' (a prefix the check cannot follow)
     */
    protected function whereThePathLeads(
        string $statement,
        string $text,
        string $path,
        string $file,
        string $customizationDir,
        array $componentVariables,
        array $customizationVariables
    ): string {
        // The framework's folder is the component's, whatever stands in front
        if (str_starts_with($path, 'external/kenedo/')) {
            return 'component';
        }

        if (preg_match('/' . self::CUSTOMIZATION_MARKERS . '/', $statement) === 1) {
            return 'customization';
        }

        if (preg_match('/' . self::COMPONENT_MARKERS . '/i', $statement) === 1) {
            return 'component';
        }

        // From this file's own folder: followed, with every `..` and every dirname()
        if (preg_match('/__DIR__|__FILE__/', $statement) === 1) {
            $base = dirname($file);
            $ups = preg_match('/dirname\s*\(\s*__DIR__\s*,\s*(\d+)\s*\)/', $statement, $levels) === 1
                ? (int) $levels[1]
                : substr_count($statement, 'dirname') - ((str_contains($statement, '__FILE__')) ? 1 : 0);
            for ($i = 0; $i < max(0, $ups); $i++) {
                $base = dirname($base);
            }
            $parts = explode('/', $base);
            foreach (explode('/', $text) as $part) {
                if ($part === '..') {
                    array_pop($parts);
                } elseif ($part !== '' && $part !== '.') {
                    $parts[] = $part;
                }
            }
            $target = implode('/', $parts);

            return (strncmp($target, $customizationDir . '/', strlen($customizationDir) + 1) === 0) ? 'customization' : 'component';
        }

        if (preg_match_all('/\$([A-Za-z_][A-Za-z0-9_]*)/', $statement, $variables) > 0) {
            foreach ($variables[1] as $variable) {
                if (isset($customizationVariables[$variable])) {
                    return 'customization';
                }
            }
            foreach ($variables[1] as $variable) {
                if (isset($componentVariables[$variable])) {
                    return 'component';
                }
            }
        }

        return 'unknown';
    }

    /**
     * @return array<string, true> The variables of a file that are given a path with one of the markers: `$dir = ...getComponentDir(...)`
     */
    protected function getPathVariables(string $source, string $markers): array
    {
        $variables = [];

        if (preg_match_all('/\$([A-Za-z_][A-Za-z0-9_]*)\s*=[^=;][^;]*(?:' . $markers . ')/i', $source, $matches) > 0) {
            foreach ($matches[1] as $variable) {
                $variables[$variable] = true;
            }
        }

        return $variables;
    }

    /**
     * @param array{0: string, 1: string} $removed The old name of the class and its file under src/ ('' when not known)
     * @return Finding
     */
    protected function corePathFinding(string $statement, string $path, array $removed, bool $sure, string $file, int $line): array
    {
        $class = ($removed[0] === '')
            ? 'Its class is under src/ and is found by its name'
            : $removed[0] . ' is found by its name' . (($removed[1] === '') ? '' : ' (the class is in ' . $removed[1] . ')');
        $recipe = ' (' . self::GUIDE . '#r-core-path)';

        if (preg_match('/\b(require|require_once|include|include_once)\b/i', $statement, $call) === 1) {
            $word = strtolower($call[1]);
            $happens = str_starts_with($word, 'require')
                ? 'PHP stops the request on this line: "' . $word . '(...): Failed to open stream: No such file or directory" and "Uncaught Error: Failed opening required"'
                : 'PHP warns on this line ("' . $word . '(...): Failed to open stream: No such file or directory") and goes on without the file';
            $message = $word . ' of ' . $path . ', a file of the component that is gone. ' . $happens . '. ' . $class . ': delete the line';
        } elseif (preg_match('/\b(is_file|file_exists|is_readable|is_writable|stream_resolve_include_path)\b/i', $statement, $call) === 1) {
            $message = strtolower($call[1]) . '() of ' . $path . ', a file of the component that is gone: the answer is false now. ' . $class
                . ': ask class_exists(\'' . (($removed[0] === '') ? '<the class>' : $removed[0]) . '\') instead';
        } elseif (preg_match('/\b(file_get_contents|file|fopen|readfile|filemtime|filesize|md5_file|sha1_file|hash_file|highlight_file|php_strip_whitespace|token_get_all|show_source|touch|copy)\s*\(/i', $statement, $call) === 1) {
            $message = strtolower($call[1]) . '() of ' . $path . ', a file of the component that is gone: PHP warns ("Failed to open stream: No such file or directory")'
                . ' and the answer is false. ' . $class . (($removed[1] === '') ? '' : '; its source is ' . $removed[1]);
        } else {
            return [
                'severity' => CompatibilityCheck::WARNING,
                'code' => 'path.core',
                'message' => 'The line names ' . $path . ', a file of the component that is gone. ' . $class . '. Whatever opens the path fails (require stops the'
                    . ' request with "Failed to open stream: No such file or directory"); the model, view and controller factories take the path and find the'
                    . ' class by its name. Take the path out' . $recipe,
                'file' => $file,
                'line' => $line,
            ];
        }

        return [
            'severity' => $sure ? CompatibilityCheck::ERROR : CompatibilityCheck::WARNING,
            'code' => 'path.core',
            'message' => $message . ($sure ? '' : '. (The check cannot follow where the path starts: this is an error if it starts in the component\'s folder)') . $recipe,
            'file' => $file,
            'line' => $line,
        ];
    }

    /**
     * The old files of the moved classes, as helpers/retired_files.txt lists them between its two marker lines
     * (build/retired-files.php writes that part), each with the old name of its class and the file the class is in.
     *
     * @param array<string, string> $aliases compat/map.php: old name in lower case => class
     * @param MovedClasses $moved compat/mvc-map.php: class => [kind, short name, side, old name]
     * @return array<string, array{0: string, 1: string}> path in lower case => [old name, file under src/]
     */
    public static function readRemovedPaths(string $componentDir, array $aliases, array $moved): array
    {
        $list = @file_get_contents(rtrim($componentDir, '/') . '/helpers/retired_files.txt');

        if ($list === false || preg_match('/^# BEGIN moved classes[^\n]*\n(.*?)^# END moved classes/ms', $list, $block) !== 1) {
            return [];
        }

        $byOldPath = [];
        foreach ($moved as $class => $row) {
            $old = ($row[0] === 'view') ? 'views/' . $row[1] . '/view.html.php' : $row[0] . 's/' . $row[1] . '.php';
            $byOldPath[$old] = [$row[3], (string) $class];
        }

        $fileOf = static fn (string $class): string => 'src/' . strtr(substr($class, strlen('Rovexo\\CbxCore\\')), '\\', '/') . '.php';
        $removed = [];

        foreach (explode("\n", $block[1]) as $line) {
            $path = trim($line);

            if ($path === '' || $path[0] === '#') {
                continue;
            }

            $name = '';
            $class = '';

            if (isset($byOldPath[$path])) {
                [$name, $class] = $byOldPath[$path];
            } elseif (preg_match('#^external/kenedo/(classes|helpers|properties)/([A-Za-z0-9_]+)\.php$#', $path, $match) === 1) {
                $guess = match ($match[1]) {
                    'classes' => $match[2],
                    'helpers' => 'Kenedo' . ucfirst($match[2]) . 'Helper',
                    default => 'KenedoProperty' . ucfirst($match[2]),
                };
                if (isset($aliases[strtolower($guess)])) {
                    $name = $guess;
                    $class = $aliases[strtolower($guess)];
                }
            }

            $removed[strtolower($path)] = [$name, ($class === '') ? '' : $fileOf($class)];
        }

        return $removed;
    }

    /**
     * `get_class()`, `get_parent_class()`, `static::class` or a reflection's name on one line with a text that is
     * the old name of a moved class, or the word a short name used to be cut at ("Model", "View", "Controller"):
     * the class's real name is the namespaced one now, and the comparison or the cut gives another answer. One note
     * per file.
     *
     * @return list<Finding>
     */
    protected function findNamesReadAsText(SourceIndex $custom): array
    {
        $oldNames = [];
        foreach ($this->moved as $row) {
            $oldNames[strtolower($row[3])] = true;
        }

        $findings = [];

        foreach (array_keys($custom->getReferences()) as $file) {
            $source = @file_get_contents($file);

            if ($source === false || preg_match('/get_class|get_parent_class|get_called_class|::class|getName\s*\(/', $source) !== 1) {
                continue;
            }

            $lines = [];
            foreach (explode("\n", $source) as $index => $text) {
                if (preg_match('/\b(get_class|get_parent_class|get_called_class)\s*\(|\b(static|self)::class|->getName\s*\(\s*\)/', $text) !== 1) {
                    continue;
                }
                if (preg_match_all('/[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]/', $text, $matches) < 1) {
                    continue;
                }
                foreach ($matches[1] as $literal) {
                    if (isset($oldNames[strtolower($literal)]) || in_array($literal, ['Model', 'View', 'Controller'], true)) {
                        $lines[] = $index + 1;
                        break;
                    }
                }
            }

            if ($lines !== []) {
                $findings[] = [
                    'severity' => CompatibilityCheck::NOTE,
                    'code' => 'name.text',
                    'message' => 'A class name is read as a text on line ' . implode(', ', array_slice($lines, 0, 6)) . ((count($lines) > 6) ? ', ...' : '')
                        . ': get_class() and reflection give the namespaced name of a moved class, so a comparison with its old name is false and a cut at'
                        . ' "Model", "View" or "Controller" gives another text. Use instanceof, or'
                        . ' \\Rovexo\\CbxCore\\Framework\\Compat\\NewNames::same() and Mvc\\ClassNames::slugOf() (' . self::GUIDE . '#r-framework-names)',
                    'file' => $file,
                    'line' => $lines[0],
                ];
            }
        }

        return $findings;
    }

    /**
     * @return string|null The folder's file for a class under `CbxCustom` at the path of a component class
     */
    protected function getStandInFile(string $customizationDir, string $class): ?string
    {
        $file = $customizationDir . '/src/' . strtr(substr($class, strlen('Rovexo\\CbxCore\\')), '\\', '/') . '.php';

        return is_file($file) ? $file : null;
    }

    /**
     * @return list<array{0: int, 1: string}> The statements of a source, without comments: [first line, text]
     */
    protected function getStatements(string $source): array
    {
        $statements = [];
        $text = '';
        $line = 0;

        foreach (\PhpToken::tokenize($source) as $token) {
            if ($token->is([T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_INLINE_HTML])) {
                continue;
            }
            if (trim($text) === '' && !$token->is(T_WHITESPACE)) {
                $line = $token->line;
            }
            if ($token->text === ';' || $token->text === '{' || $token->text === '}') {
                if (trim($text) !== '') {
                    $statements[] = [$line, $text];
                }
                $text = '';
                continue;
            }
            $text .= $token->is(T_WHITESPACE) ? ' ' : $token->text;
        }

        return $statements;
    }

    protected function relative(string $customizationDir, string $file): string
    {
        return (strncmp($file, $customizationDir . '/', strlen($customizationDir) + 1) === 0) ? substr($file, strlen($customizationDir) + 1) : $file;
    }
}
