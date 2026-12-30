<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

use Throwable;

/**
 * Looks at the views and triggers of this database for tables named by their old name (`configbox_...`,
 * `cbcheckout_...`) after the table got its new one (`cbx_...`).
 *
 * The component makes neither a view nor a trigger; one that is there is the store's. Neither follows a renamed
 * table:
 *
 * - a VIEW keeps the names it was made with, and every read of it fails from the rename on. The update script
 *   that renames the tables makes such a view again with the new names (`Framework\Updates\TableRename`); this
 *   class gives it the statement for each
 * - a TRIGGER moves with the table it is on. What its statements name is not changed: a trigger that writes to
 *   another renamed table by the old name fails when it fires, and the statement that fired it fails with it.
 *   It is reported and not changed: a trigger cannot be replaced in one statement on MySQL
 *
 * The dashboard's health check and `configbox:migrate --status` ask the same look, so a view the update could
 * not make again and a trigger that still names an old table stay a warning until somebody has made them again.
 *
 * Only what the database account may read is seen: a view of another account can come without its definition
 * (the privilege SHOW VIEW), and is then listed as not read. Views and triggers of OTHER databases that name
 * tables of this one are not seen at all.
 */
class ViewsAndTriggersCheck
{
    public function __construct(
        protected SchemaConnection $connection,
        protected TableNamesCheck $tables,
        protected TableNamesInDefinitions $definitions,
    ) {
    }

    /**
     * @param TableNamesFinding|null $tables What a look at the tables found just now; null: this class looks
     */
    public function look(?TableNamesFinding $tables = null): ViewsAndTriggersFinding
    {
        $renamed = $this->getRenamedTables($tables ?? $this->tables->look());

        if ($renamed === []) {
            // No table has a new name: what a view names is what is there
            return new ViewsAndTriggersFinding([], [], []);
        }

        $schemaName = $this->getSchemaName();
        $views = [];
        $viewsNotRead = [];

        foreach ($this->readViews() as $name => $definition) {
            if ($definition === '') {
                $viewsNotRead[] = $name;
            } elseif ($this->definitions->namesAnOldTable($definition, $renamed, $schemaName)) {
                $views[$name] = $this->getStatementForView($name, $renamed, $schemaName);
            }
        }

        $triggers = [];

        foreach ($this->readTriggers() as $name => [$table, $statements]) {
            if ($this->definitions->namesAnOldTable($statements, $renamed, $schemaName)) {
                $triggers[$name] = $table;
            }
        }

        return new ViewsAndTriggersFinding($views, $viewsNotRead, $triggers);
    }

    /**
     * @return array<string, string> The old name of every table that has its new name, in lower case and as the
     *                               database had it (with the prefix) => the table as the database has it
     */
    protected function getRenamedTables(TableNamesFinding $tables): array
    {
        $renamed = [];

        foreach ($tables->new as $oldName => $newTable) {
            $renamed[\strtolower($tables->prefix . $oldName)] = $newTable;
        }

        // Under both names: the store works with the new table
        foreach ($tables->both as $oldName => [, $newTable]) {
            $renamed[\strtolower($tables->prefix . $oldName)] = $newTable;
        }

        return $renamed;
    }

    /**
     * @return array<string, string> View => what it is defined as; an empty text for a view the account may not
     *                               read. Empty for an account that may not ask at all
     */
    protected function readViews(): array
    {
        try {
            $rows = $this->readAsWritten('
                SELECT `TABLE_NAME` AS `name`, `VIEW_DEFINITION` AS `definition`
                FROM `information_schema`.`VIEWS`
                WHERE `TABLE_SCHEMA` = DATABASE()
                ORDER BY `TABLE_NAME`');
        } catch (Throwable) {
            return [];
        }

        $views = [];

        foreach ($rows as $row) {
            if (isset($row['name'])) {
                $views[$row['name']] = $row['definition'] ?? '';
            }
        }

        return $views;
    }

    /**
     * @return array<string, array{0: string, 1: string}> Trigger => the table it is on, its statements. Empty for
     *                                                    an account that may not ask
     */
    protected function readTriggers(): array
    {
        try {
            $rows = $this->readAsWritten('
                SELECT `TRIGGER_NAME` AS `name`, `EVENT_OBJECT_TABLE` AS `table`, `ACTION_STATEMENT` AS `statements`
                FROM `information_schema`.`TRIGGERS`
                WHERE `TRIGGER_SCHEMA` = DATABASE()
                ORDER BY `TRIGGER_NAME`');
        } catch (Throwable) {
            return [];
        }

        $triggers = [];

        foreach ($rows as $row) {
            if (isset($row['name'])) {
                $triggers[$row['name']] = [$row['table'] ?? '', $row['statements'] ?? ''];
            }
        }

        return $triggers;
    }

    /**
     * Rows of a statement that is sent with the names as written: translated, a look at what the database keeps
     * would show new names where old ones stand.
     *
     * @return list<array<string, string>> Every row, column => text; a column that is NULL is left out
     */
    protected function readAsWritten(string $sql): array
    {
        $rows = $this->connection->asWritten(fn (): array => $this->connection->getRows($sql));
        $read = [];

        foreach (\is_array($rows) ? $rows : [] as $row) {
            $texts = [];

            foreach (\is_array($row) ? $row : [] as $column => $value) {
                if (\is_string($value)) {
                    $texts[(string) $column] = $value;
                }
            }

            $read[] = $texts;
        }

        return $read;
    }

    /**
     * @param array<string, string> $renamed
     * @return string The statement that makes the view again on the new names; an empty text when the database
     *                gives no statement to make it from
     */
    protected function getStatementForView(string $name, array $renamed, string $schemaName): string
    {
        try {
            // Answers also for a view whose tables are gone, with a warning
            $createView = $this->readAsWritten('SHOW CREATE VIEW ' . $this->connection->quoteName($name))[0]['Create View'] ?? null;
        } catch (Throwable) {
            return '';
        }

        return ($createView === null) ? '' : (string) $this->definitions->toStatementForView($createView, $renamed, $schemaName);
    }

    /**
     * @return string The database the connection is in, as the server says it
     */
    protected function getSchemaName(): string
    {
        try {
            $name = $this->connection->getValue('SELECT DATABASE()');
        } catch (Throwable) {
            $name = null;
        }

        return ($name === null || $name === '') ? $this->connection->getSchemaName() : $name;
    }
}
