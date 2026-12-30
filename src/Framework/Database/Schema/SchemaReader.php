<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\TableUse;
use Rovexo\CbxCore\Framework\Updates\UpdateProgress;

/**
 * Questions about the schema as it is right now: is a table there, has it a column, a key, a foreign key.
 *
 * Update scripts ask them before every change, because a script has no transaction and may be run again after
 * it broke off half way: "add the column unless it is there". Code that has to work before and after an update
 * asks them too (a column that comes with a later script).
 *
 * While updates may be running nothing is remembered: every question is a statement, so the answer after a CREATE
 * or an ALTER is the new one - a script asks, changes and asks again within one run. Once this process knows that
 * the database is at the version of the files, hasTable() and hasColumn() keep a YES, in the cache until it is
 * purged: a page asks the same few dozen times, and on MySQL 8 the first look of a connection into
 * `information_schema` alone costs two milliseconds. A no is always asked again, a statement that may change a table
 * (TableUse::countSchemaChanges()) ends what was kept, and so does an update (forget()).
 *
 * A table name is given with `#__` for the installation's prefix (`#__cbx_products`). A name without it
 * is taken as it is. Names are compared as the database compares them: a column whatever its case, a table by
 * its case where the server's file system knows the difference.
 *
 * Where a name goes into a statement as it is, the single method says so: the names come from update scripts, not
 * from requests.
 */
class SchemaReader
{
    protected const CACHE_KEY = 'schema.present';

    /** What the entry is cleared by, for every process: a script in the console changes what the website kept */
    protected const CACHE_TAG = 'schema';

    /** @var array<string, true>|null The tables ('#__name') and columns ('#__name.column') that are there; null before the cache was asked */
    protected ?array $present = null;

    /** The number of schema changes $present was read at */
    protected int $presentAt = 0;

    public function __construct(
        protected SchemaConnection $connection,
        protected TableUse $tableUse,
        protected UpdateProgress $progress,
        protected Cache $cache
    ) {
    }

    /**
     * @param string $tableName With `#__` for the prefix
     */
    #[LegacyName('ConfigboxUpdateHelper::tableExists')]
    public function hasTable(string $tableName): bool
    {
        return $this->isPresent($tableName, fn (): bool => $this->findTable($tableName));
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return bool False also when the table is not there
     */
    #[LegacyName('ConfigboxUpdateHelper::tableFieldExists')]
    public function hasColumn(string $tableName, string $columnName): bool
    {
        return $this->isPresent($tableName . '.' . $columnName, fn (): bool => $this->findColumn($tableName, $columnName));
    }

    /**
     * Drops what was kept, for every process of the installation. Updates::apply() calls it after its scripts;
     * code that changes tables past the component's database class calls it too.
     */
    public function forget(): void
    {
        $this->present = null;
        $this->cache->invalidate([self::CACHE_TAG]);
    }

    /**
     * @param callable(): bool $ask
     */
    protected function isPresent(string $name, callable $ask): bool
    {
        if (!$this->progress->isUpToDate()) {
            return $ask();
        }

        $madeFrom = $this->connection->getPrefix();
        $changes = $this->tableUse->countSchemaChanges();

        if ($changes !== $this->presentAt) {
            $this->presentAt = $changes;
            $this->forget();
        }

        $this->present ??= $this->cache->rememberUntilPurge(self::CACHE_KEY, $madeFrom, static fn (): array => [], [self::CACHE_TAG]);

        if (isset($this->present[$name])) {
            return true;
        }

        if (!$ask()) {
            return false;
        }

        $this->present[$name] = true;
        $this->cache->setUntilPurge(self::CACHE_KEY, $madeFrom, $this->present, [self::CACHE_TAG]);

        return true;
    }

    protected function findTable(string $tableName): bool
    {
        $count = $this->connection->getValue("
            SELECT COUNT(*)
            FROM `INFORMATION_SCHEMA`.`TABLES`
            WHERE `TABLE_SCHEMA` = '" . $this->connection->escape($this->connection->getSchemaName()) . "' AND `TABLE_NAME` = '" . $this->connection->escape($tableName) . "'");

        return (int) $count !== 0;
    }

    protected function findColumn(string $tableName, string $columnName): bool
    {
        $count = $this->connection->getValue("
            SELECT COUNT(*)
            FROM `INFORMATION_SCHEMA`.`COLUMNS`
            WHERE `TABLE_NAME` = '" . $this->connection->escape($tableName) . "'
            AND `TABLE_SCHEMA` = '" . $this->connection->escape($this->connection->getSchemaName()) . "'
            AND `COLUMN_NAME` = '" . $this->connection->escape($columnName) . "'
            LIMIT 1");

        return (int) $count !== 0;
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return array<array-key, string|null> The table's column names, each as the key and as the value (for
     *                                       isset()); empty when the table is not there
     */
    #[LegacyName('ConfigboxUpdateHelper::getColumnNames')]
    public function getColumnNames(string $tableName): array
    {
        return $this->connection->getColumn("
            SELECT `COLUMN_NAME`
            FROM `INFORMATION_SCHEMA`.`COLUMNS`
            WHERE `TABLE_NAME` = '" . $this->connection->escape($tableName) . "'
            AND `TABLE_SCHEMA` = '" . $this->connection->escape($this->connection->getSchemaName()) . "'", 'COLUMN_NAME');
    }

    /**
     * What SHOW COLUMNS says about a table: per column an object with Field, Type, Null, Key, Default and Extra.
     *
     * The name goes into the statement as it is, without quotes. A table that is not there (or a name that is no
     * name) is therefore a failed statement, which the database class logs and throws.
     *
     * @param string $tableName With `#__` for the prefix
     * @return array<string, object> Column name => what SHOW COLUMNS gave for it
     */
    #[LegacyName('ConfigboxUpdateHelper::getTableFields')]
    public function getColumns(string $tableName): array
    {
        $columns = [];

        foreach ($this->connection->getObjects('SHOW COLUMNS FROM ' . $tableName) as $column) {
            $name = $column->Field ?? null;
            $columns[\is_scalar($name) ? (string) $name : ''] = $column;
        }

        return $columns;
    }

    /**
     * Every table of the database the connection uses - the host's and other software's too.
     *
     * @param bool $withPrefixPlaceholders True: the installation's prefix in a name is written as `#__`. It is the
     *                                     first place the prefix's letters are found in, which for a table of other
     *                                     software can be the middle of its name.
     * @return array<array-key, string|null> Table name => table name
     */
    #[LegacyName('ConfigboxUpdateHelper::getTableList')]
    public function getTableNames(bool $withPrefixPlaceholders = false): array
    {
        $tables = $this->connection->getColumn("
            SELECT `TABLE_NAME`
            FROM `INFORMATION_SCHEMA`.`TABLES`
            WHERE `TABLE_SCHEMA` = '" . $this->connection->escape($this->connection->getSchemaName()) . "'", 'TABLE_NAME');

        if (!$withPrefixPlaceholders) {
            return $tables;
        }

        $names = [];
        $pattern = '/' . \preg_quote($this->connection->getPrefix(), '/') . '/';

        foreach ($tables as $table) {
            $name = (string) \preg_replace($pattern, '#__', (string) $table, 1);
            $names[$name] = $name;
        }

        return $names;
    }

    /**
     * The component's own tables: `configbox_*`, `cbcheckout_*` and the Commerce tables `cbx_*`.
     *
     * @return list<string|null> Names as the database has them (with the real prefix), in order
     */
    #[LegacyName('ConfigboxUpdateHelper::getCbxTableNames')]
    public function getComponentTableNames(): array
    {
        // `#__` is replaced inside the quoted patterns as well: the statement is sent as a text
        return \array_values($this->connection->getColumn("
            SELECT `TABLE_NAME`
            FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE()
                AND (`TABLE_NAME` LIKE '#__configbox_%' OR `TABLE_NAME` LIKE '#__cbcheckout_%' OR `TABLE_NAME` LIKE '#__cbx_%')
            ORDER BY `TABLE_NAME`"));
    }

    /**
     * The name of the foreign key on a column, which a script needs to drop it (names differ between installations
     * of different age).
     *
     * Both names are compared with LIKE and go into the statement as they are: `_` stands for any one character, so
     * `tax_id` also finds a key on `taxXid`, and a quote in a name breaks the statement. Scripts pass fixed names.
     *
     * @param string $tableName With `#__` for the prefix
     * @return string '' when the column has no foreign key (or the table is not there)
     */
    #[LegacyName('ConfigboxUpdateHelper::getFkConstraintName')]
    public function getForeignKeyName(string $tableName, string $columnName): string
    {
        $name = $this->connection->getValue("
            SELECT `CONSTRAINT_NAME`
            FROM `information_schema`.`KEY_COLUMN_USAGE` AS `us`
            WHERE `us`.`REFERENCED_COLUMN_NAME` IS NOT NULL AND `us`.`TABLE_SCHEMA` LIKE (SELECT DATABASE()) AND `us`.`TABLE_NAME` LIKE '" . $tableName . "' AND `us`.`COLUMN_NAME` LIKE '" . $columnName . "'");

        return ($name) ? $name : '';
    }

    /**
     * Whether a table has a key (an index) of a name. The names go into the statement as they are.
     *
     * @param string $tableName With `#__` for the prefix
     * @return bool|null Null when the table is not there
     */
    #[LegacyName('ConfigboxUpdateHelper::keyExists')]
    public function hasKey(string $tableName, string $keyName): ?bool
    {
        if (!$this->hasTable($tableName)) {
            return null;
        }

        return (bool) $this->connection->getRow('SHOW INDEX FROM `' . $tableName . "` WHERE `Key_name` = '" . $keyName . "'");
    }

    /**
     * The keys (indexes) a column is part of. The names go into the statement as they are.
     *
     * @param string $tableName With `#__` for the prefix
     * @return list<string> Empty when the table is not there; a key over several columns is named once per call,
     *                      a column in two keys gives both
     */
    #[LegacyName('ConfigboxUpdateHelper::getKeyNames')]
    public function getKeyNames(string $tableName, string $columnName): array
    {
        if (!$this->hasTable($tableName)) {
            return [];
        }

        $names = [];

        foreach ($this->connection->getRows('SHOW INDEX FROM `' . $tableName . "` WHERE `Column_name` = '" . $columnName . "'") as $index) {
            $names[] = (string) ($index['Key_name'] ?? '');
        }

        return $names;
    }
}
