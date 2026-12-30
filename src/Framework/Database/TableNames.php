<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database;

use KLog;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Throwable;

/**
 * The tables that get a new name (`configbox_products` becomes `cbx_products`), and the translation of a
 * statement between the two generations of names.
 *
 * THE LIST is `compat/table-names.php`: old name => new name, without the installation's prefix. It is a fixed
 * list, not a pattern: stores have tables of their own under `configbox_external_...`, and a name that is not in
 * the list is never touched. A store adds its own tables in `<customization>/database/table_names.php` (a file
 * that returns old name => new name); a pair that uses a name of the component's list is left out.
 *
 * THE TRANSLATION goes towards what the database has. On a database with the new names a statement that says
 * `#__configbox_products` is sent as `#__cbx_products`; on one with the old names `#__cbx_products` is sent as
 * `#__configbox_products`. So code and the database need not change in the same moment, and a store's own SQL
 * with the old names goes on working. The database class from before the interfaces sends every statement
 * through inStatement().
 *
 * What is translated in a statement:
 * - a name after the placeholder, `#__configbox_products`, wherever it stands - also between quotes, where the
 *   placeholder is replaced as well. That is what lets `tableExists('#__configbox_products')` answer for the
 *   table under the name it has
 * - a name after the prefix written out, `cbx_configbox_products` (not with an empty prefix): outside quoted
 *   texts and comments, and a quoted text that is this one name and nothing else (a lookup in
 *   `information_schema`, `SHOW TABLES LIKE`)
 * - the name of a foreign key the database made itself, `<table>_ibfk_<n>`: those follow a renamed table
 *
 * What is not: a name without placeholder and prefix, a longer name that begins like a listed one
 * (`configbox_products_backup`), a name that is part of a longer text, a pattern for a whole family
 * (`LIKE '#__configbox_%'`), a value that is bound to a placeholder, a foreign key or index that was given a
 * name of its own.
 *
 * WHICH GENERATION the database has is asked once per request, with the first statement that names a table of
 * either: whether the table of the system variables is there under its new name. forget() makes it ask again
 * (the update script that renames the tables calls it).
 *
 * The cache and everything else that keeps table names as keys go on with the old names, whatever a statement
 * says and whatever the database has: inOldNames().
 */
class TableNames
{
    /** The table whose new name says that the database has the new names */
    protected const MARKER = 'configbox_system_vars';

    /** What a name consists of, as a character class */
    protected const NAME = 'A-Za-z0-9_$';

    /** @var array<string, string>|null Old name => new name */
    protected ?array $toNew = null;

    /** @var array<string, string>|null New name => old name */
    protected ?array $toOld = null;

    protected ?bool $renamed = null;

    /** Whether the table of the system variables is there, under either name; null until the database was asked */
    protected ?bool $systemVariablesThere = null;

    /** @var array<string, array{0?: array{needles: list<string>, placeholder: string, written: string}, 1?: array{needles: list<string>, placeholder: string, written: string}}> By prefix and direction (1: to the new names) */
    protected array $plans = [];

    /** @var array{0: string, 1: string, 2: string}|null The last statement put into old names: as written, the prefix, the result */
    protected ?array $lastInOldNames = null;

    /** @var array<string, string>|null While getOldNamesIn() reads a statement: the names it translates, old name => new name */
    protected ?array $translated = null;

    public function __construct(protected TableGeneration $generation, protected Paths $paths)
    {
    }

    /**
     * @return array<string, string> Old name => new name, without the prefix: the component's tables and the
     *                               ones the store added
     */
    public function getPairs(): array
    {
        if ($this->toNew === null) {
            $this->toNew = $this->readPairs();
            $this->toOld = \array_flip($this->toNew);
        }

        return $this->toNew;
    }

    /**
     * @param string $name A table name: `configbox_products`, `#__configbox_products`, or with the prefix
     *                     written out when the prefix is given
     * @param string $prefix The installation's prefix, for a name that has it written out
     * @return string The new name in the same form; the name as it is when it is not an old name of the list
     */
    public function toNew(string $name, string $prefix = ''): string
    {
        return $this->translateName($name, $prefix, true);
    }

    /**
     * @param string $name As for toNew()
     * @return string The old name in the same form; the name as it is when it is not a new name of the list
     */
    public function toOld(string $name, string $prefix = ''): string
    {
        return $this->translateName($name, $prefix, false);
    }

    /**
     * @param string $name As for toNew(): either generation's name
     * @return string The name the database has the table under
     */
    public function inUse(string $name, string $prefix = ''): string
    {
        return $this->translateName($name, $prefix, $this->isRenamed());
    }

    /**
     * @return bool Whether the database has the new names
     */
    public function isRenamed(): bool
    {
        if ($this->renamed === null) {
            [$old, $new] = $this->getSystemVariablesNames();

            // The usual answer, at a tenth of the price of a look into information_schema
            if ($this->generation->canRead('#__' . $new)) {
                $this->systemVariablesThere = true;

                return $this->renamed = true;
            }

            $present = $this->generation->getPresent(['#__' . $new, '#__' . $old]);

            $this->renamed = \in_array('#__' . $new, $present, true);
            $this->systemVariablesThere = $present !== [];
        }

        return $this->renamed;
    }

    /**
     * Whether the table of the system variables is there under either of its names. The same look into the
     * database that says which generation it has, so the check at the start of every request
     * (`SystemVariablesTable::ensure()`) costs no statement of its own.
     */
    public function hasSystemVariablesTable(): bool
    {
        $this->isRenamed();

        return $this->systemVariablesThere === true;
    }

    /**
     * @return array{0: string, 1: string} The table of the system variables, without the prefix: its old name and
     *                                     its new one. The new name being there is what says "this database has
     *                                     the new names"; after the rename a small table under the old name stays
     *                                     for releases from before it (`Framework\Updates\TableRename`)
     */
    public function getSystemVariablesNames(): array
    {
        $this->getPairs();

        return [self::MARKER, $this->toNew[self::MARKER] ?? 'cbx_system_vars'];
    }

    /**
     * Forgets which generation of names the database has: the next statement asks again. For the code that
     * renames the tables, and for a host that goes on to another database.
     */
    public function forget(): void
    {
        $this->renamed = null;
        $this->systemVariablesThere = null;
        $this->lastInOldNames = null;
    }

    /**
     * Asks again which generation of names the database has: another process may have renamed the tables since
     * this one asked. The database class calls it when a table is not there under the name it was sent with, and
     * sends the statement once more when the answer is yes.
     *
     * @return bool Whether the names are others than before; false also when nothing was asked before, and when
     *              the database has the marker table under neither name (what was known stays then)
     */
    public function hasChanged(): bool
    {
        if ($this->renamed === null) {
            return false;
        }

        $renamed = $this->renamed;
        $systemVariablesThere = $this->systemVariablesThere;
        $this->forget();

        if (!$this->hasSystemVariablesTable()) {
            $this->renamed = $renamed;
            $this->systemVariablesThere = $systemVariablesThere;

            return false;
        }

        return $this->isRenamed() !== $renamed;
    }

    /**
     * @param string $sql A statement, with `#__` or the prefix itself before table names
     * @param string $prefix The installation's prefix
     * @return string The statement with the names the database has
     */
    public function inStatement(string $sql, string $prefix): string
    {
        // Nothing is asked of the database for a statement that names no table of either generation
        if ($this->renamed === null && !$this->namesAFamily($sql, $prefix, true) && !$this->namesAFamily($sql, $prefix, false)) {
            return $sql;
        }

        return $this->isRenamed() ? $this->rewrite($sql, $prefix, true) : $this->inOldNames($sql, $prefix);
    }

    /**
     * @param string $sql As for inStatement()
     * @return string The statement with the old names, whatever the database has: what the cache reads its
     *                tables from
     */
    public function inOldNames(string $sql, string $prefix): string
    {
        // The database class asks twice per statement on a database with the old names: once for the cache, once to send it
        if ($this->lastInOldNames !== null && $this->lastInOldNames[0] === $sql && $this->lastInOldNames[1] === $prefix) {
            return $this->lastInOldNames[2];
        }

        $inOldNames = $this->rewrite($sql, $prefix, false);
        $this->lastInOldNames = [$sql, $prefix, $inOldNames];

        return $inOldNames;
    }

    /**
     * The old names a statement carries, as inStatement() translates them on a database with the new names. Not
     * part of sending a statement: asked afterwards, for a statement that came back changed
     * (`Framework\Compat\OldStyleUse` writes such a statement of a store to the log).
     *
     * @param string $sql As for inStatement()
     * @return array<string, string> Old name => new name, without the prefix; for a foreign key the database named
     *                               itself, its table
     */
    public function getOldNamesIn(string $sql, string $prefix): array
    {
        $this->translated = [];

        try {
            $this->rewrite($sql, $prefix, true);

            return $this->translated ?? [];
        } finally {
            $this->translated = null;
        }
    }

    protected function translateName(string $name, string $prefix, bool $toNew): string
    {
        $this->getPairs();
        $map = ($toNew ? $this->toNew : $this->toOld) ?? [];

        foreach (['#__', $prefix, ''] as $lead) {
            if ($lead !== '' && \strncasecmp($name, $lead, \strlen($lead)) !== 0) {
                continue;
            }

            $translated = $map[\strtolower(\substr($name, \strlen($lead)))] ?? null;

            if ($translated !== null) {
                return \substr($name, 0, \strlen($lead)) . $translated;
            }
        }

        return $name;
    }

    protected function namesAFamily(string $sql, string $prefix, bool $toNew): bool
    {
        foreach ($this->getPlan($prefix, $toNew)['needles'] as $needle) {
            if (\stripos($sql, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    protected function rewrite(string $sql, string $prefix, bool $toNew): string
    {
        $plan = $this->getPlan($prefix, $toNew);
        $placeholder = false;
        $written = false;

        foreach ($plan['needles'] as $needle) {
            if (\stripos($sql, $needle) !== false) {
                if ($needle[0] === '#') {
                    $placeholder = true;
                } else {
                    $written = true;
                }
            }
        }

        if (!$placeholder && !$written) {
            return $sql;
        }

        $map = ($toNew ? $this->toNew : $this->toOld) ?? [];

        if ($placeholder) {
            $sql = \preg_replace_callback(
                $plan['placeholder'],
                fn (array $match): string => '#__' . ($this->lookUp($match[1], $map) ?? $match[1]),
                $sql
            ) ?? $sql;
        }

        if (!$written) {
            return $sql;
        }

        $lead = \strlen($prefix);
        $replace = function (array $match) use ($map, $lead): string {
            if (isset($match[3])) {
                // A name where names stand
                $name = $this->lookUp($match[3], $map);

                return ($name === null) ? $match[0] : \substr($match[0], 0, $lead) . $name;
            }

            if (($match[2] ?? '') !== '') {
                // A quoted text that is one table name and nothing else
                $name = $this->lookUp($match[2], $map);

                return ($name === null) ? $match[0] : $match[1] . \substr($match[0], 1, $lead) . $name . $match[1];
            }

            // A quoted text or a comment: left as it is
            return $match[0];
        };

        // A statement the pattern gives up on (a text of many megabytes on a host with a small limit) is sent as it was written
        return \preg_replace_callback($plan['written'], $replace, $sql) ?? $sql;
    }

    /**
     * @param array<string, string> $map
     * @return string|null The other generation's name; null for a name that is not in the list
     */
    protected function lookUp(string $name, array $map): ?string
    {
        $name = \strtolower($name);

        if (isset($map[$name])) {
            if ($this->translated !== null) {
                $this->translated[$name] = $map[$name];
            }

            return $map[$name];
        }

        // The foreign keys the database named itself follow the table: <table>_ibfk_<n>
        if (\str_contains($name, '_ibfk_') && \preg_match('/^(.+)(_ibfk_\d+)$/', $name, $parts) === 1 && isset($map[$parts[1]])) {
            if ($this->translated !== null) {
                $this->translated[$parts[1]] = $map[$parts[1]];
            }

            return $map[$parts[1]] . $parts[2];
        }

        return null;
    }

    /**
     * What to look for in a statement, for one prefix and one direction.
     *
     * @return array{needles: list<string>, placeholder: string, written: string}
     */
    protected function getPlan(string $prefix, bool $toNew): array
    {
        $direction = $toNew ? 1 : 0;

        if (isset($this->plans[$prefix][$direction])) {
            return $this->plans[$prefix][$direction];
        }

        $this->getPairs();

        // The first words of the names to translate, with their underscore: 'configbox_', 'cbcheckout_' one way, 'cbx_' the other
        $heads = [];

        foreach (\array_keys(($toNew ? $this->toNew : $this->toOld) ?? []) as $name) {
            $heads[\substr($name, 0, (int) \strpos($name . '_', '_') + 1)] = true;
        }

        $heads = \array_keys($heads);
        $needles = [];

        foreach ($heads as $head) {
            $needles[] = '#__' . $head;
        }

        if ($prefix !== '') {
            foreach ($heads as $head) {
                $needles[] = $prefix . $head;
            }
        }

        $family = '(?:' . \implode('|', \array_map(static fn (string $head): string => \preg_quote($head, '~'), $heads)) . ')';
        $name = '(' . $family . '[' . self::NAME . ']*)';
        $quotedPrefix = \preg_quote($prefix, '~');

        $plan = [
            'needles' => $needles,
            'placeholder' => '~#__' . $name . '~i',
            'written' => '~([\'"])' . $quotedPrefix . $name . '\1'
                . '|\'(?:[^\'\\\\]++|\\\\.|\'\')*+\''
                . '|"(?:[^"\\\\]++|\\\\.|"")*+"'
                . '|--[ \t][^\n]*+'
                . '|/\*(?:[^*]++|\*(?!/))*+\*/'
                . '|(?<![' . self::NAME . '#])' . $quotedPrefix . $name
                . '~is',
        ];

        $this->plans[$prefix][$direction] = $plan;

        return $plan;
    }

    /**
     * @return array<string, string> The component's list and, behind it, the store's own pairs
     */
    protected function readPairs(): array
    {
        $pairs = self::toPairs(require \dirname(__DIR__, 3) . '/compat/table-names.php');
        $custom = [];

        try {
            $file = $this->paths->getDirCustomization() . '/database/table_names.php';

            if (\is_file($file)) {
                $custom = self::toPairs(require $file);
            }
        } catch (Throwable $e) {
            // A store's file that cannot be read must not take every statement of the store with it
            KLog::logException($e);
        }

        $newNames = \array_flip($pairs);

        foreach ($custom as $old => $new) {
            // The component's own names are not the store's to give away, in either place
            if (isset($pairs[$old]) || isset($pairs[$new]) || isset($newNames[$old]) || isset($newNames[$new]) || $old === $new) {
                continue;
            }

            $pairs[$old] = $new;
            $newNames[$new] = $old;
        }

        return $pairs;
    }

    /**
     * @return array<string, string> The entries of a list that are a name for a name, in lower case
     */
    protected static function toPairs(mixed $list): array
    {
        $pairs = [];

        foreach (\is_array($list) ? $list : [] as $old => $new) {
            if (\is_string($old) && \is_string($new) && \preg_match('/^[a-z0-9_$]+$/i', $old) === 1 && \preg_match('/^[a-z0-9_$]+$/i', $new) === 1) {
                $pairs[\strtolower($old)] = \strtolower($new);
            }
        }

        return $pairs;
    }
}
