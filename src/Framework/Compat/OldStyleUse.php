<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

use KLog;
use ReflectionClass;
use ReflectionFunction;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Database\TableNames;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * Says in the log where code that is not the component's still works the way it did before the namespaces
 * and the renamed tables. All of it keeps working; the log is how a store finds what it has left to turn.
 *
 * FIVE KINDS OF USE are noted:
 *
 * 1. A statement with an old table name (`TABLE_NAME`): the database class from before the interfaces tells
 *    noteStatement() each statement in which it translated an old name to a new one. The component's own code
 *    writes the new names, so such a statement is a store's. The database class tells nothing while update
 *    scripts run (it asks UpdateProgress, so that this class is made without the database and can note a
 *    class in a process that has none). Nothing is noted for the code that keeps old names on purpose
 *    (KEPT_ON_PURPOSE, ENGINE_CLASSES).
 * 2. A class asked for by a name from before the namespaces (`CLASS_NAME`): the autoloader tells
 *    noteClassName() each such name the first time it is asked for in the process, and it is noted when the
 *    file that asked is in the store's customization folder. A name whose class is loaded already is an alias
 *    that PHP answers without asking anybody: such a use is never seen here. Nor is a name handed to a
 *    factory (`KenedoModel::getModel('ConfigboxModelProduct')`): the component asks for the class there, as
 *    its own code does in many places. The old static classes are no aliases and are never seen; the
 *    customization check lists their uses (`name.old`).
 * 3. A controller, model or view class file of the old kind loaded from the customization folder
 *    (`CLASS_FILE`): the factories and the old class loader tell noteClassFile().
 * 4. A model asked for by its name with the prefix Admin (`ConfigboxModelAdminquestions`), which the models
 *    lost in CBX 4 (`MODEL_NAME`): the factory serves the model of today and tells noteModelName(). Whoever
 *    asks is noted, the host's own code too (a store's plugin or module), but not the update scripts.
 * 5. A file in `model_property_customization/` that goes by a model's name of before (`PROPERTY_FILE`): the
 *    model tells notePropertyFile().
 *
 * WHERE IT GOES. One line per use in `configbox_deprecated.log` (the channel `deprecated` of KLog), which
 * names what was used, the file and line and what to write now. The same place (kind, what, file, line) is
 * written once a day at most: what was written today is kept in a small file beside the logs (MEMORY_FILE),
 * one short hash per line under the day. Not in the cache: a statement is noted while it is being sent, and
 * the cache reads its own keys from the database; it is also emptied by every save in the back office.
 *
 * WHEN. Nothing is written while a statement is on its way or a class is being loaded. A use is kept for
 * the request (getSeen()), and the lines are written at the end of the request (Kernel::atEndOfRequest()).
 * The log itself may read a setting on its first line, and a statement in the middle of another one is what
 * the database class from before the interfaces cannot take.
 *
 * NEVER IN THE WAY. A failure to find the place, to remember or to write is swallowed. When today's file
 * cannot be written, no line is written either: a line with every request is worse than none. getSeen()
 * still has the use.
 *
 * A store replaces this class with `CbxCustom\Framework\Compat\OldStyleUse`: other folders that count as the
 * store's (getStoreFolders()), another text (getLine()), another place for the lines (writeLine()), other code
 * that is left out (the constants, which are read with `static::`).
 *
 * @phpstan-type SeenUse array{kind: string, what: string, instead: string, file: string, line: int, guide: string, logged: bool}
 */
class OldStyleUse
{
    /** A statement named a table by its old name */
    public const TABLE_NAME = 'table name';

    /** A class was asked for by its name from before the namespaces */
    public const CLASS_NAME = 'class name';

    /** A controller, model or view class file of the old kind was loaded from the customization folder */
    public const CLASS_FILE = 'class file';

    /** A model was asked for by its name with the prefix Admin */
    public const MODEL_NAME = 'model name';

    /** A file of model_property_customization/ goes by a model's name of before */
    public const PROPERTY_FILE = 'property file';

    /** In the log folder: the day, and under it one hash per place that was written that day */
    protected const MEMORY_FILE = 'cbx_old_style_use_seen.txt';

    /** The guide a line points to, as it is in the component's folder */
    protected const GUIDE = 'docs/customization/cbx_upgrade_to_services.md';

    /** The sections of the guide: own SQL, the lookup of an old name, a class of the store's own, a class in the place of the component's */
    protected const SECTION_SQL = 'r-sql';
    protected const SECTION_NAME = 'look-up-an-old-name';
    protected const SECTION_OWN_CLASS = 'r-mvc-new';
    protected const SECTION_REPLACED_CLASS = 'r-mvc-override';
    protected const SECTION_PROPERTIES = 'r-model-properties';

    /**
     * Files of the component a statement only passes through, relative to the component's folder: the first
     * file of the call that is not one of them is the one that sent the statement.
     */
    protected const DATABASE_LAYER = [
        'external/kenedo/classes/KenedoDatabase.php',
        'external/kenedo/platforms/magento2/database.php',
        'external/kenedo/platforms/wordpress/database.php',
        'src/Framework/Database/',
    ];

    /**
     * Code of the component that names old tables on purpose, relative to the component's folder: what
     * build/table-names-sweep-rules.php leaves to the translation. A statement from there is not a store's.
     */
    protected const KEPT_ON_PURPOSE = [
        'helpers/updates/',
        'helpers/encoded/',
        'src/Framework/Updates/TableRename',
        'src/Framework/Updates/SystemVariablesTable.php',
        'src/Customization/Check/WrittenPrefixes.php',
        'src/Customization/Check/TableNameComparisons.php',
        'build/',
    ];

    /**
     * The classes of the encoded engine. Its files are in `helpers/encoded/` on a store and somewhere else
     * on a development site, so its statements are known by the class that sends them.
     */
    protected const ENGINE_CLASSES = [
        'configboxruleshelper' => true,
        'configboxcalculation' => true,
        'configboxaddonhelper' => true,
        'configboxconfiguratorhelper' => true,
    ];

    /** How many steps of the call are looked at for the file that sent a statement: first, and when that was not enough */
    protected const TRACE_DEPTHS = [10, 40];

    protected const STORE = 'store';
    protected const HOST = 'host';
    protected const CORE = 'core';
    protected const LAYER = 'layer';
    protected const KEPT = 'kept';

    /** @var array<string, SeenUse> What was seen in this request, by kind, what, file and line */
    protected array $seen = [];

    /** Whether the writing is queued for the end of this request */
    protected bool $queued = false;

    /** While the lines are written: nothing is noted, whatever the writing itself does */
    protected bool $writing = false;

    /** @var list<string>|null The store's folders, each with a slash at its end; null until asked */
    protected ?array $storeFolders = null;

    /** @var list<string>|null The component's folders, each with a slash at its end; null until asked */
    protected ?array $componentFolders = null;

    /** @var array<string, string> File => STORE, HOST, CORE, LAYER or KEPT */
    protected array $fileKinds = [];

    public function __construct(protected Paths $paths, protected Kernel $kernel)
    {
    }

    /**
     * A statement in which an old table name was translated to the new one, on a database with the new names.
     * Called while the statement is on its way: it looks at the call and at the statement and asks nothing
     * of the database. Whoever calls leaves out the statements of update scripts, which were written with
     * the old names and keep them (KenedoDatabase::nameTablesAsTheDatabaseDoes() does).
     *
     * @param string $sql The statement as it was written
     * @param string $prefix The installation's table prefix
     * @param TableNames $names What translated it
     */
    public function noteStatement(string $sql, string $prefix, TableNames $names): void
    {
        if ($this->writing) {
            return;
        }

        try {
            $place = $this->getStatementPlace();

            if ($place === null) {
                return;
            }

            $pairs = $names->getOldNamesIn($sql, $prefix);

            if ($pairs === []) {
                return;
            }

            \ksort($pairs);

            $this->note(self::TABLE_NAME, '#__' . \implode(', #__', \array_keys($pairs)), '#__' . \implode(', #__', $pairs), $place[0], $place[1], static::SECTION_SQL);
        } catch (Throwable) {
            // Never in the way of a statement
        }
    }

    /**
     * A class was asked for by a name from before the namespaces, for the first time in this process (later
     * the name is an alias PHP knows). Noted when the file that asked is the store's.
     *
     * @param string $oldName The name as it was asked for
     * @param string $class The class it is an alias of
     */
    public function noteClassName(string $oldName, string $class): void
    {
        if ($this->writing) {
            return;
        }

        try {
            if ($this->getStoreFolders() === []) {
                return;
            }

            $place = $this->getAskPlace(\debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 8));

            if ($place !== null) {
                $this->note(self::CLASS_NAME, $oldName, $class, $place[0], $place[1], static::SECTION_NAME);
            }
        } catch (Throwable) {
            // Never in the way of loading a class
        }
    }

    /**
     * A class file found by the rule from before the namespaces was loaded (`controllers/<short name>.php`,
     * `models/<short name>.php`, `views/<short name>/view.html.php`). Noted when it is in the store's
     * customization folder; the component's own are not.
     *
     * @param string $kind controller, model or view
     * @param string $file The file that was loaded
     * @param string $class The class it was loaded for
     */
    public function noteClassFile(string $kind, string $file, string $class = ''): void
    {
        if ($this->writing) {
            return;
        }

        try {
            if ($file === '' || $this->getFileKind($file) !== self::STORE) {
                return;
            }

            $what = $kind . ' class' . (($class !== '') ? ' ' . $class : '');

            // A file with the short name of a class of the component stands in for that class
            $replaced = Autoloader::getMap()['aliases'][\strtolower($class)] ?? null;

            if ($replaced !== null) {
                $instead = 'the class ' . Autoloader::CUSTOM_PREFIX . \substr($replaced, \strlen(Autoloader::CORE_PREFIX))
                    . ' in src/ of the customization folder, which extends ' . $replaced;
            } else {
                $instead = 'a class under ' . Autoloader::CUSTOM_PREFIX . ' in src/<Area>/' . \ucfirst($kind) . 's/ of the customization folder';
            }

            $this->note(
                self::CLASS_FILE,
                $what,
                $instead,
                $file,
                $this->getDeclarationLine($class, $file),
                ($replaced !== null) ? static::SECTION_REPLACED_CLASS : static::SECTION_OWN_CLASS
            );
        } catch (Throwable) {
            // Never in the way of loading a class
        }
    }

    /**
     * A model was asked for by its name with the prefix Admin, and the factory serves the model of today.
     *
     * @param string $oldName The name as it was asked for
     * @param string $served The model's name without the prefix
     */
    public function noteModelName(string $oldName, string $served): void
    {
        if ($this->writing) {
            return;
        }

        try {
            $place = $this->getModelAskPlace(\debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 8));

            if ($place !== null) {
                $class = Autoloader::getMap()['aliases'][\strtolower($served)] ?? $served;

                // The component asks with a name it was handed, mostly by a property definition
                if ($this->getFileKind($place[0]) === self::CORE) {
                    $class .= ' (the name was handed to the component: look for it in model_property_customization/ and in the classes of the store, as modelClass for instance)';
                }

                $this->note(self::MODEL_NAME, $oldName, $class, $place[0], $place[1], static::SECTION_NAME);
            }
        } catch (Throwable) {
            // Never in the way of a model
        }
    }

    /**
     * A file of model_property_customization/ was read that goes by a model's name of before.
     *
     * @param string $file The file that was read
     * @param string $function The function it declares
     * @param string $ownBase The name the file and the function go by today
     * @param bool $isAdapted Whether the file was written for a model that was renamed or merged since: its
     *                        definitions are adapted when they are read, which ends with the new file name
     */
    public function notePropertyFile(string $file, string $function, string $ownBase, bool $isAdapted): void
    {
        if ($this->writing) {
            return;
        }

        try {
            $instead = 'the file ' . $ownBase . '.php with the function customPropertyDefinitions' . \ucfirst($ownBase) . '()'
                . ($isAdapted ? ' (the definitions are adapted to the model of today only under the old file name: compare them when you move them)' : '');
            $line = \function_exists($function) ? (int) (new ReflectionFunction($function))->getStartLine() : 1;

            $this->note(self::PROPERTY_FILE, 'model_property_customization/' . \basename($file), $instead, $file, $line, static::SECTION_PROPERTIES);
        } catch (Throwable) {
            // Never in the way of a model
        }
    }

    /**
     * What was seen in this request, in the order it was seen: each place once, whether a line was written
     * for it or not (the place may have been written earlier today, or the request is not over yet).
     *
     * @return list<SeenUse>
     */
    public function getSeen(): array
    {
        return \array_values($this->seen);
    }

    /**
     * Writes a line for each place seen in this request that has none yet today. The kernel calls it at the
     * end of the request; calling it earlier writes what was seen so far.
     */
    public function write(): void
    {
        $this->queued = false;

        if ($this->writing) {
            return;
        }

        $this->writing = true;

        try {
            $written = null;

            foreach ($this->seen as $key => $use) {
                if ($use['logged']) {
                    continue;
                }

                $written ??= $this->readMemory();
                $hash = \substr(\md5($key), 0, 16);

                if (isset($written[$hash]) || !$this->remember($hash, $written === [])) {
                    continue;
                }

                $written[$hash] = true;
                $this->writeLine($this->getLine($use));
                $this->seen[$key]['logged'] = true;
            }
        } catch (Throwable) {
            // The log folder cannot be written, or the log itself failed: the request goes on
        } finally {
            $this->writing = false;
        }
    }

    /**
     * Keeps a use for the request and queues the writing, once.
     */
    protected function note(string $kind, string $what, string $instead, string $file, int $line, string $guide): void
    {
        $key = $kind . '|' . $what . '|' . $file . '|' . $line;

        if (isset($this->seen[$key])) {
            return;
        }

        $this->seen[$key] = ['kind' => $kind, 'what' => $what, 'instead' => $instead, 'file' => $file, 'line' => $line, 'guide' => static::GUIDE . '#' . $guide, 'logged' => false];

        // Without a log folder nothing can be written: the use is kept for whoever asks
        if (!$this->queued && $this->getLogFolder() !== '') {
            $this->queued = true;
            $this->kernel->atEndOfRequest([$this, 'write'], 'old-style use log');
        }
    }

    /**
     * @param SeenUse $use
     * @return string The line for the log, without what KLog puts in front of it
     */
    protected function getLine(array $use): string
    {
        $what = match ($use['kind']) {
            self::TABLE_NAME => 'table name ' . $use['what'] . ' in a statement',
            self::CLASS_NAME => 'class name ' . $use['what'],
            self::MODEL_NAME => 'model name ' . $use['what'],
            self::PROPERTY_FILE => 'file name ' . $use['what'],
            default => $use['what'] . ' from a class file of the old kind',
        };

        return 'Old style: ' . $what . ', at ' . $use['file'] . ', line ' . $use['line'] . '. Now: ' . $use['instead']
            . '. It keeps working. Guide: ' . $use['guide'];
    }

    /**
     * Hands a line to the log. The channel `deprecated` is `configbox_deprecated.log`.
     */
    protected function writeLine(string $line): void
    {
        KLog::log($line, 'deprecated');
    }

    /**
     * @return string The day the memory is kept for; a place is written again on another day
     */
    protected function getDay(): string
    {
        return \gmdate('Y-m-d');
    }

    /**
     * @return string The folder of the component's log files, where KLog writes; '' when the host names none
     */
    protected function getLogFolder(): string
    {
        $folder = \rtrim($this->paths->getLogPath(), '/\\');

        return ($folder === '') ? '' : $folder . '/configbox';
    }

    /**
     * @return array<string, true> The hashes of the places that were written today; empty on a new day, when
     *                             the file is not there and when it cannot be read
     */
    protected function readMemory(): array
    {
        $file = $this->getLogFolder() . '/' . static::MEMORY_FILE;

        if (!\is_file($file) || !\is_readable($file)) {
            return [];
        }

        $lines = \file($file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES);

        if ($lines === false || ($lines[0] ?? '') !== $this->getDay()) {
            return [];
        }

        unset($lines[0]);

        return \array_fill_keys($lines, true);
    }

    /**
     * Keeps a place as written today.
     *
     * @param bool $startsTheDay Whether nothing is kept for today yet: the file is begun anew, with the day
     * @return bool False when it could not be kept; no line is written then
     */
    protected function remember(string $hash, bool $startsTheDay): bool
    {
        $folder = $this->getLogFolder();

        if ($folder === '') {
            return false;
        }

        if (!\is_dir($folder)) {
            $parent = \dirname($folder);

            if (!\is_dir($parent) || !\is_writable($parent) || !\mkdir($folder, 0777, true)) {
                return false;
            }
        }

        $file = $folder . '/' . static::MEMORY_FILE;

        if (!\is_writable(\is_file($file) ? $file : $folder)) {
            return false;
        }

        return $startsTheDay
            ? \file_put_contents($file, $this->getDay() . "\n" . $hash . "\n", \LOCK_EX) !== false
            : \file_put_contents($file, $hash . "\n", \FILE_APPEND | \LOCK_EX) !== false;
    }

    /**
     * The file and line a statement with an old name came from.
     *
     * The file that sent it decides: a file of the store or of the host (a plugin, a script) is the place. A
     * file of the component sends an old name only when it was handed one (a table name as an argument, a
     * model's table): then the nearest file of the store further out in the call is the place, and the
     * component's file when there is none. Code that keeps old names on purpose has no place.
     *
     * @return array{0: string, 1: int}|null Null for a statement that is not noted
     */
    protected function getStatementPlace(): ?array
    {
        $place = null;

        foreach (static::TRACE_DEPTHS as $depth) {
            $frames = \debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, $depth);
            [$place, $isSettled] = $this->findSender($frames, \count($frames) < $depth);

            if ($isSettled) {
                break;
            }
        }

        return $place;
    }

    /**
     * @param list<array{file?: string, line?: int, class?: string, function?: string}> $frames The call, innermost first
     * @param bool $isWhole Whether the frames are the whole call
     * @return array{0: array{0: string, 1: int}|null, 1: bool} The place, and whether more frames could change it
     */
    protected function findSender(array $frames, bool $isWhole): array
    {
        $sender = null;

        foreach ($frames as $index => $frame) {
            $file = $frame['file'] ?? '';

            if ($file === '') {
                continue;
            }

            // The class whose method this step is in says what the file cannot: the next step names it
            if (!isset($frames[$index + 1]) && !$isWhole) {
                return [$sender, false];
            }

            $kind = $this->getFileKind($file);
            $inside = $frames[$index + 1]['class'] ?? '';

            // On its way: the database's own steps, and this class's (a store's class in its place among them)
            if ($sender === null && ($kind === self::LAYER || ($inside !== '' && \is_a($inside, self::class, true)))) {
                continue;
            }

            if ($kind === self::KEPT || isset(static::ENGINE_CLASSES[\strtolower($inside)])) {
                return [null, true];
            }

            if ($sender === null) {
                $sender = [$file, $frame['line'] ?? 0];

                if ($kind !== self::CORE) {
                    return [$sender, true];
                }
            } elseif ($kind === self::STORE) {
                return [[$file, $frame['line'] ?? 0], true];
            }
        }

        return [$sender, $isWhole];
    }

    /**
     * The file and line that asked for an old class name: the step of the call that reached the autoloader.
     * PHP's own functions (`class_exists()`, `is_a()`) have no file; the step that called them has.
     *
     * @param list<array{file?: string, line?: int, class?: string, function?: string}> $frames The call, innermost first
     * @return array{0: string, 1: int}|null Null when it was not a file of the store
     */
    protected function getAskPlace(array $frames): ?array
    {
        $isAtLoader = false;

        foreach ($frames as $frame) {
            $isAtLoader = $isAtLoader || (($frame['class'] ?? '') === Autoloader::class && ($frame['function'] ?? '') === 'load');

            if (!$isAtLoader || !isset($frame['file'])) {
                continue;
            }

            return ($this->getFileKind($frame['file']) === self::STORE) ? [$frame['file'], $frame['line'] ?? 0] : null;
        }

        return null;
    }

    /**
     * The file and line that asked the factory for a model.
     *
     * @param list<array{file?: string, line?: int, class?: string, function?: string}> $frames The call, innermost first
     * @return array{0: string, 1: int}|null Null for code that keeps old names on purpose, and when the call does not say
     */
    protected function getModelAskPlace(array $frames): ?array
    {
        foreach ($frames as $index => $frame) {
            if (($frame['function'] ?? '') !== 'getModel' || !isset($frame['file'])) {
                continue;
            }

            $inside = $frames[$index + 1]['class'] ?? '';

            if (isset(static::ENGINE_CLASSES[\strtolower($inside)]) || $this->getFileKind($frame['file']) === self::KEPT) {
                return null;
            }

            return [$frame['file'], $frame['line'] ?? 0];
        }

        return null;
    }

    /**
     * @return int The line a class is declared at in its file; 1 when the file declares no class of that name
     */
    protected function getDeclarationLine(string $class, string $file): int
    {
        if ($class === '' || !\class_exists($class, false)) {
            return 1;
        }

        $reflection = new ReflectionClass($class);
        $line = $reflection->getStartLine();

        return ($line !== false && $reflection->getFileName() === $file) ? $line : 1;
    }

    /**
     * @return string STORE for a file in the store's folders, LAYER, KEPT or CORE for one of the component, HOST
     *                for any other
     */
    protected function getFileKind(string $file): string
    {
        return $this->fileKinds[$file] ??= $this->findFileKind(\strtr($file, '\\', '/'));
    }

    protected function findFileKind(string $file): string
    {
        // First: on some hosts the customization folder is inside the component's
        foreach ($this->getStoreFolders() as $folder) {
            if (\str_starts_with($file, $folder)) {
                return self::STORE;
            }
        }

        foreach ($this->getComponentFolders() as $folder) {
            if (!\str_starts_with($file, $folder)) {
                continue;
            }

            $relative = \substr($file, \strlen($folder));

            foreach (static::DATABASE_LAYER as $path) {
                if (\str_starts_with($relative, $path)) {
                    return self::LAYER;
                }
            }

            foreach (static::KEPT_ON_PURPOSE as $path) {
                if (\str_starts_with($relative, $path)) {
                    return self::KEPT;
                }
            }

            return self::CORE;
        }

        return self::HOST;
    }

    /**
     * @return list<string> The folders whose files are the store's: the customization folder, and where it
     *                      was before on a host that moved it. Each as the host names it and as PHP resolves it
     *                      (a call names a file by its resolved path), with a slash at its end.
     */
    protected function getStoreFolders(): array
    {
        return $this->storeFolders ??= static::withResolved([$this->paths->getDirCustomization(), $this->paths->getOldDirCustomization()]);
    }

    /**
     * @return list<string> The component's folder, as the host names it and where this file is
     */
    protected function getComponentFolders(): array
    {
        return $this->componentFolders ??= static::withResolved([\dirname(__DIR__, 3), $this->paths->getComponentDir()]);
    }

    /**
     * @param list<string> $folders
     * @return list<string> Each folder that is there: as it is named, and as it resolves when that is another path
     */
    protected static function withResolved(array $folders): array
    {
        $all = [];

        foreach ($folders as $folder) {
            $folder = \rtrim(\strtr($folder, '\\', '/'), '/');

            if ($folder === '') {
                continue;
            }

            $resolved = \realpath($folder);

            // A folder that is not there holds no file
            if ($resolved === false) {
                continue;
            }

            $all[$folder . '/'] = true;
            $all[\rtrim(\strtr($resolved, '\\', '/'), '/') . '/'] = true;
        }

        return \array_keys($all);
    }
}
