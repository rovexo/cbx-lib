<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

use Rovexo\CbxCore\Framework\Database\TableNames;
use Throwable;

/**
 * Looks at which names the tables really have: the old ones (`configbox_...`, `cbcheckout_...`), the new ones
 * (`cbx_...`), or both.
 *
 * Every other question about the schema is answered for the table under the name it has - that is the point of
 * the translation in `Framework\Database\TableNames`. This class is the one that tells the two generations
 * apart: for the update script that renames the tables (`Framework\Updates\TableRename`), for the dashboard's
 * health check and for the console's status. It asks with the names as written, so nothing is translated.
 *
 * Three states need a person, and the dashboard names each:
 *
 * - a pair under BOTH names: what restoring a backup from before the rename on top of a renamed database
 *   leaves. The store goes on with the `cbx_` tables; the restored data is not read
 * - some tables old and some new: a rename that broke off (possible on MySQL 5.7 and MariaDB before 10.6, where
 *   a crash in the middle of RENAME TABLE is not taken back). The update script finishes it
 * - tables under an old family's name that are not in the list: a store's own tables, which are never renamed
 *   by the component, or a table a newer version made. Information, not a fault
 *
 * The rename leaves one small table under an old name on purpose (`#__configbox_system_vars`, for releases from
 * before it). It is told from a real table by the row `TABLE_FOR_OLD_RELEASES_KEY`.
 */
class TableNamesCheck
{
    /** The row that says: this table under the old name is the one the rename left for old releases */
    public const TABLE_FOR_OLD_RELEASES_KEY = 'tables_renamed';

    /** The two families of names the list renames from, with their underscore */
    protected const OLD_FAMILIES = ['configbox_', 'cbcheckout_'];

    public function __construct(protected SchemaConnection $connection, protected TableNames $names)
    {
    }

    public function look(): TableNamesFinding
    {
        $prefix = $this->connection->getPrefix();
        $tables = $this->getTables($prefix);
        $pairs = $this->names->getPairs();

        $old = [];
        $new = [];
        $both = [];

        foreach ($pairs as $oldName => $newName) {
            $oldTable = $tables[$oldName] ?? null;
            $newTable = $tables[$newName] ?? null;

            if ($oldTable !== null && $newTable !== null) {
                $both[$oldName] = [$oldTable, $newTable];
            } elseif ($oldTable !== null) {
                $old[$oldName] = $oldTable;
            } elseif ($newTable !== null) {
                $new[$oldName] = $newTable;
            }
        }

        // The table the rename left for old releases is no second copy of the system variables
        [$systemVariables] = $this->names->getSystemVariablesNames();
        $hasTableForOldReleases = false;

        if (isset($both[$systemVariables]) && $this->isTableForOldReleases($both[$systemVariables][0])) {
            $hasTableForOldReleases = true;
            $new[$systemVariables] = $both[$systemVariables][1];
            unset($both[$systemVariables]);
        }

        $unlisted = [];

        foreach (\array_keys($tables) as $name) {
            if (!isset($pairs[$name]) && $this->isOfAnOldFamily($name)) {
                $unlisted[] = $name;
            }
        }

        \sort($unlisted);

        return new TableNamesFinding($prefix, $old, $new, $both, $hasTableForOldReleases, $unlisted);
    }

    /**
     * @param string $tableName The table as the database has it
     * @return bool Whether it holds a row; true also when it cannot be read (a view on something that is gone):
     *              what cannot be read is not taken for empty
     */
    public function hasRows(string $tableName): bool
    {
        try {
            $rows = $this->connection->asWritten(
                fn (): mixed => $this->connection->getValue('SELECT 1 FROM ' . $this->connection->quoteName($tableName) . ' LIMIT 1')
            );
        } catch (Throwable) {
            return true;
        }

        return $rows !== null;
    }

    /**
     * @return array<string, string> The tables and views of this installation: the name without the prefix, in
     *                               lower case => the name as the database has it
     */
    protected function getTables(string $prefix): array
    {
        $names = $this->connection->asWritten(fn (): array => $this->connection->getColumn('
            SELECT `TABLE_NAME`
            FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE()'));

        $tables = [];
        $length = \strlen($prefix);

        foreach (\is_array($names) ? $names : [] as $name) {
            if (\is_string($name) && \strncasecmp($name, $prefix, $length) === 0) {
                $tables[\strtolower(\substr($name, $length))] = $name;
            }
        }

        return $tables;
    }

    protected function isOfAnOldFamily(string $name): bool
    {
        foreach (self::OLD_FAMILIES as $family) {
            if (\str_starts_with($name, $family)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $tableName The table under the old name of the system variables, as the database has it
     */
    protected function isTableForOldReleases(string $tableName): bool
    {
        try {
            $value = $this->connection->asWritten(fn (): mixed => $this->connection->getValue(
                'SELECT `value` FROM ' . $this->connection->quoteName($tableName) . " WHERE `key` = '" . self::TABLE_FOR_OLD_RELEASES_KEY . "'"
            ));
        } catch (Throwable) {
            return false;
        }

        return $value !== null;
    }
}
